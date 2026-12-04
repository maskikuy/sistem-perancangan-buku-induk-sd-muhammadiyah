<?php

namespace App\Http\Controllers\Wali;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotifikasiController extends Controller
{
    /**
     * Tampilkan halaman pusat notifikasi di PWA Wali Murid
     */
    public function index()
    {
        $notifikasi = Notifikasi::where('user_id', Auth::id())
                                ->latest()
                                ->paginate(20);

        $unreadCount = Notifikasi::where('user_id', Auth::id())
                                 ->where('is_dibaca', false)
                                 ->count();

        return view('wali.notifikasi', compact('notifikasi', 'unreadCount'));
    }

    /**
     * Tandai satu notifikasi sudah dibaca lalu arahkan ke tautannya
     */
    public function baca($id)
    {
        $notif = Notifikasi::where('user_id', Auth::id())->findOrFail($id);
        $notif->update([
            'is_dibaca' => true,
            'dibaca_at' => now(),
        ]);

        return redirect($notif->tautan ?: route('wali.notifikasi.index'));
    }

    /**
     * Tandai seluruh notifikasi milik wali sebagai sudah dibaca
     */
    public function bacaSemua()
    {
        Notifikasi::where('user_id', Auth::id())
                  ->where('is_dibaca', false)
                  ->update([
                      'is_dibaca' => true,
                      'dibaca_at' => now(),
                  ]);

        return back()->with('success', 'Semua pemberitahuan telah ditandai sudah dibaca.');
    }

    /**
     * Endpoint JSON ringan untuk polling real-time notifikasi pengumuman di PWA
     */
    public function cekTerbaru()
    {
        $unreadCount = Notifikasi::where('user_id', Auth::id())
                                 ->where('is_dibaca', false)
                                 ->count();

        $latest = Notifikasi::where('user_id', Auth::id())
                            ->where('is_dibaca', false)
                            ->latest()
                            ->first();

        return response()->json([
            'unread_count' => $unreadCount,
            'latest'       => $latest ? [
                'id'         => $latest->id,
                'judul'      => $latest->judul,
                'pesan'      => $latest->pesan,
                'tipe'       => $latest->tipe,
                'tautan'     => $latest->tautan ?: route('wali.notifikasi.index'),
                'created_at' => $latest->created_at->diffForHumans(),
            ] : null,
        ]);
    }
}
