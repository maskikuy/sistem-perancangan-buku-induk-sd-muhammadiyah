<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PushSubscriptionController extends Controller
{
    /**
     * Menyimpan atau memperbarui langganan Web Push Notification browser pengguna
     */
    public function store(Request $request)
    {
        $request->validate([
            'endpoint'         => ['required', 'url'],
            'keys.p256dh'      => ['nullable', 'string'],
            'keys.auth'        => ['nullable', 'string'],
            'content_encoding' => ['nullable', 'string', 'max:30'],
        ]);

        $endpoint = $request->input('endpoint');
        $hash = hash('sha256', $endpoint);

        PushSubscription::updateOrCreate(
            ['endpoint_hash' => $hash],
            [
                'user_id'          => Auth::id(),
                'endpoint'         => $endpoint,
                'public_key'       => $request->input('keys.p256dh'),
                'auth_token'       => $request->input('keys.auth'),
                'content_encoding' => $request->input('content_encoding', 'aes128gcm'),
            ]
        );

        return response()->json(['status' => 'subscribed']);
    }

    /**
     * Menghapus langganan Web Push Notification saat pengguna logout atau menonaktifkan notifikasi
     */
    public function destroy(Request $request)
    {
        $request->validate([
            'endpoint' => ['required', 'url'],
        ]);

        $hash = hash('sha256', $request->input('endpoint'));

        PushSubscription::where('user_id', Auth::id())
                        ->where('endpoint_hash', $hash)
                        ->delete();

        return response()->json(['status' => 'unsubscribed']);
    }
}
