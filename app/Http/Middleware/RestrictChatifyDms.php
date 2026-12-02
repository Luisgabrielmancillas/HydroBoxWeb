<?php

namespace App\Http\Middleware;

use App\Support\ChatContacts;
use Closure;
use Illuminate\Http\Request;

final class RestrictChatifyDms
{
    public function handle(Request $request, Closure $next)
    {
        $peer = $request->route('id');
        if ($peer !== null) {
            abort_unless(ChatContacts::for($request->user())->whereKey($peer)->exists(), 404);
        }

        return $next($request);
    }
}
