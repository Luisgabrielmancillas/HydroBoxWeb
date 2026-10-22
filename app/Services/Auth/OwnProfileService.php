<?php

namespace App\Services\Auth;

use App\Exceptions\ApiV1Exception;
use App\Models\User;
use App\Support\Auth\ProfileInput;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/** Own identity comes from authentication. An ETag is a precondition, not a target selector. */
final class OwnProfileService
{
    public function read(User $actor, string $site): User
    {
        return $this->owner($actor, $site, false);
    }

    public function update(User $actor, string $uuid, int $version, array $input, ?string $site = null): User
    {
        try {
            return DB::transaction(function () use ($actor, $uuid, $version, $input, $site): User {
                $user = $this->owner($actor, $site, true);
                $this->assertVersion($user, $uuid, $version);
                $data = ProfileInput::normalize($input);
                if ($data === [] || array_diff(array_keys($data), ProfileInput::FIELDS) !== []) {
                    throw ValidationException::withMessages(['profile' => 'Envía únicamente campos personales editables.']);
                }
                $data = Validator::make($data, ProfileInput::rules($user->id))->validate();
                $structured = array_intersect(array_keys($data), ['first_name', 'paternal_last_name', 'maternal_last_name']) !== [];
                if (isset($data['name']) && ($structured || $user->first_name !== null)) {
                    throw ValidationException::withMessages(['name' => 'Edita los nombres y apellidos por separado, sin enviar name.']);
                }
                if ($structured) {
                    $first = $data['first_name'] ?? $user->first_name;
                    if ($first === null) {
                        throw ValidationException::withMessages(['first_name' => 'Indica primero el nombre; no inferimos apellidos de name.']);
                    }
                    $data['name'] = implode(' ', array_filter([
                        $first,
                        array_key_exists('paternal_last_name', $data) ? $data['paternal_last_name'] : $user->paternal_last_name,
                        array_key_exists('maternal_last_name', $data) ? $data['maternal_last_name'] : $user->maternal_last_name,
                    ], fn ($part) => $part !== null && $part !== ''));
                }
                $user->fill($data);
                if ($user->isDirty('email')) {
                    $user->email_verified_at = null;
                }
                $user->save();

                return $user->refresh();
            });
        } catch (QueryException $error) {
            // The unique index remains authoritative for simultaneous email edits.
            if (($error->errorInfo[0] ?? '') === '23000' && str_contains(strtolower($error->getMessage()), 'email')) {
                throw ValidationException::withMessages(['email' => 'Ese correo ya está registrado.']);
            }
            throw $error;
        }
    }

    public function changePassword(User $actor, string $uuid, int $version, array $input, ?string $site = null): void
    {
        try {
            DB::transaction(function () use ($actor, $uuid, $version, $input, $site): void {
                $user = $this->owner($actor, $site, true);
                $this->assertVersion($user, $uuid, $version);
                $data = Validator::make($input, [
                    'current_password' => ['required', 'string'],
                    'password' => ProfileInput::newPasswordRules(),
                ])->validate();
                if (! Hash::check($data['current_password'], $user->password)) {
                    throw ValidationException::withMessages(['current_password' => 'La contraseña actual no es correcta.']);
                }
                $user->forceFill(['password' => Hash::make($data['password']), 'remember_token' => Str::random(60)])->save();
                // Existing observer revokes every API family and camera grant in this transaction.
            });
        } catch (QueryException $error) {
            // SQL exceptions can contain the credential hash in their bindings.
            // Preserve a type-only diagnostic, not the query, bindings or exception chain.
            Log::warning('account.password_write.failed', ['exception_type' => $error::class]);
            throw new ApiV1Exception(503, 'account.password_unavailable', 'Password change unavailable', 'The password operation could not be completed. Do not retry automatically.');
        }
    }

    public static function etag(User $user): string
    {
        return '"'.$user->api_uuid.':'.$user->account_version.'"';
    }

    public static function present(User $user): array
    {
        return [
            'user_uuid' => $user->api_uuid, 'name' => $user->name,
            'first_name' => $user->first_name, 'paternal_last_name' => $user->paternal_last_name,
            'maternal_last_name' => $user->maternal_last_name, 'phone' => $user->phone,
            'email' => $user->email, 'email_verified_at' => $user->email_verified_at?->utc()->toISOString(),
            'role_key' => $user->role === 'admin' ? 'administrator' : 'operator',
            'status_key' => 'active', 'version' => (int) $user->account_version,
        ];
    }

    private function owner(User $actor, ?string $site, bool $lock): User
    {
        $query = User::query()->whereKey($actor->getKey());
        $user = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($user === null || $user->estado !== 'Activo' || ! in_array($user->role, ['admin', 'usuario'], true)) {
            throw new ApiV1Exception(401, 'auth.token_revoked', 'Authentication required', 'Sign in again.');
        }
        if ($site !== null) {
            $token = $actor->currentAccessToken();
            if (! $token instanceof PersonalAccessToken || ! PersonalAccessToken::query()->whereKey($token->getKey())
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists()) {
                throw new ApiV1Exception(401, 'auth.token_revoked', 'Authentication required', 'Sign in again.');
            }
            if (! DB::table('api_site_memberships')->where('user_id', $user->id)->where('site_key', $site)->where('is_active', true)->exists()) {
                throw new ApiV1Exception(404, 'resource.not_found', 'Resource not found', 'The requested site was not found.');
            }
        }

        return $user;
    }

    private function assertVersion(User $user, string $uuid, int $version): void
    {
        if ($user->api_uuid !== $uuid || (int) $user->account_version !== $version) {
            throw new ApiV1Exception(412, 'resource.version_conflict', 'Profile changed', 'Read the current profile before editing again.');
        }
    }
}
