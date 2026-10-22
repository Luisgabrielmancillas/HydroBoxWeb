<?php

namespace App\Observers;

use App\Models\User;
use App\Services\Auth\HumanTokenService;
use Illuminate\Support\Facades\DB;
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
        if ($user->wasChanged('account_version')) {
            $user->refresh();
        }
    }

    public function updating(User $user): void
    {
        if ($user->isDirty(['name', 'first_name', 'paternal_last_name', 'maternal_last_name', 'phone',
            'email', 'email_verified_at', 'password', 'role', 'estado'])) {
            // Atomic increment also covers existing broker/lifecycle/model writes.
            $user->account_version = DB::raw('account_version + 1');
        }
    }

    public function deleting(User $user): void
    {
        $this->tokens->revokeAllForUser($user);
    }
}
