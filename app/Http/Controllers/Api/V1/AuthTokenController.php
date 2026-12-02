<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiV1Exception;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IssueTokenRequest;
use App\Http\Requests\Api\V1\RefreshTokenRequest;
use App\Http\Responses\ApiV1Response;
use App\Models\User;
use App\Services\Auth\HumanTokenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

final class AuthTokenController extends Controller
{
    public function __construct(private readonly HumanTokenService $tokens) {}

    public function issue(IssueTokenRequest $request): Response
    {
        $payload = $request->validated();
        $user = User::query()->where('email', mb_strtolower(trim($payload['email'])))->first();

        if ($user === null
            || $user->estado !== 'Activo'
            || ! Hash::check($payload['password'], $user->password)) {
            throw new ApiV1Exception(
                401,
                'auth.invalid_credentials',
                'Authentication failed',
                'The supplied credentials cannot be used.',
            );
        }

        return ApiV1Response::success(
            $request,
            $this->tokens->issue($user, trim($payload['device_name'])),
        );
    }

    public function refresh(RefreshTokenRequest $request): Response
    {
        return ApiV1Response::success(
            $request,
            $this->tokens->rotate($request->validated('refresh_token')),
        );
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->tokenCan('profile:read')) {
            throw new ApiV1Exception(
                401,
                'auth.token_revoked',
                'Authentication required',
                'A valid bearer token is required.',
            );
        }

        $this->tokens->revokeCurrentFamily($user);

        return response()->noContent(204, [
            'X-Request-Id' => ApiV1Response::requestId($request),
        ]);
    }

    public function me(Request $request): Response
    {
        $user = $request->user();
        if (! $user instanceof User
            || $user->estado !== 'Activo'
            || ! $user->tokenCan('profile:read')) {
            throw new ApiV1Exception(
                401,
                'auth.token_revoked',
                'Authentication required',
                'A valid bearer token is required.',
            );
        }

        $roleKey = match ($user->role) {
            'admin' => 'administrator',
            'usuario' => 'operator',
            default => null,
        };
        $statusKey = match ($user->estado) {
            'Activo' => 'active',
            'Inactivo' => 'inactive',
            default => 'requested',
        };
        $siteKeys = DB::table('api_site_memberships')
            ->where('user_id', $user->getKey())
            ->where('is_active', true)
            ->orderBy('site_key')
            ->pluck('site_key')
            ->values()
            ->all();
        $scopes = $user->currentAccessToken()?->abilities ?? [];
        sort($scopes);

        return ApiV1Response::success($request, [
            'principal_uuid' => $user->api_uuid,
            'principal_type' => 'user',
            'name' => $user->name,
            'email' => $user->email,
            'role_key' => $roleKey,
            'status_key' => $statusKey,
            'site_keys' => $siteKeys,
            'scopes' => $scopes,
        ]);
    }
}
