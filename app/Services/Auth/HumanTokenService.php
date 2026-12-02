<?php

namespace App\Services\Auth;

use App\Exceptions\ApiV1Exception;
use App\Models\ApiRefreshToken;
use App\Models\User;
use App\Services\Camera\CameraSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

final class HumanTokenService
{
    private const ACCESS_MINUTES = 15;

    private const REFRESH_DAYS = 30;

    public function __construct(private readonly CameraSessionService $cameraSessions) {}

    public function issue(User $user, string $deviceName): array
    {
        return DB::transaction(function () use ($user, $deviceName): array {
            $current = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            if ($current === null || $current->estado !== 'Activo' || ! hash_equals($user->password, $current->password)) {
                throw new ApiV1Exception(401, 'auth.invalid_credentials', 'Authentication failed', 'The supplied credentials cannot be used.');
            }

            return $this->createPair($current, (string) Str::uuid(), $deviceName);
        });
    }

    public function rotate(string $plainRefreshToken): array
    {
        $tokenHash = hash('sha256', $plainRefreshToken);
        // Look up the owner, then lock user -> refresh consistently with password
        // changes/revocation. Re-read the refresh row under lock, never trust this lookup's state.
        $ownerId = ApiRefreshToken::query()->where('token_hash', $tokenHash)->value('user_id');

        $outcome = DB::transaction(function () use ($tokenHash, $ownerId): array {
            $user = $ownerId === null ? null : User::query()->whereKey($ownerId)->lockForUpdate()->first();
            $refresh = ApiRefreshToken::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($refresh === null || ! hash_equals($refresh->token_hash, $tokenHash)) {
                return ['error' => 'invalid'];
            }

            if ($refresh->used_at !== null) {
                $this->revokeFamily($refresh->family_uuid);

                return ['error' => 'reused'];
            }

            if ($refresh->revoked_at !== null) {
                return ['error' => 'revoked'];
            }

            if ($refresh->expires_at->isPast()) {
                $this->revokeFamily($refresh->family_uuid);

                return ['error' => 'expired'];
            }

            if ($user === null || $user->estado !== 'Activo') {
                $this->revokeFamily($refresh->family_uuid);

                return ['error' => 'revoked'];
            }

            $refresh->forceFill(['used_at' => now()])->save();
            if ($refresh->access_token_id !== null) {
                PersonalAccessToken::query()->whereKey($refresh->access_token_id)->delete();
            }

            return ['pair' => $this->createPair($user, $refresh->family_uuid, $refresh->device_name)];
        });

        if (isset($outcome['pair'])) {
            return $outcome['pair'];
        }

        throw match ($outcome['error']) {
            'reused' => new ApiV1Exception(
                409,
                'auth.refresh_reused',
                'Refresh token reuse detected',
                'The token family was revoked. Sign in again.',
            ),
            'expired' => new ApiV1Exception(
                401,
                'auth.token_expired',
                'Token expired',
                'The refresh token has expired. Sign in again.',
            ),
            default => new ApiV1Exception(
                401,
                'auth.token_revoked',
                'Token revoked',
                'The refresh token is invalid or revoked.',
            ),
        };
    }

    public function revokeCurrentFamily(User $user): void
    {
        $accessToken = $user->currentAccessToken();
        if ($accessToken === null) {
            return;
        }

        DB::transaction(function () use ($accessToken, $user): void {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $refresh = ApiRefreshToken::query()
                ->where('access_token_id', $accessToken->getKey())
                ->lockForUpdate()
                ->first();

            if ($refresh !== null) {
                $this->revokeFamily($refresh->family_uuid);
            } else {
                $accessToken->delete();
            }
        });
    }

    public function revokeAllForUser(User $user): void
    {
        DB::transaction(function () use ($user): void {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            ApiRefreshToken::query()
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->get();

            ApiRefreshToken::query()
                ->where('user_id', $user->getKey())
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);

            $user->tokens()->delete();
            $this->cameraSessions->closeAllForUser($user);
        });
    }

    private function createPair(User $user, string $familyUuid, string $deviceName): array
    {
        $accessExpiresAt = CarbonImmutable::now('UTC')->addMinutes(self::ACCESS_MINUTES);
        $refreshExpiresAt = CarbonImmutable::now('UTC')->addDays(self::REFRESH_DAYS);
        $access = $user->createToken(
            $deviceName,
            $this->abilitiesFor($user),
            $accessExpiresAt,
        );
        $plainRefreshToken = $this->randomToken();

        ApiRefreshToken::query()->create([
            'family_uuid' => $familyUuid,
            'user_id' => $user->getKey(),
            'access_token_id' => $access->accessToken->getKey(),
            'token_hash' => hash('sha256', $plainRefreshToken),
            'device_name' => $deviceName,
            'expires_at' => $refreshExpiresAt,
        ]);

        return [
            'token_type' => 'Bearer',
            'access_token' => $access->plainTextToken,
            'access_expires_at' => $accessExpiresAt->toISOString(),
            'refresh_token' => $plainRefreshToken,
            'refresh_expires_at' => $refreshExpiresAt->toISOString(),
        ];
    }

    private function revokeFamily(string $familyUuid): void
    {
        $tokens = ApiRefreshToken::query()
            ->where('family_uuid', $familyUuid)
            ->lockForUpdate()
            ->get();
        $accessTokenIds = $tokens->pluck('access_token_id')->filter()->all();

        ApiRefreshToken::query()
            ->where('family_uuid', $familyUuid)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        if ($accessTokenIds !== []) {
            PersonalAccessToken::query()->whereKey($accessTokenIds)->delete();
        }
        $this->cameraSessions->closeForFamily($familyUuid);
    }

    private function abilitiesFor(User $user): array
    {
        $read = [
            'profile:read',
            'profile:write',
            'catalog:read',
            'cycle:read',
            'telemetry:read',
            'command:read',
            'dosing:read',
            'automation:read',
            'alert:read',
            'alert:acknowledge',
            'camera:read',
        ];

        if ($user->role !== 'admin') {
            return $read;
        }

        return [...$read, 'cycle:write', 'command:write', 'dosing:write', 'automation:write', 'user:read', 'user:write'];
    }

    private function randomToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    }
}
