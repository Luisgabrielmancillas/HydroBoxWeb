<?php

namespace App\Services\Auth;

use App\Exceptions\ApiV1Exception;
use App\Models\User;
use App\Support\ApiV1\CursorCodec;
use App\Support\Auth\ProfileInput;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/** Site-scoped administration on the existing authentication DB, never Core. */
final class AdminAccountService
{
    public function page(User $actor, string $site, array $filters): array
    {
        $this->administrator($actor, $site, 'user:read');
        $scope = ['kind' => 'accounts', 'actor' => $actor->api_uuid, 'site' => $site,
            'filters' => hash('sha256', json_encode(array_intersect_key($filters, array_flip(['q', 'role_key', 'status_key'])), JSON_THROW_ON_ERROR))];
        $cursor = CursorCodec::decode($filters['cursor'] ?? null);
        if ($cursor !== null) {
            foreach ($scope as $key => $value) {
                if (($cursor[$key] ?? null) !== $value) {
                    throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'The account cursor does not belong to this query.');
                }
            }
            if (! Str::isUuid($cursor['after'] ?? '')) {
                throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'The account cursor is invalid.');
            }
        }
        $query = $this->visible($actor, $site);
        if (isset($filters['role_key'])) {
            $query->where('role', $filters['role_key'] === 'administrator' ? 'admin' : 'usuario');
        }
        if (isset($filters['status_key'])) {
            $query->where('estado', ['active' => 'Activo', 'inactive' => 'Inactivo', 'requested' => 'Solicitado'][$filters['status_key']]);
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            $query->where(fn ($query) => $query->where('name', 'like', '%'.$filters['q'].'%')->orWhere('email', 'like', '%'.$filters['q'].'%'));
        }
        if ($cursor !== null) {
            $query->where('api_uuid', '>', $cursor['after']);
        }
        $limit = (int) ($filters['limit'] ?? 50);
        $rows = $query->orderBy('api_uuid')->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $items = $rows->take($limit);

        return ['items' => $items->map(fn (User $user) => $this->present($user))->all(), 'has_more' => $more,
            'next_cursor' => $more ? CursorCodec::encode($scope + ['after' => $items->last()->api_uuid]) : null];
    }

    public function read(User $actor, string $site, string $uuid): User
    {
        $this->administrator($actor, $site, 'user:read');

        return $this->visible($actor, $site)->where('api_uuid', $uuid)->first() ?? throw $this->notFound();
    }

    public function create(User $actor, string $site, string $operation, array $input): array
    {
        if (! Str::isUuid($operation)) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'Indica un UUID de operación.']);
        }
        try {
            return DB::transaction(function () use ($actor, $site, $operation, $input): array {
                // Same administrator fence/order as AccountLifecycleService. A
                // deactivation and a new grant cannot pass each other unchecked.
                User::query()->where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
                $this->administrator($actor, $site, 'user:write', true);
                $existing = DB::table('api_account_creations')->where('actor_id', $actor->id)
                    ->where('site_key', $site)->where('operation_uuid', strtolower($operation))->first();
                if ($existing !== null) {
                    $user = $this->visible($actor, $site)->where('api_uuid', $existing->user_uuid)->first() ?? throw $this->notFound();

                    return ['user' => $user, 'already_completed' => true];
                }
                $data = ProfileInput::normalize($input);
                $allowed = [...ProfileInput::FIELDS, 'role_key', 'password', 'password_confirmation'];
                if (array_diff(array_keys($data), $allowed) !== []) {
                    throw ValidationException::withMessages(['account' => 'Envía únicamente los campos de alta admitidos.']);
                }
                $rules = ProfileInput::rules(0);
                $rules['email'][0] = 'required';
                $data = Validator::make($data, $rules + [
                    'role_key' => ['required', Rule::in(['administrator', 'operator'])],
                    'password' => ProfileInput::newPasswordRules(), 'password_confirmation' => ['required', 'string'],
                ])->validate();
                $structured = array_intersect(array_keys($data), ['first_name', 'paternal_last_name', 'maternal_last_name']) !== [];
                if (($structured && (isset($data['name']) || ! isset($data['first_name']))) || (! $structured && ! isset($data['name']))) {
                    throw ValidationException::withMessages(['name' => 'Indica name o nombres y apellidos explícitos, sin mezclarlos.']);
                }
                if ($structured) {
                    $data['name'] = implode(' ', array_filter([$data['first_name'], $data['paternal_last_name'] ?? null, $data['maternal_last_name'] ?? null], fn ($part) => $part !== null && $part !== ''));
                }
                $user = User::create(array_intersect_key($data, array_flip(ProfileInput::FIELDS)) + [
                    'role' => $data['role_key'] === 'administrator' ? 'admin' : 'usuario',
                    'estado' => 'Activo', 'password' => Hash::make($data['password']),
                ]);
                DB::table('api_site_memberships')->insert(['user_id' => $user->id, 'site_key' => $site,
                    'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('api_account_creations')->insert(['actor_id' => $actor->id, 'site_key' => $site,
                    'operation_uuid' => strtolower($operation), 'user_uuid' => $user->api_uuid, 'created_at' => now()]);

                return ['user' => $user->refresh(), 'already_completed' => false];
            });
        } catch (QueryException $error) {
            // Never report SQL/bindings: account inserts contain a password hash.
            Log::warning('account.creation.failed', ['exception_type' => $error::class]);
            throw new ApiV1Exception(503, 'account.creation_unavailable', 'Account creation unavailable', 'The account operation could not be completed. Do not retry automatically.');
        }
    }

    public function present(User $user): array
    {
        return array_replace(OwnProfileService::present($user), ['status_key' => match ($user->estado) {
            'Activo' => 'active', 'Inactivo' => 'inactive', default => 'requested',
        }]);
    }

    public function update(User $actor, string $site, string $uuid, string $etag, array $input): User
    {
        return $this->write($actor, $site, $uuid, $etag, function (User $user) use ($actor, $input): User {
            if ($input === [] || array_diff(array_keys($input), [...ProfileInput::FIELDS, 'status_key']) !== []) {
                throw ValidationException::withMessages(['account' => 'Envía datos personales o estado; no rol, identidad o contraseña.']);
            }
            $status = Validator::make($input, ['status_key' => ['sometimes', 'required', Rule::in(['active', 'inactive'])]])->validate();
            $profile = array_intersect_key($input, array_flip(ProfileInput::FIELDS));

            return app(AccountLifecycleService::class)->changeOther($actor, $user, $profile,
                isset($status['status_key']) ? ($status['status_key'] === 'active' ? 'Activo' : 'Inactivo') : null);
        });
    }

    public function deactivate(User $actor, string $site, string $uuid, string $etag): User
    {
        return $this->write($actor, $site, $uuid, $etag,
            fn (User $user) => app(AccountLifecycleService::class)->setOtherStatus($actor, $user, 'Inactivo'));
    }

    public function resetPassword(User $actor, string $site, string $uuid, string $etag, array $input): void
    {
        $this->write($actor, $site, $uuid, $etag, function (User $user) use ($input): User {
            if (array_diff(array_keys($input), ['password', 'password_confirmation']) !== []) {
                throw ValidationException::withMessages(['account' => 'Envía únicamente la nueva contraseña y su confirmación.']);
            }
            $data = Validator::make($input, ['password' => ProfileInput::newPasswordRules(),
                'password_confirmation' => ['required', 'string']])->validate();
            $user->forceFill(['password' => Hash::make($data['password']), 'remember_token' => Str::random(60)])->save();

            return $user;
        });
    }

    private function write(User $actor, string $site, string $uuid, string $etag, Closure $operation): User
    {
        try {
            return DB::transaction(function () use ($actor, $site, $uuid, $etag, $operation): User {
                User::query()->where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
                $this->administrator($actor, $site, 'user:write', true);
                $user = $this->visible($actor, $site)->where('api_uuid', $uuid)->lockForUpdate()->first() ?? throw $this->notFound();
                if (OwnProfileService::etag($user) !== $etag) {
                    throw new ApiV1Exception(412, 'resource.version_conflict', 'Account changed', 'Read the current account before editing again.');
                }

                return $operation($user)->refresh();
            });
        } catch (QueryException $error) {
            // Password reset SQL can include the hash. No bindings or chain.
            Log::warning('account.administration_write.failed', ['exception_type' => $error::class]);
            throw new ApiV1Exception(503, 'account.write_unavailable', 'Account change unavailable', 'The account operation could not be completed. Do not retry automatically.');
        }
    }

    private function administrator(User $actor, string $site, string $scope, bool $lock = false): void
    {
        $configured = (string) config('hydrobox.core_site_key');
        if ($configured === '') {
            throw new ApiV1Exception(503, 'service.unavailable', 'Service unavailable', 'The site binding is not configured.');
        }
        if ($configured !== $site) {
            throw $this->notFound();
        }
        $query = User::query()->whereKey($actor->id);
        $current = ($lock ? $query->lockForUpdate() : $query)->first();
        $token = $actor->currentAccessToken();
        if ($current?->estado !== 'Activo' || ! $token instanceof PersonalAccessToken || ! PersonalAccessToken::query()
            ->whereKey($token->getKey())->where('tokenable_id', $actor->id)->where('tokenable_type', $actor->getMorphClass())
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists()) {
            throw new ApiV1Exception(401, 'auth.token_revoked', 'Authentication required', 'Sign in again.');
        }
        if ($current->role !== 'admin' || ! $token->can($scope)) {
            throw new ApiV1Exception(403, 'authorization.scope_denied', 'Scope denied', 'Administrator access is required.');
        }
        if (! DB::table('api_site_memberships')->where('user_id', $actor->id)->where('site_key', $site)->where('is_active', true)->exists()) {
            throw $this->notFound();
        }
    }

    private function visible(User $actor, string $site): Builder
    {
        return User::query()->where('id', '<>', $actor->id)->whereIn('role', ['admin', 'usuario'])
            ->whereIn('estado', ['Activo', 'Inactivo', 'Solicitado'])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('api_site_memberships')
                ->whereColumn('api_site_memberships.user_id', 'users.id')->where('site_key', '<>', $site))
            ->where(function ($query) use ($site): void {
                $query->whereExists(fn ($memberships) => $memberships->selectRaw('1')->from('api_site_memberships')
                    ->whereColumn('api_site_memberships.user_id', 'users.id')->where('site_key', $site))
                    ->orWhere(fn ($requests) => $requests->where('estado', 'Solicitado')
                        ->whereNotExists(fn ($memberships) => $memberships->selectRaw('1')->from('api_site_memberships')
                            ->whereColumn('api_site_memberships.user_id', 'users.id')));
            });
    }

    private function notFound(): ApiV1Exception
    {
        return new ApiV1Exception(404, 'resource.not_found', 'Resource not found', 'The requested account was not found.');
    }
}
