<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Realtime\Realtime;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Str;

/**
 * Otorisasi channel WebSocket untuk PENGUNJUNG (tanpa login):
 *  - presence-online            → semua pengunjung (untuk status online)
 *  - private-chat.{publicId}    → hanya pemilik token chat tersebut
 */
class RealtimeAuthController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless(Realtime::enabled(), 404);

        $data = $request->validate([
            'socket_id' => ['required', 'string', 'regex:/^\d+\.\d+$/'],
            'channel_name' => ['required', 'string', 'max:200'],
            'visitor_id' => ['nullable', 'uuid'],
        ]);

        $pusher = Broadcast::driver('reverb')->getPusher();
        $channel = $data['channel_name'];

        if ($channel === 'presence-'.Realtime::PRESENCE_CHANNEL) {
            abort_unless(filled($data['visitor_id'] ?? null), 403);

            $memberId = 'v-'.$data['visitor_id'];
            $json = $pusher->authorizePresenceChannel($channel, $data['socket_id'], $memberId, ['id' => $memberId, 'type' => 'visitor']);

            return response($json, 200, ['Content-Type' => 'application/json']);
        }

        if (Str::startsWith($channel, 'private-chat.')) {
            $conversation = ChatConversation::findForVisitor(Str::after($channel, 'private-chat.'), $request->header('X-Chat-Token'));

            abort_unless($conversation, 403);

            return response($pusher->authorizeChannel($channel, $data['socket_id']), 200, ['Content-Type' => 'application/json']);
        }

        abort(403);
    }
}
