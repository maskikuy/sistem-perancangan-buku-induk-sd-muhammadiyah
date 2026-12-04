<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\Pengumuman;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\NotifikasiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class PengumumanController extends Controller
{
    public function index()
    {
        $pengumuman = Pengumuman::with(['pembuat', 'kelas'])->latest('tanggal_terbit')->paginate(15);
        $daftarKelas = Kelas::orderBy('tingkat')->get();

        return view('admin.pengumuman.index', compact('pengumuman', 'daftarKelas'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'judul'          => ['required', 'string', 'max:150'],
            'isi'            => ['required', 'string'],
            'sasaran'        => ['required', 'in:semua,guru,wali_semua,per_kelas'],
            'tanggal_terbit' => ['nullable', 'date'],
        ]);

        $tanggalTerbit = $request->filled('tanggal_terbit')
            ? \Carbon\Carbon::parse($request->tanggal_terbit)->setTimeFrom(\Carbon\Carbon::now())
            : now();

        $p = Pengumuman::create([
            'judul'           => $request->judul,
            'isi'             => $request->isi,
            'sasaran'         => $request->sasaran,
            'kelas_id'        => $request->sasaran === 'per_kelas' ? $request->kelas_id : null,
            'pembuat_user_id' => Auth::id(),
            'tanggal_terbit'  => $tanggalTerbit,
        ]);

        // Kirim notifikasi ke aplikasi PWA Wali Murid &/atau Guru sesuai sasaran pengumuman
        $this->kirimNotifikasiPengumuman($p);

        AuditTrailService::catat('CREATE', 'pengumuman', $p->id, null, ['judul' => $p->judul, 'tanggal_terbit' => $tanggalTerbit->toDateString()]);

        return redirect()->route('admin.pengumuman.index')->with('success', 'Pengumuman sekolah berhasil diterbitkan dan notifikasi telah dikirim ke aplikasi PWA!');
    }

    /**
     * Mengirim pemberitahuan otomatis ke penerima sasaran pengumuman
     */
    protected function kirimNotifikasiPengumuman(Pengumuman $p): void
    {
        $ringkasan = Str::limit($p->isi, 110);
        $judulNotif = 'Pengumuman: ' . $p->judul;

        if (in_array($p->sasaran, ['semua', 'wali_semua'])) {
            $waliUsers = User::role('wali')->where('is_aktif', true)->get();
            foreach ($waliUsers as $u) {
                NotifikasiService::kirim($u->id, $judulNotif, $ringkasan, 'pengumuman', '/wali/dashboard');
            }
        } elseif ($p->sasaran === 'per_kelas' && $p->kelas_id) {
            $waliUsers = User::role('wali')
                ->where('is_aktif', true)
                ->whereHas('wali.siswa.riwayatKelas', function ($q) use ($p) {
                    $q->where('kelas_id', $p->kelas_id)->where('status_riwayat', 'aktif');
                })
                ->get();
            foreach ($waliUsers as $u) {
                NotifikasiService::kirim($u->id, $judulNotif, $ringkasan, 'pengumuman', '/wali/dashboard');
            }
        }

        if (in_array($p->sasaran, ['semua', 'guru'])) {
            $guruUsers = User::whereHas('roles', function ($q) {
                $q->whereIn('name', ['guru', 'wali_kelas', 'guru_mapel']);
            })->where('is_aktif', true)->get();

            foreach ($guruUsers as $u) {
                NotifikasiService::kirim($u->id, $judulNotif, $ringkasan, 'pengumuman', '/guru/dashboard');
            }
        }
    }

    public function destroy($id)
    {
        $p = Pengumuman::findOrFail($id);
        $p->delete();

        AuditTrailService::catat('DELETE', 'pengumuman', $id);

        return redirect()->route('admin.pengumuman.index')->with('success', 'Pengumuman berhasil dihapus!');
    }
}
