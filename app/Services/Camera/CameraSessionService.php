<?php

namespace App\Services\Camera;

use App\Exceptions\ApiV1Exception;
use App\Models\ApiCameraSession;
use App\Models\ApiRefreshToken;
use App\Models\EdgePrincipal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

final class CameraSessionService
{
    /** @return array<string, mixed> */
    public function create(User $user, string $siteKey, string $idempotencyKey): array
    {
        $this->assertConfigured();
        $now = CarbonImmutable::now('UTC');
        $ttl = (int) config('hydrobox.camera.session_ttl_seconds', 300);

        return DB::transaction(function () use ($user, $siteKey, $idempotencyKey, $now, $ttl): array {
            $current = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $token = $user->currentAccessToken();
            if ($current->estado !== 'Activo' || ($token instanceof PersonalAccessToken
                && (! $token->exists || ! PersonalAccessToken::query()->whereKey($token->getKey())->exists()))) {
                throw new ApiV1Exception(401, 'auth.token_revoked', 'Authentication required', 'Sign in again.');
            }
            $familyUuid = null;
            if ($token instanceof PersonalAccessToken) {
                $familyUuid = ApiRefreshToken::query()
                    ->where('user_id', $user->getKey())
                    ->where('access_token_id', $token->getKey())
                    ->whereNull('revoked_at')
                    ->value('family_uuid');
                if ($familyUuid === null) {
                    throw new ApiV1Exception(401, 'auth.token_revoked', 'Authentication required', 'Sign in again.');
                }
            }
            $this->expire($siteKey, $now);

            $existing = ApiCameraSession::query()
                ->where('site_key', $siteKey)
                ->where('user_id', $user->getKey())
                ->where('idempotency_key', strtolower($idempotencyKey))
                ->first();
            if ($existing !== null) {
                if ($existing->auth_family_uuid !== $familyUuid) {
                    throw new ApiV1Exception(409, 'camera.session_conflict', 'Camera session conflict', 'Use a new camera request for this login.');
                }

                return $this->present($existing);
            }

            $active = ApiCameraSession::query()
                ->where('site_key', $siteKey)
                ->where('user_id', $user->getKey())
                ->whereNull('closed_at')
                ->where('expires_at', '>', $now)
                ->count();
            if ($active >= (int) config('hydrobox.camera.max_sessions_per_user', 2)) {
                throw new ApiV1Exception(
                    409,
                    'camera.session_limit',
                    'Camera session limit reached',
                    'Close an existing camera session before opening another one.',
                );
            }

            $session = new ApiCameraSession([
                'session_uuid' => strtolower((string) Str::uuid()),
                'site_key' => $siteKey,
                'user_id' => $user->getKey(),
                'auth_family_uuid' => $familyUuid,
                'idempotency_key' => strtolower($idempotencyKey),
                'status_key' => 'requested',
                'expires_at' => $now->addSeconds($ttl),
            ]);
            $token = $this->sessionToken($session);
            $session->token_hash = hash('sha256', $token);
            $session->save();

            return $this->present($session, $token);
        }, 3);
    }

    public function close(User $user, string $siteKey, string $sessionUuid): bool
    {
        return DB::transaction(function () use ($user, $siteKey, $sessionUuid): bool {
            $session = ApiCameraSession::query()
                ->where('session_uuid', strtolower($sessionUuid))
                ->where('site_key', $siteKey)
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();
            if ($session === null) {
                return false;
            }
            if ($session->closed_at === null) {
                $session->forceFill(['status_key' => 'closed', 'closed_at' => now('UTC')])->save();
            }

            return true;
        }, 3);
    }

    public function closeAllForUser(User $user): void
    {
        ApiCameraSession::query()
            ->where('user_id', $user->getKey())
            ->whereNull('closed_at')
            ->update(['status_key' => 'closed', 'closed_at' => now('UTC'), 'updated_at' => now('UTC')]);
    }

    public function closeForFamily(string $familyUuid): void
    {
        ApiCameraSession::query()
            ->where('auth_family_uuid', $familyUuid)
            ->whereNull('closed_at')
            ->update(['status_key' => 'closed', 'closed_at' => now('UTC'), 'updated_at' => now('UTC')]);
    }

    /** @return array<string, mixed> */
    public function demand(EdgePrincipal $principal): array
    {
        $this->assertConfigured();
        $now = CarbonImmutable::now('UTC');
        $this->expire($principal->site_key, $now);
        $sessions = ApiCameraSession::query()
            ->where('site_key', $principal->site_key)
            ->whereNull('closed_at')
            ->where('expires_at', '>', $now)
            ->orderBy('expires_at')
            ->get();
        if ($sessions->isEmpty()) {
            return ['active_sessions' => 0, 'transport' => 'webrtc-whip'];
        }

        $expiresAt = CarbonImmutable::parse($sessions->first()->expires_at)
            ->min($now->addSeconds((int) config('hydrobox.camera.publish_grant_ttl_seconds', 60)));
        $publishUrl = $this->relayUrl('whip', $principal->site_key, $principal->device_key);
        $token = $this->signedToken([
            'aud' => 'camera-publish',
            'site_key' => $principal->site_key,
            'device_key' => $principal->device_key,
            'exp' => $expiresAt->getTimestamp(),
        ]);

        return [
            'active_sessions' => $sessions->count(),
            'transport' => 'webrtc-whip',
            'publish_url' => $publishUrl,
            'access_token' => $token,
            'expires_at' => $expiresAt->toISOString(),
        ];
    }

    private function expire(string $siteKey, CarbonImmutable $now): void
    {
        ApiCameraSession::query()
            ->where('site_key', $siteKey)
            ->whereNull('closed_at')
            ->where('expires_at', '<=', $now)
            ->update(['status_key' => 'expired', 'closed_at' => $now, 'updated_at' => $now]);
    }

    /** @return array<string, mixed> */
    private function present(ApiCameraSession $session, ?string $token = null): array
    {
        $token ??= $this->sessionToken($session);
        if (! hash_equals($session->token_hash, hash('sha256', $token))) {
            throw new ApiV1Exception(409, 'camera.session_conflict', 'Camera session conflict', 'The camera session cannot be resumed safely.');
        }

        return [
            'session_uuid' => $session->session_uuid,
            'site_key' => $session->site_key,
            'transport' => 'webrtc-whep',
            'status' => $session->status_key,
            'playback_url' => $this->relayUrl('whep', $session->site_key, $session->session_uuid),
            'access_token' => $token,
            'expires_at' => CarbonImmutable::parse($session->expires_at)->toISOString(),
        ];
    }

    private function sessionToken(ApiCameraSession $session): string
    {
        return $this->signedToken([
            'aud' => 'camera-playback',
            'session_uuid' => $session->session_uuid,
            'site_key' => $session->site_key,
            'user_id' => (int) $session->user_id,
            'exp' => CarbonImmutable::parse($session->expires_at)->getTimestamp(),
        ]);
    }

    /** @param array<string, int|string> $claims */
    private function signedToken(array $claims): string
    {
        ksort($claims);
        $payload = $this->base64Url((string) json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $signature = hash_hmac('sha256', $payload, (string) config('hydrobox.camera.signing_key'), true);

        return $payload.'.'.$this->base64Url($signature);
    }

    private function relayUrl(string $operation, string $siteKey, string $resource): string
    {
        $base = rtrim((string) config('hydrobox.camera.relay_base_url'), '/');

        return $base.'/'.rawurlencode($operation).'/sites/'.rawurlencode($siteKey).'/'.rawurlencode($resource);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function assertConfigured(): void
    {
        if (! (bool) config('hydrobox.camera.enabled', false)) {
            throw new ApiV1Exception(503, 'camera.unavailable', 'Camera unavailable', 'Camera streaming is disabled.');
        }
        $url = (string) config('hydrobox.camera.relay_base_url');
        $key = (string) config('hydrobox.camera.signing_key');
        if (CameraRelayOrigin::fromUrl($url) === null || strlen($key) < 32) {
            throw new ApiV1Exception(503, 'camera.unavailable', 'Camera unavailable', 'Camera streaming is not configured safely.');
        }
    }
}
