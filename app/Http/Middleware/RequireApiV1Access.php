<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiV1Response;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RequireApiV1Access
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $principal = $request->user();

        if ($principal === null) {
            return ApiV1Response::problem(
                $request,
                401,
                'auth.token_revoked',
                'Authentication required',
                'A valid bearer token is required.',
            );
        }

        if (! $principal instanceof User || ! $principal->tokenCan($scope)) {
            return ApiV1Response::problem(
                $request,
                403,
                'authorization.scope_denied',
                'Scope denied',
                'The authenticated principal cannot perform this operation.',
            );
        }

        $siteKey = (string) $request->route('site_key');

        if (! $this->humanRoleAllows($principal, $scope)) {
            return ApiV1Response::problem(
                $request,
                403,
                'authorization.scope_denied',
                'Scope denied',
                'The authenticated principal cannot perform this operation.',
            );
        }

        if (! $this->humanCanAccessSite($principal, $siteKey)) {
            return ApiV1Response::problem(
                $request,
                404,
                'resource.not_found',
                'Resource not found',
                'The requested site was not found.',
            );
        }

        return $next($request);
    }

    private function humanCanAccessSite(User $user, string $siteKey): bool
    {
        if ($user->estado !== 'Activo') {
            return false;
        }

        return DB::table('api_site_memberships')
            ->where('user_id', $user->getKey())
            ->where('site_key', $siteKey)
            ->where('is_active', true)
            ->exists();
    }

    private function humanRoleAllows(User $user, string $scope): bool
    {
        if ($user->role === 'admin') {
            return true;
        }

        return in_array($scope, [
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
        ], true);
    }
}
