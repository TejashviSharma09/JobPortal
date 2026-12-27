<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

class RealtimeChannelController extends Controller
{
    public function __invoke(Request $request)
    {
        // Explicit POST on the session/verified/CSRF-protected web stack.
        // Do not register a second, CSRF-exempt broadcasting route.
        $request->validate([
            'socket_id' => ['required', 'string', 'regex:/^\d+\.\d+$/D', 'max:64'],
            'channel_name' => ['required', 'string', 'max:128'],
        ]);
        abort_unless(preg_match('/^(private-users\.[1-9]\d*\.applications|private-companies\.[1-9]\d*\.recruitment|presence-companies\.[1-9]\d*\.presence)$/D', $request->input('channel_name')), 403);
        abort_unless(config('broadcasting.default') === 'reverb', 404);
        require base_path('routes/channels.php');

        return Broadcast::auth($request);
    }
}
