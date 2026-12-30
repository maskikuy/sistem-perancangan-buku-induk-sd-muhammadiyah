<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Presensi;
use App\Models\TahunAjaran;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;

class LaporanController extends Controller
{
    public function presensi(Request $request)
    {
        $daftarKelas = Kelas::orderBy('tingkat')->get();
        $daftarMapel = MataPelajaran::orderBy('nama_mapel')->get();
        $kelasId = $request->input('kelas_id', $daftarKelas->first()?->id);
        $mapelId = $request->input('mapel_id');
        $bulan = $request->input('bulan', Carbon::now()->month);
        $tahun = $request->input('tahun', Carbon::now()->year);

        $presensi = Presensi::with(['siswa', 'mataPelajaran', 'guru'])
                            ->where('kelas_id', $kelasId)
                            ->when($mapelId, fn($q) => $q->where('mata_pelajaran_id', $mapelId))
                            ->whereMonth('tanggal', $bulan)
                            ->whereYear('tanggal', $tahun)
                            ->orderBy('tanggal', 'desc')
                            ->get();

        return view('admin.laporan.presensi', compact('daftarKelas', 'daftarMapel', 'kelasId', 'mapelId', 'bulan', 'tahun', 'presensi'));
    }

    public function cetakPresensiPdf(Request $request)
    {
        $kelas = Kelas::with('waliKelas')->findOrFail($request->kelas_id);
        $mapelId = $request->input('mapel_id');
        $bulan = $request->input('bulan', Carbon::now()->month);
        $tahun = $request->input('tahun', Carbon::now()->year);

        $presensi = Presensi::with(['siswa', 'mataPelajaran', 'guru'])
                            ->where('kelas_id', $kelas->id)
                            ->when($mapelId, fn($q) => $q->where('mata_pelajaran_id', $mapelId))
                            ->whereMonth('tanggal', $bulan)
                            ->whereYear('tanggal', $tahun)
                            ->orderBy('tanggal', 'desc')
                            ->get();

        $pdf = Pdf::loadView('pdf.rekap-presensi', compact('kelas', 'bulan', 'tahun', 'presensi'))
                  ->setPaper('a4', 'landscape');

        $namaFile = "Rekap_Presensi_{$kelas->nama_kelas}_{$bulan}_{$tahun}.pdf";

        if ($request->input('format') === 'base64') {
            return response()->json([
                'filename' => $namaFile,
                'base64'   => base64_encode($pdf->output()),
            ]);
        }

        return $pdf->stream($namaFile);
    }
}
