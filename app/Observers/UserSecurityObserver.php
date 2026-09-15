<?php

namespace App\Observers;

use App\Models\User;
use App\Services\Auth\HumanTokenService;
use Illuminate\Support\Str;

final class UserSecurityObserver
{
    public function __construct(private readonly HumanTokenService $tokens) {}

    public function creating(User $user): void
    {
        if (! is_string($user->api_uuid) || ! Str::isUuid($user->api_uuid)) {
            $user->api_uuid = (string) Str::uuid();
        }
    }

    public function updated(User $user): void
    {
        $passwordChanged = $user->wasChanged('password');
        $accountDisabled = $user->wasChanged('estado') && $user->estado !== 'Activo';
        $authorizationChanged = $user->wasChanged('role');

        if ($passwordChanged || $accountDisabled || $authorizationChanged) {
            $this->tokens->revokeAllForUser($user);
        }
    }

    public function deleting(User $user): void
    {
        $this->tokens->revokeAllForUser($user);
    }
}
