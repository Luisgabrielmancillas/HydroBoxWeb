<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Support\Auth\ProfileInput;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Human account lifecycle on the authentication connection, never Core. */
final class AccountLifecycleService
{
    public function deactivateOwn(User $actor, string $password): User
    {
        return DB::transaction(function () use ($actor, $password): User {
            $admins = $this->lockAdministrators();
            $user = User::query()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            if ($user->estado !== 'Activo' || ! Hash::check($password, $user->password)) {
                throw ValidationException::withMessages(['password' => 'Confirma la contraseña actual de una cuenta activa.'])->errorBag('userDeletion');
            }
            $this->protectAdministrator($user, $admins);
            $user->estado = 'Inactivo';
            $user->save(); // Existing observer revokes API families and camera grants.

            return $user;
        });
    }

    public function setOtherStatus(User $actor, User $target, string $status): User
    {
        return $this->changeOther($actor, $target, [], $status);
    }

    public function changeOther(User $actor, User $target, array $profile, ?string $status = null): User
    {
        if ($status !== null && ! in_array($status, ['Activo', 'Inactivo'], true)) {
            throw new \InvalidArgumentException('Unsupported account status.');
        }
        $site = (string) config('hydrobox.core_site_key');
        abort_if($site === '', 503, 'Configura el sitio antes de gestionar accesos.');

        return DB::transaction(function () use ($actor, $target, $profile, $status, $site): User {
            $admins = $this->lockAdministrators();
            // Lock principals in the same order after the administrator fence.
            $users = User::query()->whereKey([$actor->getKey(), $target->getKey()])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $currentActor = $users->get($actor->getKey());
            $user = $users->get($target->getKey());
            abort_unless($currentActor?->role === 'admin' && $currentActor->estado === 'Activo', 403);
            abort_if($actor->is($target), 403, 'Usa el perfil propio para tu cuenta.');
            abort_unless(DB::table('api_site_memberships')->where('user_id', $actor->getKey())
                ->where('site_key', $site)->where('is_active', true)->exists(), 403);
            abort_if($user === null || DB::table('api_site_memberships')->where('user_id', $target->getKey())
                ->where('site_key', '<>', $site)->exists(), 404);

            if ($profile !== []) {
                $user->fill(ProfileInput::changes($user, $profile));
                if ($user->isDirty('email')) {
                    $user->email_verified_at = null;
                }
            }
            if ($status === 'Inactivo') {
                $this->protectAdministrator($user, $admins);
            } elseif ($status === 'Activo') {
                $hadAccess = DB::table('api_site_memberships')->where('user_id', $user->getKey())
                    ->where('site_key', $site)->where('is_active', true)->exists();
                // Approval/activation is an explicit grant, not an automatic backfill.
                DB::table('api_site_memberships')->upsert(
                    [['user_id' => $user->getKey(), 'site_key' => $site,
                        'is_active' => true, 'created_at' => now(), 'updated_at' => now()]],
                    ['user_id', 'site_key'], ['is_active', 'updated_at'],
                );
                if (! $hadAccess) {
                    // Access-only activation must invalidate earlier account ETags,
                    // even when the global status was already active.
                    $user->account_version = DB::raw('account_version + 1');
                }
            }
            if ($status !== null) {
                $user->estado = $status;
            }
            $user->save();

            return $user;
        });
    }

    private function lockAdministrators(): Collection
    {
        // A locking read (not a snapshot COUNT) observes a preceding committed
        // deactivation after waiting. Every lifecycle mutation takes this fence
        // before any target row. No retries of a possibly admitted mutation.
        return User::query()->where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
    }

    private function protectAdministrator(User $target, Collection $admins): void
    {
        if ($target->role !== 'admin' || $target->estado !== 'Activo') {
            return;
        }
        $active = $admins->where('estado', 'Activo')->modelKeys();
        $onlyAdministrator = count($active) <= 1;
        // Also preserve the last administrator of every site this account serves.
        foreach (DB::table('api_site_memberships')->where('user_id', $target->getKey())
            ->where('is_active', true)->pluck('site_key') as $site) {
            if (! DB::table('api_site_memberships')->whereIn('user_id', $active)
                ->where('user_id', '<>', $target->getKey())->where('site_key', $site)
                ->where('is_active', true)->exists()) {
                $onlyAdministrator = true;
            }
        }
        if ($onlyAdministrator) {
            throw ValidationException::withMessages([
                'password' => 'No se puede desactivar al último administrador activo. Habilita otro administrador primero.',
            ])->errorBag('userDeletion');
        }
    }
}
