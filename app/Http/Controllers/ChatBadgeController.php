<?php

namespace App\Http\Controllers;

use App\Support\ChatContacts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChatBadgeController extends Controller
{
    public function count(Request $request)
    {
        $user = $request->user();

        // Chatify guarda mensajes en 'ch_messages' (from_id, to_id, seen, ...)
        // Contamos los que están dirigidos al usuario autenticado y no vistos.
        $unread = DB::table('ch_messages')
            ->where('to_id', $user->id)
            ->whereIn('from_id', ChatContacts::for($user)->select('id'))
            ->where('seen', 0)
            ->count();

        return response()->json(['unread' => $unread]);
    }
}
