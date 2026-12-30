<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Presensi;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Services\AuditTrailService;
use App\Services\NotifikasiService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PresensiController extends Controller
{
    /**
     * Tampilkan form input presensi siswa berdasarkan mata pelajaran
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $guru = $user->guru;

        $kelasWali = $guru ? $guru->kelasWali : null;
        $daftarKelas = Kelas::orderBy('tingkat')->get();

        // Prioritaskan mata pelajaran yang diampu guru sesuai jadwal; jika kosong/admin, tampilkan semua
        $mapelIds = $guru ? Jadwal::where('guru_id', $guru->id)->pluck('mata_pelajaran_id')->unique() : collect();
        $daftarMapel = $mapelIds->isNotEmpty()
            ? MataPelajaran::whereIn('id', $mapelIds)->orderBy('nama_mapel')->get()
            : MataPelajaran::orderBy('nama_mapel')->get();

        $kelasId = $request->input('kelas_id', $kelasWali ? $kelasWali->id : $daftarKelas->first()?->id);
        $mapelId = $request->input('mapel_id', $daftarMapel->first()?->id);
        $tanggal = $request->input('tanggal', Carbon::today()->toDateString());

        $taAktif  = TahunAjaran::where('is_aktif', true)->first();
        $semAktif = Semester::where('is_aktif', true)->first();

        // Ambil siswa yang aktif di kelas ini
        $daftarSiswa = Siswa::whereHas('riwayatKelas', function ($q) use ($kelasId) {
            $q->where('kelas_id', $kelasId)->where('status_riwayat', 'aktif');
        })->orderBy('nama_lengkap')->get();

        // Ambil data presensi yang sudah tercatat pada tanggal, kelas, dan mata pelajaran tersebut
        $presensiTercatat = Presensi::where('kelas_id', $kelasId)
                                    ->whereDate('tanggal', $tanggal)
                                    ->where('mata_pelajaran_id', $mapelId)
                                    ->get()
                                    ->keyBy('siswa_id');

        // Integrasi Info Wali Kelas / Piket: cek apakah siswa sudah memiliki status izin atau pulang awal hari ini
        $infoWaliPiket = Presensi::where('kelas_id', $kelasId)
                                 ->whereDate('tanggal', $tanggal)
                                 ->whereNull('mata_pelajaran_id')
                                 ->whereIn('status', ['izin', 'sakit', 'pulang_awal'])
                                 ->get()
                                 ->keyBy('siswa_id');

        return view('guru.presensi.index', compact(
            'daftarKelas',
            'daftarMapel',
            'kelasId',
            'mapelId',
            'tanggal',
            'daftarSiswa',
            'presensiTercatat',
            'infoWaliPiket',
            'taAktif',
            'semAktif'
        ));
    }

    /**
     * Simpan / perbarui presensi siswa berdasarkan mata pelajaran & integrasi otomatis ke Wali Kelas
     */
    public function store(Request $request)
    {
        $request->validate([
            'kelas_id'          => ['required', 'exists:kelas,id'],
            'mata_pelajaran_id' => ['required', 'exists:mata_pelajaran,id'],
            'tanggal'           => ['required', 'date'],
            'presensi'          => ['required', 'array'],
            'presensi.*'        => ['required', 'in:hadir,izin,sakit,alpa,pulang_awal'],
        ]);

        $guru = Auth::user()->guru;
        $semAktif = Semester::where('is_aktif', true)->first();
        $mapel = MataPelajaran::find($request->mata_pelajaran_id);

        $siswaBermasalah = [];

        foreach ($request->presensi as $siswaId => $status) {
            $dataPresensi = [
                'kelas_id'    => $request->kelas_id,
                'semester_id' => $semAktif ? $semAktif->id : 1,
                'status'      => $status,
                'jam_masuk'   => $status === 'hadir' ? Carbon::now()->toTimeString() : null,
                'keterangan'  => $request->keterangan[$siswaId] ?? null,
                'guru_id'     => $guru ? $guru->id : null,
            ];

            $existing = Presensi::where('siswa_id', $siswaId)
                                ->whereDate('tanggal', $request->tanggal)
                                ->where('mata_pelajaran_id', $request->mata_pelajaran_id)
                                ->first();

            if ($existing) {
                $existing->update($dataPresensi);
            } else {
                Presensi::create(array_merge($dataPresensi, [
                    'siswa_id'          => $siswaId,
                    'tanggal'           => $request->tanggal,
                    'mata_pelajaran_id' => $request->mata_pelajaran_id,
                ]));
            }

            if (in_array($status, ['alpa', 'sakit'])) {
                $siswa = Siswa::find($siswaId);
                if ($siswa) {
                    $siswaBermasalah[] = $siswa->nama_lengkap . ' (' . strtoupper($status) . ')';
                }
            }
        }

        // Integrasi Otomatis ke Wali Kelas: kirim notifikasi jika Guru Mapel mencatat siswa Alpa / Sakit
        $kelas = Kelas::with('waliKelas.user')->find($request->kelas_id);
        if (!empty($siswaBermasalah) && $kelas?->waliKelas?->user_id && $kelas->waliKelas->user_id !== Auth::id()) {
            NotifikasiService::kirim(
                $kelas->waliKelas->user_id,
                'Info Absensi Mapel ' . ($mapel?->nama_mapel ?? ''),
                'Guru Mapel mencatat ketidakhadiran pada ' . $request->tanggal . ': ' . implode(', ', $siswaBermasalah),
                'presensi_mapel',
                '/guru/presensi/rekap-wali?kelas_id=' . $kelas->id . '&tanggal=' . $request->tanggal
            );
        }

        AuditTrailService::catat('UPDATE', 'presensi', null, null, [
            'kelas_id'          => $request->kelas_id,
            'mata_pelajaran_id' => $request->mata_pelajaran_id,
            'tanggal'           => $request->tanggal,
        ]);

        return back()->with('success', 'Absensi mata pelajaran ' . ($mapel?->nama_mapel ?? '') . ' berhasil disimpan dan otomatis terintegrasi dengan Wali Kelas!');
    }

    /**
     * Halaman Rekap Terintegrasi untuk Wali Kelas: melihat absensi dari semua Guru Mata Pelajaran
     */
    public function rekapWali(Request $request)
    {
        $guru = Auth::user()->guru;
        $kelasWali = $guru ? $guru->kelasWali : null;
        $daftarKelas = Kelas::orderBy('tingkat')->get();

        $kelasId = $request->input('kelas_id', $kelasWali ? $kelasWali->id : $daftarKelas->first()?->id);
        $tanggal = $request->input('tanggal', Carbon::today()->toDateString());

        $taAktif  = TahunAjaran::where('is_aktif', true)->first();
        $semAktif = Semester::where('is_aktif', true)->first();

        $daftarSiswa = Siswa::whereHas('riwayatKelas', function ($q) use ($kelasId) {
            $q->where('kelas_id', $kelasId)->where('status_riwayat', 'aktif');
        })->orderBy('nama_lengkap')->get();

        // Seluruh catatan presensi pada kelas & tanggal tersebut (lintas semua mata pelajaran + catatan piket/wali)
        $presensiHariIni = Presensi::with(['mataPelajaran', 'guru'])
                                   ->where('kelas_id', $kelasId)
                                   ->where('tanggal', $tanggal)
                                   ->get();

        $presensiPerSiswa = $presensiHariIni->groupBy('siswa_id');

        // Daftar mata pelajaran yang sudah diabsen hari ini di kelas tersebut
        $mapelTercatat = $presensiHariIni->whereNotNull('mata_pelajaran_id')
                                         ->pluck('mataPelajaran')
                                         ->unique('id')
                                         ->values();

        return view('guru.presensi.rekap-wali', compact(
            'daftarKelas',
            'kelasId',
            'tanggal',
            'daftarSiswa',
            'presensiPerSiswa',
            'mapelTercatat',
            'taAktif',
            'semAktif'
        ));
    }
}
