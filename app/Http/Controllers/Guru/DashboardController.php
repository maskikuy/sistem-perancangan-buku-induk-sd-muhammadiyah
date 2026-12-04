<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Models\Pengajuan;
use App\Models\Presensi;
use App\Models\Siswa;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    /**
     * Dashboard Guru & Wali Kelas: Menampilkan kelas ampunan, jadwal hari ini, dan pengajuan menunggu
     */
    public function index()
    {
        $user = Auth::user();
        $guru = $user->guru;

        $kelasWali = $guru ? $guru->kelasWali : null;
        $totalSiswaWali = 0;
        $rekapPresensiHariIni = null;
        $mapelSudahAbsenHariIni = collect();

        if ($kelasWali) {
            $totalSiswaWali = Siswa::whereHas('riwayatKelas', function ($q) use ($kelasWali) {
                $q->where('kelas_id', $kelasWali->id)->where('status_riwayat', 'aktif');
            })->count();

            $hariIni = Carbon::today()->toDateString();
            $presensiHariIni = Presensi::with('mataPelajaran')
                                       ->where('kelas_id', $kelasWali->id)
                                       ->where('tanggal', $hariIni)
                                       ->get();

            $rekapPresensiHariIni = [
                'hadir'  => $presensiHariIni->where('status', 'hadir')->unique('siswa_id')->count(),
                'izin'   => $presensiHariIni->where('status', 'izin')->unique('siswa_id')->count(),
                'sakit'  => $presensiHariIni->where('status', 'sakit')->unique('siswa_id')->count(),
                'alpa'   => $presensiHariIni->where('status', 'alpa')->unique('siswa_id')->count(),
                'pulang' => $presensiHariIni->where('status', 'pulang_awal')->unique('siswa_id')->count(),
            ];

            $mapelSudahAbsenHariIni = $presensiHariIni->whereNotNull('mata_pelajaran_id')
                                                      ->pluck('mataPelajaran.nama_mapel')
                                                      ->filter()
                                                      ->unique()
                                                      ->values();
        }

        // Jadwal mengajar hari ini
        $namaHariIni = strtolower(Carbon::now()->isoFormat('dddd')); // senin, selasa, dll.
        $jadwalHariIni = $guru ? Jadwal::with(['kelas', 'mataPelajaran'])
                                      ->where('guru_id', $guru->id)
                                      ->where('hari', $namaHariIni)
                                      ->orderBy('jam_mulai')
                                      ->get() : collect();

        // Pengajuan izin & penjemputan siswa di kelasnya yang statusnya 'menunggu'
        $pengajuanMenunggu = Pengajuan::with(['siswa', 'wali', 'penjemputAlternatif'])
            ->where('status', 'menunggu')
            ->when($kelasWali, function ($q) use ($kelasWali) {
                $q->whereHas('siswa.riwayatKelas', function ($sq) use ($kelasWali) {
                    $sq->where('kelas_id', $kelasWali->id)->where('status_riwayat', 'aktif');
                });
            })
            ->latest()
            ->get();

        $taAktif  = \App\Models\TahunAjaran::where('is_aktif', true)->first();
        $semAktif = \App\Models\Semester::where('is_aktif', true)->first();

        // Mata pelajaran yang diampu oleh guru ini
        $mapelDiampu = $guru ? \App\Models\MataPelajaran::whereHas('jadwal', function($q) use ($guru) {
            $q->where('guru_id', $guru->id);
        })->get() : collect();

        // Total jam mengajar mingguan
        $totalJadwalMingguan = $guru ? Jadwal::where('guru_id', $guru->id)->count() : 0;

        // Pengumuman sekolah untuk guru
        $pengumuman = \App\Models\Pengumuman::whereIn('sasaran', ['semua', 'guru'])->latest('tanggal_terbit')->take(3)->get();

        return view('guru.dashboard', compact(
            'guru',
            'kelasWali',
            'totalSiswaWali',
            'rekapPresensiHariIni',
            'mapelSudahAbsenHariIni',
            'jadwalHariIni',
            'pengajuanMenunggu',
            'taAktif',
            'semAktif',
            'mapelDiampu',
            'totalJadwalMingguan',
            'pengumuman'
        ));
    }
}
