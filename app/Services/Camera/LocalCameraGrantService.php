<?php

namespace App\Services\Camera;

use App\Exceptions\ApiV1Exception;
use App\Models\ApiRefreshToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;
use Laravel\Sanctum\PersonalAccessToken;

/** Server-side proof only. No media, persistence, WHEP demand or new credentials. */
final class LocalCameraGrantService
{
    private const PREFIX = 'api-lcam-grant-1.';

    private const FIELDS = ['v', 'purpose', 'scope', 'user_id', 'family_uuid', 'site_key',
        'device_key', 'challenge', 'issued_at', 'expires_at'];

    public function issue(User $user, string $site, string $device, string $challenge): array
    {
        $this->binding($site, $device, $challenge);
        $token = $user->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            $this->denied();
        }

        return DB::transaction(function () use ($user, $token, $site, $device, $challenge): array {
            $now = CarbonImmutable::now('UTC');
            $current = $this->user((int) $user->getKey(), $site);
            $access = $this->access($current, (int) $token->getKey(), $now);
            $family = ApiRefreshToken::query()->where('user_id', $current->getKey())
                ->where('access_token_id', $access->getKey())->whereNull('used_at')
                ->whereNull('revoked_at')->where('expires_at', '>', $now)->lockForUpdate()->first();
            if ($family === null || ! Str::isUuid($family->family_uuid)) {
                $this->denied();
            }
            $ttl = config('hydrobox.camera.session_ttl_seconds', 300);
            if (! is_int($ttl) || $ttl < 1 || $ttl > 300) {
                $this->unavailable();
            }
            $expires = min($now->getTimestamp() + $ttl, $family->expires_at->getTimestamp());
            $proof = ['v' => 1, 'purpose' => 'hydrobox-camera-local', 'scope' => 'camera:read',
                'user_id' => (int) $current->getKey(), 'family_uuid' => $family->family_uuid,
                'site_key' => $site, 'device_key' => $device, 'challenge' => $challenge,
                'issued_at' => $now->getTimestamp(), 'expires_at' => $expires];

            return ['v' => 1, 'transport' => 'unix-local', 'site_key' => $site,
                'device_key' => $device, 'challenge' => $challenge,
                'grant' => self::PREFIX.Crypt::encryptString(json_encode($proof, JSON_THROW_ON_ERROR)),
                'expires_at' => CarbonImmutable::createFromTimestampUTC($expires)->toISOString()];
        });
    }

    public function verify(string $site, string $device, string $challenge, string $grant): array
    {
        $this->binding($site, $device, $challenge);
        if (strlen($grant) > 3072 || ! str_starts_with($grant, self::PREFIX)) {
            $this->denied();
        }
        try {
            $proof = json_decode(Crypt::decryptString(substr($grant, strlen(self::PREFIX))), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException $error) {
            // Never attach the decryption error or original proof to a public exception.
            $this->denied();
        }
        $now = CarbonImmutable::now('UTC');
        if (! is_array($proof) || count($proof) !== count(self::FIELDS)
            || array_diff(self::FIELDS, array_keys($proof)) !== []
            || $proof['v'] !== 1 || $proof['purpose'] !== 'hydrobox-camera-local'
            || $proof['scope'] !== 'camera:read'
            || ! is_int($proof['user_id']) || $proof['user_id'] < 1
            || ! is_string($proof['family_uuid']) || ! Str::isUuid($proof['family_uuid'])
            || $proof['site_key'] !== $site || $proof['device_key'] !== $device
            || $proof['challenge'] !== $challenge || ! is_int($proof['issued_at'])
            || ! is_int($proof['expires_at']) || $proof['issued_at'] > $now->getTimestamp()
            || $proof['expires_at'] <= $now->getTimestamp()
            || $proof['expires_at'] <= $proof['issued_at']
            || $proof['expires_at'] - $proof['issued_at'] > 300) {
            $this->denied();
        }

        return DB::transaction(function () use ($proof, $site, $device, $now): array {
            $user = $this->user($proof['user_id'], $site);
            $families = ApiRefreshToken::query()->where('user_id', $user->getKey())
                ->where('family_uuid', $proof['family_uuid'])->whereNull('used_at')
                ->whereNull('revoked_at')->where('expires_at', '>', $now)->lockForUpdate()->get();
            if ($families->count() !== 1 || $families->first()->access_token_id === null) {
                $this->denied();
            }
            $this->access($user, (int) $families->first()->access_token_id, $now);

            return ['v' => 1, 'scope' => 'camera.local.read', 'site_key' => $site,
                'device_key' => $device,
                'valid_for_ms' => min(1000, ($proof['expires_at'] - $now->getTimestamp()) * 1000)];
        });
    }

    private function binding(string $site, string $device, string $challenge): void
    {
        if (config('hydrobox.camera.local_enabled', false) !== true) {
            $this->unavailable();
        }
        $configuredSite = config('hydrobox.core_site_key');
        $configuredDevice = config('hydrobox.core_device_key');
        foreach ([$configuredSite, $configuredDevice] as $key) {
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_-]{2,63}$/D', $key) !== 1) {
                $this->unavailable();
            }
        }
        if (! hash_equals($configuredSite, $site) || ! hash_equals($configuredDevice, $device)
            || preg_match('/^[0-9a-f]{64}$/D', $challenge) !== 1) {
            $this->denied();
        }
    }

    private function user(int $id, string $site): User
    {
        $user = User::query()->whereKey($id)->lockForUpdate()->first();
        if ($user === null || $user->estado !== 'Activo' || ! in_array($user->role, ['admin', 'usuario'], true)
            || ! DB::table('api_site_memberships')->where('user_id', $id)->where('site_key', $site)
                ->where('is_active', true)->exists()) {
            $this->denied();
        }

        return $user;
    }

    private function access(User $user, int $id, CarbonImmutable $now): PersonalAccessToken
    {
        $access = PersonalAccessToken::query()->whereKey($id)->first();
        if ($access === null || (int) $access->tokenable_id !== (int) $user->getKey()
            || $access->tokenable_type !== $user->getMorphClass() || ! $access->can('camera:read')
            || $access->expires_at === null || $access->expires_at->lessThanOrEqualTo($now)) {
            $this->denied();
        }

        return $access;
    }

    private function denied(): never
    {
        throw new ApiV1Exception(403, 'camera.local_denied', 'Camera permission denied', 'The local camera permission cannot be verified.');
    }

    private function unavailable(): never
    {
        throw new ApiV1Exception(503, 'camera.local_unavailable', 'Camera unavailable', 'Local camera authorization is not configured.');
    }
}
