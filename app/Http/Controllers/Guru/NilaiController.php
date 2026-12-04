<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Nilai;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Services\AuditTrailService;
use App\Services\NotifikasiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NilaiController extends Controller
{
    /**
     * Tampilkan form input nilai per kelas, mata pelajaran, dan jenis penilaian
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $guru = $user->guru;
        $kelasWali = $guru ? $guru->kelasWali : null;
        $mapelDiampuGuru = $guru ? Jadwal::where('guru_id', $guru->id)->pluck('mata_pelajaran_id')->unique() : collect();

        $daftarKelas = Kelas::orderBy('tingkat')->get();
        $daftarMapel = MataPelajaran::orderBy('nama_mapel')->get();

        $kelasId = $request->input('kelas_id', $kelasWali ? $kelasWali->id : $daftarKelas->first()?->id);
        $defaultMapel = $mapelDiampuGuru->isNotEmpty() ? $mapelDiampuGuru->first() : $daftarMapel->first()?->id;
        $mapelId = $request->input('mapel_id', $defaultMapel);
        $jenisNilai = $request->input('jenis_nilai', 'pts'); // tugas, uh, pts, pas

        $taAktif  = TahunAjaran::where('is_aktif', true)->first();
        $semAktif = Semester::where('is_aktif', true)->first();

        // Ambil siswa di kelas ini
        $daftarSiswa = Siswa::whereHas('riwayatKelas', function ($q) use ($kelasId) {
            $q->where('kelas_id', $kelasId)->where('status_riwayat', 'aktif');
        })->orderBy('nama_lengkap')->get();

        // Ambil nilai yang sudah tersimpan
        $nilaiTersimpan = Nilai::where('kelas_id', $kelasId)
                               ->where('mata_pelajaran_id', $mapelId)
                               ->where('jenis_nilai', $jenisNilai)
                               ->where('semester_id', $semAktif ? $semAktif->id : 1)
                               ->get()
                               ->keyBy('siswa_id');

        return view('guru.nilai.index', compact(
            'daftarKelas',
            'daftarMapel',
            'kelasId',
            'mapelId',
            'jenisNilai',
            'daftarSiswa',
            'nilaiTersimpan',
            'taAktif',
            'semAktif'
        ));
    }

    /**
     * Simpan nilai sekelas (status awal 'menunggu' approval Wali Kelas)
     */
    public function store(Request $request)
    {
        $request->validate([
            'kelas_id'          => ['required', 'exists:kelas,id'],
            'mata_pelajaran_id' => ['required', 'exists:mata_pelajaran,id'],
            'jenis_nilai'       => ['required', 'in:tugas,uh,pts,pas'],
            'nilai'             => ['required', 'array'],
            'nilai.*'           => ['nullable', 'numeric', 'between:0,100'],
        ]);

        $guru = Auth::user()->guru;
        $semAktif = Semester::where('is_aktif', true)->first();
        $kelas = Kelas::with('waliKelas.user')->find($request->kelas_id);
        $mapel = MataPelajaran::find($request->mata_pelajaran_id);

        $jumlahDisimpan = 0;

        foreach ($request->nilai as $siswaId => $angka) {
            if ($angka !== null && $angka !== '') {
                Nilai::updateOrCreate(
                    [
                        'siswa_id'          => $siswaId,
                        'kelas_id'          => $request->kelas_id,
                        'mata_pelajaran_id' => $request->mata_pelajaran_id,
                        'jenis_nilai'       => $request->jenis_nilai,
                        'semester_id'       => $semAktif ? $semAktif->id : 1,
                    ],
                    [
                        'nilai_angka'            => $angka,
                        'capaian_kompetensi'     => $request->capaian[$siswaId] ?? null,
                        'guru_id'                => $guru ? $guru->id : 1,
                        'status_persetujuan'     => 'menunggu',
                        'disetujui_oleh_user_id' => null,
                        'disetujui_pada'         => null,
                        'catatan_revisi'         => null,
                    ]
                );
                $jumlahDisimpan++;
            }
        }

        // Kirim notifikasi ke Wali Kelas jika penginput nilai bukan Wali Kelas tersebut
        if ($jumlahDisimpan > 0 && $kelas?->waliKelas?->user_id && $kelas->waliKelas->user_id !== Auth::id()) {
            NotifikasiService::kirim(
                $kelas->waliKelas->user_id,
                'Nilai Baru Menunggu Approval',
                'Guru Mapel menginput ' . $jumlahDisimpan . ' nilai ' . strtoupper($request->jenis_nilai) . ' untuk mapel ' . ($mapel?->nama_mapel ?? '') . ' kelas ' . $kelas->nama_kelas . '.',
                'approval_nilai',
                '/guru/nilai/rekap-wali?kelas_id=' . $kelas->id
            );
        }

        AuditTrailService::catat('UPDATE', 'nilai', null, null, [
            'kelas_id'          => $request->kelas_id,
            'mata_pelajaran_id' => $request->mata_pelajaran_id,
            'jenis_nilai'       => $request->jenis_nilai,
        ]);

        return back()->with('success', 'Nilai berhasil disimpan dan menunggu persetujuan (approve) Wali Kelas sebelum tampil di portal Wali Murid!');
    }

    /**
     * Halaman Rekap Hasil Belajar & Persetujuan (Approval) Wali Kelas
     */
    public function rekapWali(Request $request)
    {
        $guru = Auth::user()->guru;
        $kelasWali = $guru ? $guru->kelasWali : null;
        $daftarKelas = Kelas::orderBy('tingkat')->get();

        $kelasId      = $request->input('kelas_id', $kelasWali ? $kelasWali->id : $daftarKelas->first()?->id);
        $statusFilter = $request->input('status_filter'); // null, 'menunggu', 'disetujui', 'ditolak'
        $taAktif      = TahunAjaran::where('is_aktif', true)->first();
        $semAktif     = Semester::where('is_aktif', true)->first();

        $daftarSiswa = Siswa::whereHas('riwayatKelas', function ($q) use ($kelasId) {
            $q->where('kelas_id', $kelasId)->where('status_riwayat', 'aktif');
        })->orderBy('nama_lengkap')->get();

        $semId = $semAktif ? $semAktif->id : 1;

        // Ambil seluruh nilai siswa di kelas & semester aktif beserta relasi mapel & guru
        $semuaNilai = Nilai::with(['mataPelajaran', 'guru'])
                           ->where('kelas_id', $kelasId)
                           ->where('semester_id', $semId)
                           ->orderBy('mata_pelajaran_id')
                           ->get();

        $statistikApproval = [
            'menunggu'  => $semuaNilai->where('status_persetujuan', 'menunggu')->count(),
            'disetujui' => $semuaNilai->where('status_persetujuan', 'disetujui')->count(),
            'ditolak'   => $semuaNilai->where('status_persetujuan', 'ditolak')->count(),
        ];

        $nilaiTersaring = $statusFilter
            ? $semuaNilai->where('status_persetujuan', $statusFilter)
            : $semuaNilai;

        $nilaiPerSiswa = $nilaiTersaring->groupBy('siswa_id');

        return view('guru.nilai.rekap-wali', compact(
            'daftarKelas',
            'kelasId',
            'statusFilter',
            'daftarSiswa',
            'nilaiPerSiswa',
            'statistikApproval',
            'taAktif',
            'semAktif'
        ));
    }

    /**
     * Proses Approve / Tolak Nilai oleh Wali Kelas sebelum masuk ke Wali Murid
     */
    public function approveWali(Request $request)
    {
        $request->validate([
            'kelas_id'       => ['required', 'exists:kelas,id'],
            'aksi'           => ['required', 'in:setujui_semua,setujui_siswa,setujui_satu,tolak_nilai'],
            'siswa_id'       => ['nullable', 'exists:siswa,id'],
            'nilai_id'       => ['nullable', 'exists:nilai,id'],
            'catatan_revisi' => ['nullable', 'string', 'required_if:aksi,tolak_nilai'],
        ], [
            'catatan_revisi.required_if' => 'Alasan revisi wajib diisi jika menolak nilai.',
        ]);

        $semAktif = Semester::where('is_aktif', true)->first();
        $semId = $semAktif ? $semAktif->id : 1;

        if ($request->aksi === 'setujui_semua') {
            $nilaiMenunggu = Nilai::with('siswa.wali.user')
                                  ->where('kelas_id', $request->kelas_id)
                                  ->where('semester_id', $semId)
                                  ->whereIn('status_persetujuan', ['menunggu', 'ditolak'])
                                  ->get();

            Nilai::where('kelas_id', $request->kelas_id)
                 ->where('semester_id', $semId)
                 ->whereIn('status_persetujuan', ['menunggu', 'ditolak'])
                 ->update([
                     'status_persetujuan'     => 'disetujui',
                     'disetujui_oleh_user_id' => Auth::id(),
                     'disetujui_pada'         => now(),
                     'catatan_revisi'         => null,
                 ]);

            // Kirim notifikasi ke semua wali murid yang nilainya baru disetujui
            $userWaliIds = [];
            foreach ($nilaiMenunggu as $n) {
                foreach ($n->siswa?->wali ?? [] as $wali) {
                    if ($wali->user_id && !in_array($wali->user_id, $userWaliIds)) {
                        $userWaliIds[] = $wali->user_id;
                        NotifikasiService::kirim(
                            $wali->user_id,
                            'Hasil Belajar Disetujui Wali Kelas',
                            'Nilai hasil belajar ananda ' . $n->siswa->nama_lengkap . ' telah diverifikasi Wali Kelas dan dapat dilihat di Rapor PWA.',
                            'rapor_disetujui',
                            '/wali/nilai'
                        );
                    }
                }
            }

            AuditTrailService::catat('APPROVE_ALL', 'nilai', null, null, ['kelas_id' => $request->kelas_id]);
            return back()->with('success', 'Seluruh nilai kelas berhasil di-approve dan kini sudah tampil di Portal Wali Murid!');
        }

        if ($request->aksi === 'setujui_siswa' && $request->siswa_id) {
            Nilai::where('kelas_id', $request->kelas_id)
                 ->where('semester_id', $semId)
                 ->where('siswa_id', $request->siswa_id)
                 ->update([
                     'status_persetujuan'     => 'disetujui',
                     'disetujui_oleh_user_id' => Auth::id(),
                     'disetujui_pada'         => now(),
                     'catatan_revisi'         => null,
                 ]);

            $siswa = Siswa::with('wali.user')->find($request->siswa_id);
            foreach ($siswa?->wali ?? [] as $wali) {
                if ($wali->user_id) {
                    NotifikasiService::kirim(
                        $wali->user_id,
                        'Hasil Belajar Disetujui Wali Kelas',
                        'Nilai hasil belajar ananda ' . $siswa->nama_lengkap . ' telah diverifikasi Wali Kelas dan kini tersedia di Rapor PWA.',
                        'rapor_disetujui',
                        '/wali/nilai'
                    );
                }
            }

            AuditTrailService::catat('APPROVE_SISWA', 'nilai', $request->siswa_id, null, ['kelas_id' => $request->kelas_id]);
            return back()->with('success', 'Hasil belajar untuk ' . ($siswa?->nama_lengkap ?? 'siswa') . ' berhasil di-approve dan dikirim ke Wali Murid!');
        }

        if ($request->aksi === 'setujui_satu' && $request->nilai_id) {
            $nilai = Nilai::with(['siswa.wali.user', 'mataPelajaran'])->findOrFail($request->nilai_id);
            $nilai->update([
                'status_persetujuan'     => 'disetujui',
                'disetujui_oleh_user_id' => Auth::id(),
                'disetujui_pada'         => now(),
                'catatan_revisi'         => null,
            ]);

            foreach ($nilai->siswa?->wali ?? [] as $wali) {
                if ($wali->user_id) {
                    NotifikasiService::kirim(
                        $wali->user_id,
                        'Nilai Mapel Disetujui Wali Kelas',
                        'Nilai ' . strtoupper($nilai->jenis_nilai) . ' mapel ' . ($nilai->mataPelajaran?->nama_mapel ?? '') . ' ananda ' . $nilai->siswa->nama_lengkap . ' telah disetujui Wali Kelas.',
                        'rapor_disetujui',
                        '/wali/nilai'
                    );
                }
            }

            AuditTrailService::catat('APPROVE_SATU', 'nilai', $nilai->id);
            return back()->with('success', 'Nilai ' . ($nilai->mataPelajaran?->nama_mapel ?? '') . ' untuk ' . ($nilai->siswa?->nama_lengkap ?? '') . ' berhasil di-approve!');
        }

        if ($request->aksi === 'tolak_nilai' && $request->nilai_id) {
            $nilai = Nilai::with(['guru.user', 'siswa', 'mataPelajaran'])->findOrFail($request->nilai_id);
            $nilai->update([
                'status_persetujuan'     => 'ditolak',
                'disetujui_oleh_user_id' => Auth::id(),
                'disetujui_pada'         => now(),
                'catatan_revisi'         => $request->catatan_revisi,
            ]);

            if ($nilai->guru?->user_id && $nilai->guru->user_id !== Auth::id()) {
                NotifikasiService::kirim(
                    $nilai->guru->user_id,
                    'Revisi Nilai Diminta Wali Kelas',
                    'Nilai ' . strtoupper($nilai->jenis_nilai) . ' mapel ' . ($nilai->mataPelajaran?->nama_mapel ?? '') . ' untuk ' . ($nilai->siswa?->nama_lengkap ?? '') . ' dikembalikan. Catatan: ' . $request->catatan_revisi,
                    'revisi_nilai',
                    '/guru/nilai?kelas_id=' . $nilai->kelas_id . '&mapel_id=' . $nilai->mata_pelajaran_id . '&jenis_nilai=' . $nilai->jenis_nilai
                );
            }

            AuditTrailService::catat('REJECT_NILAI', 'nilai', $nilai->id, null, ['catatan' => $request->catatan_revisi]);
            return back()->with('success', 'Nilai ditandai perlu revisi dan dikembalikan ke Guru Mata Pelajaran.');
        }

        return back()->with('error', 'Aksi tidak valid.');
    }
}
