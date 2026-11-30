<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class ChatContacts
{
    public static function for(User $user): Builder
    {
        $eligible = User::query()->where('estado', 'Activo')->whereNotNull('email_verified_at');
        $administrator = (clone $eligible)->where('role', 'admin')->orderBy('id')->value('id');

        if ($user->isAdmin() && (int) $administrator === (int) $user->id) {
            return $eligible->where('role', 'usuario');
        }

        return $eligible->whereKey($user->isUser() ? ($administrator ?? 0) : 0);
    }
}
