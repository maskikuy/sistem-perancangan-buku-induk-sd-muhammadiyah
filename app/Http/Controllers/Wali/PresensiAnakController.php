<?php

namespace App\Http\Controllers\Wali;

use App\Http\Controllers\Controller;
use App\Models\MataPelajaran;
use App\Models\Presensi;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PresensiAnakController extends Controller
{
    protected function getAnakAktif()
    {
        $wali = Auth::user()->wali;
        if (! $wali) return null;

        $anakAktifId = session('anak_aktif_id');
        return $wali->siswa()->where('siswa.id', $anakAktifId)->first() ?? $wali->siswa()->first();
    }

    public function index(Request $request)
    {
        $anak = $this->getAnakAktif();

        if (! $anak) {
            return redirect()->route('wali.dashboard');
        }

        $this->authorize('view', $anak);

        $bulan   = $request->input('bulan', Carbon::now()->month);
        $tahun   = $request->input('tahun', Carbon::now()->year);
        $mapelId = $request->input('mapel_id');

        $daftarMapel = MataPelajaran::orderBy('nama_mapel')->get();

        $presensi = Presensi::with(['mataPelajaran', 'guru'])
                            ->where('siswa_id', $anak->id)
                            ->whereMonth('tanggal', $bulan)
                            ->whereYear('tanggal', $tahun)
                            ->when($mapelId, fn($q) => $q->where('mata_pelajaran_id', $mapelId))
                            ->orderBy('tanggal', 'desc')
                            ->get();

        $rekap = [
            'hadir'  => $presensi->where('status', 'hadir')->count(),
            'izin'   => $presensi->where('status', 'izin')->count(),
            'sakit'  => $presensi->where('status', 'sakit')->count(),
            'alpa'   => $presensi->where('status', 'alpa')->count(),
            'pulang' => $presensi->where('status', 'pulang_awal')->count(),
        ];

        return view('wali.presensi', compact('anak', 'presensi', 'rekap', 'bulan', 'tahun', 'daftarMapel', 'mapelId'));
    }
}
