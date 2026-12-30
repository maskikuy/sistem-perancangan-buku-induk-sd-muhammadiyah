<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CatatanWaliKelas;
use App\Models\Guru;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\MutasiSiswa;
use App\Models\Nilai;
use App\Models\Notifikasi;
use App\Models\Pengajuan;
use App\Models\Pengumuman;
use App\Models\PenjemputAlternatif;
use App\Models\Presensi;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Models\Wali;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlackBoxComprehensiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * 1-4: Autentikasi (Login Terpadu, Aktivasi Wali, Lupa Password & Logout, Proteksi Hak Akses)
     */
    public function test_autentikasi_dan_proteksi_hak_akses(): void
    {
        // 1. Login Terpadu (valid & invalid)
        $this->get('/login')->assertStatus(200);

        $this->post('/login', [
            'login'    => 'admin',
            'password' => 'salah-banget',
        ])->assertSessionHasErrors('login');
        $this->assertGuest();

        $this->post('/login', [
            'login'    => 'admin',
            'password' => 'password123',
        ])->assertRedirect('/admin/dashboard');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        // 2. Aktivasi Akun Wali Mandiri
        $this->get('/aktivasi-wali')->assertStatus(200);
        $this->post('/aktivasi-wali', [
            'nisn'                  => '0191234567',
            'kode_aktivasi'         => 'AKT-7788',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect('/wali/dashboard');
        $this->post('/logout');

        // Login pakai password baru hasil aktivasi
        $this->post('/login', [
            'login'    => 'wali1',
            'password' => 'rahasia123',
        ])->assertRedirect('/wali/dashboard');
        $this->post('/logout');

        // 3. Lupa Password & Logout
        $this->get('/forgot-password')->assertStatus(200);
        $this->get('/admin/dashboard')->assertRedirect('/login');

        // 4. Proteksi Hak Akses (Role Guard): Wali dilarang akses /admin/* & /guru/*
        $wali = User::where('username', 'wali1')->first();
        $this->actingAs($wali)->get('/admin/dashboard')->assertStatus(403);
        $this->actingAs($wali)->get('/guru/nilai')->assertStatus(403);
    }

    /**
     * 5-19: Seluruh Fitur Admin / TU & 20: Kepala Sekolah
     */
    public function test_semua_fitur_admin_tu_dan_kepala_sekolah(): void
    {
        $admin = User::where('username', 'admin')->first();
        $kepsek = User::where('username', 'kepsek')->first();

        // 5. Dashboard Admin
        $this->actingAs($admin)->get('/admin/dashboard')->assertStatus(200);

        // 6. Tambah Data Siswa (validasi kosong + simpan valid)
        $this->actingAs($admin)->get('/admin/siswa/create')->assertStatus(200);
        $this->actingAs($admin)->post('/admin/siswa', [])->assertSessionHasErrors(['nisn', 'nis', 'nama_lengkap', 'nama_panggilan']);

        $kelas1 = Kelas::first();
        $this->actingAs($admin)->post('/admin/siswa', [
            'nisn'             => '0199998888',
            'nis'              => '26999',
            'nama_lengkap'     => 'Umar Al-Faruq',
            'nama_panggilan'   => 'Umar',
            'jenis_kelamin'    => 'L',
            'tempat_lahir'     => 'Sleman',
            'tanggal_lahir'    => '2020-05-10',
            'agama'            => 'Islam',
            'alamat_jalan'     => 'Jl. Magelang Km 11',
            'tanggal_diterima' => '2026-07-15',
            'kelas_id'         => $kelas1->id,
            'nama_wali'        => 'Hendra Wijaya',
            'hubungan_wali'    => 'ayah',
            'no_telepon_wali'  => '081234000111',
        ])->assertRedirect();

        $siswaBaru = Siswa::where('nisn', '0199998888')->first();
        $this->assertNotNull($siswaBaru);

        // 7. Detail, Edit & Cari Siswa
        $this->actingAs($admin)->get('/admin/siswa?cari=0199998888')->assertStatus(200)->assertSee('Umar Al-Faruq');
        $this->actingAs($admin)->get('/admin/siswa/' . $siswaBaru->id)->assertStatus(200);
        $this->actingAs($admin)->get('/admin/siswa/' . $siswaBaru->id . '/edit')->assertStatus(200);
        $this->actingAs($admin)->put('/admin/siswa/' . $siswaBaru->id, [
            'nisn'          => '0199998888',
            'nis'           => '26999',
            'nama_lengkap'  => 'Umar Al-Faruq Edit',
            'jenis_kelamin' => 'L',
            'tempat_lahir'  => 'Sleman',
            'tanggal_lahir' => '2020-05-10',
            'agama'         => 'Islam',
            'alamat_jalan'  => 'Jl. Magelang Km 12',
            'status_siswa'  => 'aktif',
        ])->assertRedirect();
        $this->assertDatabaseHas('siswa', ['id' => $siswaBaru->id, 'nama_lengkap' => 'Umar Al-Faruq Edit']);

        // 8. Cetak PDF Buku Induk Resmi
        $pdfRes = $this->actingAs($admin)->get('/admin/siswa/' . $siswaBaru->id . '/cetak-buku-induk');
        $pdfRes->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $pdfRes->headers->get('content-type'));

        // 9. Mutasi Masuk & Keluar Siswa
        $this->actingAs($admin)->get('/admin/mutasi')->assertStatus(200);
        $this->actingAs($admin)->post('/admin/mutasi', [
            'siswa_id'            => $siswaBaru->id,
            'jenis_mutasi'        => 'keluar',
            'tanggal_mutasi'      => '2026-12-30',
            'sekolah_asal_tujuan' => 'SD Muhammadiyah Yogyakarta',
            'alasan'              => 'Orang tua pindah tugas',
        ])->assertRedirect();
        $this->assertDatabaseHas('siswa', ['id' => $siswaBaru->id, 'status_siswa' => 'mutasi_keluar']);

        // 10. Kenaikan Kelas Massal & Kelulusan
        $this->actingAs($admin)->get('/admin/kenaikan-kelas')->assertStatus(200);
        $kelas2 = Kelas::skip(1)->first();
        $farhan = Siswa::where('nama_panggilan', 'Farhan')->first();
        $this->actingAs($admin)->post('/admin/kenaikan-kelas/proses', [
            'kelas_asal_id'   => $kelas1->id,
            'kelas_tujuan_id' => $kelas2->id,
            'siswa_ids'       => [$farhan->id],
            'aksi'            => 'naik_kelas',
        ])->assertRedirect();

        // 11. Master Tahun Ajaran & Semester
        $this->actingAs($admin)->get('/admin/tahun-ajaran')->assertStatus(200);
        $this->actingAs($admin)->post('/admin/tahun-ajaran', [
            'nama' => '2027/2028',
        ])->assertRedirect();
        $taBaru = TahunAjaran::where('nama', '2027/2028')->first();
        $this->assertNotNull($taBaru);

        // 12. Master Kelas & Wali Kelas
        $this->actingAs($admin)->get('/admin/kelas')->assertStatus(200);
        $guru3 = Guru::whereHas('user', fn($q) => $q->where('username', 'guru3'))->first();
        $taAktif = TahunAjaran::where('is_aktif', true)->first();
        $this->actingAs($admin)->post('/admin/kelas', [
            'tahun_ajaran_id' => $taAktif->id,
            'nama_kelas'      => '3 Utsman Bin Affan',
            'tingkat'         => 3,
            'kapasitas'       => 28,
            'guru_id'         => $guru3->id,
        ])->assertRedirect();
        $this->assertDatabaseHas('kelas', ['nama_kelas' => '3 Utsman Bin Affan']);

        // 13. Master Mata Pelajaran (Ismuba)
        $this->actingAs($admin)->get('/admin/mata-pelajaran')->assertStatus(200);
        $this->actingAs($admin)->post('/admin/mata-pelajaran', [
            'kode_mapel' => 'THZ-01',
            'nama_mapel' => 'Tahfidz Al-Quran',
            'kelompok'   => 'ciri_khusus_muhammadiyah',
            'kkm'        => 80,
        ])->assertRedirect();
        $this->assertDatabaseHas('mata_pelajaran', ['kode_mapel' => 'THZ-01']);

        // 14. Master Guru & Akun Login
        $this->actingAs($admin)->get('/admin/guru')->assertStatus(200);
        $this->actingAs($admin)->post('/admin/guru', [
            'nip'           => '199201012020011009',
            'nama_lengkap'  => 'Zaid Bin Tsabit',
            'gelar'         => 'S.Pd.',
            'jenis_kelamin' => 'L',
            'no_telepon'    => '081999888777',
            'role_guru'     => 'guru_mapel',
            'username'      => 'guru4',
            'password'      => 'password123',
        ])->assertRedirect();
        $this->assertDatabaseHas('users', ['username' => 'guru4', 'role_aktif' => 'guru_mapel']);

        // 15. Jadwal Pelajaran
        $this->actingAs($admin)->get('/admin/jadwal')->assertStatus(200);
        $mapelTahfidz = MataPelajaran::where('kode_mapel', 'THZ-01')->first();
        $this->actingAs($admin)->post('/admin/jadwal', [
            'kelas_id'          => $kelas1->id,
            'mata_pelajaran_id' => $mapelTahfidz->id,
            'guru_id'           => $guru3->id,
            'hari'              => 'sabtu',
            'jam_mulai'         => '11:00',
            'jam_selesai'       => '12:00',
        ])->assertRedirect();
        $jadwalBaru = Jadwal::where('mata_pelajaran_id', $mapelTahfidz->id)->first();
        $this->assertNotNull($jadwalBaru);
        $this->actingAs($admin)->delete('/admin/jadwal/' . $jadwalBaru->id)->assertRedirect();

        // 16. Manajemen Akun Wali (Kode & Reset)
        $this->actingAs($admin)->get('/admin/akun-wali')->assertStatus(200);
        $waliObj = Wali::first();
        $this->actingAs($admin)->post('/admin/akun-wali/' . $waliObj->id . '/generate-kode')->assertRedirect();
        $this->actingAs($admin)->post('/admin/akun-wali/' . $waliObj->id . '/reset-password')->assertRedirect();

        // 17. Pengumuman Sekolah
        $this->actingAs($admin)->get('/admin/pengumuman')->assertStatus(200);
        $this->actingAs($admin)->post('/admin/pengumuman', [
            'judul'          => 'Pengumuman Uji Black Box',
            'isi'            => 'Isi pengumuman uji coba',
            'sasaran'        => 'semua',
            'tanggal_terbit' => '2026-12-30',
        ])->assertRedirect();
        $pengumumanUji = Pengumuman::where('judul', 'Pengumuman Uji Black Box')->first();
        $this->assertNotNull($pengumumanUji);
        $this->actingAs($admin)->delete('/admin/pengumuman/' . $pengumumanUji->id)->assertRedirect();

        // 18. Laporan & Cetak PDF Presensi
        $this->actingAs($admin)->get('/admin/laporan/presensi')->assertStatus(200);
        $pdfPresensi = $this->actingAs($admin)->get('/admin/laporan/presensi/cetak?kelas_id=' . $kelas1->id);
        $pdfPresensi->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $pdfPresensi->headers->get('content-type'));

        // 19. Audit Trail Log Aktivitas
        $this->actingAs($admin)->get('/admin/audit-logs')->assertStatus(200);
        $this->assertGreaterThan(0, AuditLog::count());

        // 20. Monitoring Akses Kepala Sekolah
        $this->actingAs($kepsek)->get('/admin/dashboard')->assertStatus(200);
        $this->actingAs($kepsek)->get('/admin/laporan/presensi')->assertStatus(200);
        $this->actingAs($kepsek)->get('/admin/siswa')->assertStatus(200);
        $this->actingAs($kepsek)->get('/admin/audit-logs')->assertStatus(200);
    }

    /**
     * 21-29: Guru / Wali Kelas & Piket Gerbang & 30-35: Wali Murid (PWA)
     */
    public function test_alur_guru_piket_dan_wali_murid_pwa(): void
    {
        $guruWali = User::where('username', 'guru1')->first();
        $guruMapel = User::where('username', 'guru3')->first();
        $waliUser = User::where('username', 'wali1')->first();
        $farhan = Siswa::where('nama_panggilan', 'Farhan')->first();
        $kelas1Id = $farhan->kelasAktif->kelas_id;
        $mapelBar = MataPelajaran::where('kode_mapel', 'BAR-01')->first();

        // 21. Dashboard Guru & Jadwal Mengajar
        $this->actingAs($guruWali)->get('/guru/dashboard')->assertStatus(200);
        $this->actingAs($guruWali)->get('/guru/jadwal')->assertStatus(200);
        $this->actingAs($guruMapel)->get('/guru/dashboard')->assertStatus(200);
        $this->actingAs($guruMapel)->get('/guru/jadwal')->assertStatus(200);

        // 22. Input Presensi per Mata Pelajaran (tanpa duplikasi saat edit ulang)
        $tgl = Carbon::today()->toDateString();
        $this->actingAs($guruMapel)->post('/guru/presensi', [
            'kelas_id'          => $kelas1Id,
            'mata_pelajaran_id' => $mapelBar->id,
            'tanggal'           => $tgl,
            'presensi'          => [$farhan->id => 'hadir'],
        ])->assertRedirect();

        $this->actingAs($guruMapel)->post('/guru/presensi', [
            'kelas_id'          => $kelas1Id,
            'mata_pelajaran_id' => $mapelBar->id,
            'tanggal'           => $tgl,
            'presensi'          => [$farhan->id => 'sakit'],
        ])->assertRedirect();

        $this->assertEquals(1, Presensi::where('siswa_id', $farhan->id)
            ->where('mata_pelajaran_id', $mapelBar->id)
            ->whereDate('tanggal', $tgl)
            ->count());

        // 23. Rekap Presensi Terintegrasi Wali Kelas
        $this->actingAs($guruWali)->get('/guru/presensi/rekap-wali')->assertStatus(200);

        // 24. Input Nilai Rapor oleh Guru (validasi > 100 / < 0 & simpan valid)
        $this->actingAs($guruMapel)->post('/guru/nilai', [
            'kelas_id'          => $kelas1Id,
            'mata_pelajaran_id' => $mapelBar->id,
            'jenis_nilai'       => 'pas',
            'nilai'             => [$farhan->id => 120],
        ])->assertSessionHasErrors('nilai.' . $farhan->id);

        $this->actingAs($guruMapel)->post('/guru/nilai', [
            'kelas_id'          => $kelas1Id,
            'mata_pelajaran_id' => $mapelBar->id,
            'jenis_nilai'       => 'pas',
            'nilai'             => [$farhan->id => 94],
            'capaian'           => [$farhan->id => 'Menguasai percakapan dasar Bahasa Arab.'],
        ])->assertRedirect();

        // 25. Rekap & Approval Nilai oleh Wali Kelas
        $this->actingAs($guruWali)->get('/guru/nilai/rekap-wali')->assertStatus(200);
        $this->actingAs($guruWali)->post('/guru/nilai/approve-wali', [
            'kelas_id' => $kelas1Id,
            'siswa_id' => $farhan->id,
            'aksi'     => 'setujui_siswa',
        ])->assertRedirect();

        // 26. Catatan Wali Kelas untuk Rapor
        $this->actingAs($guruWali)->get('/guru/catatan-rapor')->assertStatus(200);
        $this->actingAs($guruWali)->post('/guru/catatan-rapor', [
            'kelas_id' => $kelas1Id,
            'catatan'  => [$farhan->id => 'Akhlak mulia dan rajin beribadah.'],
        ])->assertRedirect();

        // 30. Dashboard PWA & Ganti Profil Anak
        $this->actingAs($waliUser)->get('/wali/dashboard')->assertStatus(200);
        $aisyah = Siswa::where('nama_panggilan', 'Aisyah')->first();
        $this->actingAs($waliUser)->post('/wali/pilih-anak', ['siswa_id' => $aisyah->id])->assertRedirect();
        $this->actingAs($waliUser)->post('/wali/pilih-anak', ['siswa_id' => $farhan->id])->assertRedirect();

        // 31. Profil Anak & Ajukan Koreksi Data
        $this->actingAs($waliUser)->withSession(['anak_aktif_id' => $farhan->id])->get('/wali/anak')->assertStatus(200);
        $this->actingAs($waliUser)->withSession(['anak_aktif_id' => $farhan->id])->post('/wali/anak/koreksi', [
            'keterangan_koreksi' => 'Mohon perbaiki penulisan nama jalan.',
        ])->assertRedirect();

        // 32. Riwayat Presensi & Jadwal Anak
        $this->actingAs($waliUser)->withSession(['anak_aktif_id' => $farhan->id])->get('/wali/presensi')->assertStatus(200);
        $this->actingAs($waliUser)->withSession(['anak_aktif_id' => $farhan->id])->get('/wali/jadwal')->assertStatus(200);

        // 33. Nilai Rapor & Capaian Pembelajaran
        $this->actingAs($waliUser)->withSession(['anak_aktif_id' => $farhan->id])->get('/wali/nilai')
            ->assertStatus(200)
            ->assertSee('Menguasai percakapan dasar Bahasa Arab.')
            ->assertSee('Akhlak mulia dan rajin beribadah.');

        // 34. Kelola Penjemput Alternatif
        $this->actingAs($waliUser)->get('/wali/penjemput')->assertStatus(200);
        $this->actingAs($waliUser)->post('/wali/penjemput', [
            'nama_lengkap' => 'Bude Sari',
            'hubungan'     => 'Tante / Bude',
            'no_telepon'   => '081777666555',
        ])->assertRedirect();
        $bude = PenjemputAlternatif::where('nama_lengkap', 'Bude Sari')->first();
        $this->assertNotNull($bude);
        $this->actingAs($waliUser)->delete('/wali/penjemput/' . $bude->id)->assertRedirect();

        // 35. Pengajuan Izin, Penjemputan & Batalkan
        $this->actingAs($waliUser)->withSession(['anak_aktif_id' => $farhan->id])->get('/wali/pengajuan')->assertStatus(200);
        $this->actingAs($waliUser)->withSession(['anak_aktif_id' => $farhan->id])->get('/wali/pengajuan/izin')->assertStatus(200);
        $this->actingAs($waliUser)->withSession(['anak_aktif_id' => $farhan->id])->post('/wali/pengajuan/izin', [
            'tanggal_mulai' => Carbon::tomorrow()->toDateString(),
            'alasan'        => 'Keperluan keluarga di luar kota',
        ])->assertRedirect();
        $izin = Pengajuan::where('jenis', 'izin_tidak_masuk')->latest('id')->first();
        $this->actingAs($waliUser)->post('/wali/pengajuan/' . $izin->id . '/batalkan')->assertRedirect();
        $this->assertDatabaseHas('pengajuan', ['id' => $izin->id, 'status' => 'dibatalkan']);

        // Pengajuan penjemputan mendesak
        $this->actingAs($waliUser)->withSession(['anak_aktif_id' => $farhan->id])->get('/wali/pengajuan/penjemputan')->assertStatus(200);
        $this->actingAs($waliUser)->withSession(['anak_aktif_id' => $farhan->id])->post('/wali/pengajuan/penjemputan', [
            'tanggal_jemput' => Carbon::today()->toDateString(),
            'jam_jemput'     => '10:00',
            'is_mendesak'    => '1',
            'alasan'         => 'Periksa ke dokter gigi mendadak',
        ])->assertRedirect();

        $jemputBaru = Pengajuan::where('jenis', 'penjemputan')->latest('id')->first();

        // 27. Persetujuan Pengajuan Izin & Penjemputan oleh Guru
        $this->actingAs($guruWali)->get('/guru/pengajuan')->assertStatus(200);
        $this->actingAs($guruWali)->post('/guru/pengajuan/' . $jemputBaru->id . '/proses', [
            'status' => 'disetujui',
        ])->assertRedirect();
        $this->assertDatabaseHas('pengajuan', ['id' => $jemputBaru->id, 'status' => 'disetujui']);

        // 28 & 29. Piket Gerbang (Daftar & Tandai Sudah Dijemput)
        $this->actingAs($guruWali)->get('/piket/penjemputan')->assertStatus(200)->assertSee($farhan->nama_lengkap);
        $this->actingAs($guruWali)->post('/piket/penjemputan/' . $jemputBaru->id . '/selesai')->assertRedirect();
        $this->assertDatabaseHas('pengajuan', ['id' => $jemputBaru->id, 'status' => 'selesai']);
        $this->assertTrue(
            Presensi::where('siswa_id', $farhan->id)
                ->whereDate('tanggal', Carbon::today()->toDateString())
                ->where('status', 'pulang_awal')
                ->exists()
        );

        // 36. Pusat Notifikasi & Mode Offline PWA
        $this->actingAs($waliUser)->get('/wali/notifikasi')->assertStatus(200);
        $this->actingAs($waliUser)->post('/wali/notifikasi/baca-semua')->assertRedirect();
        $this->assertEquals(0, Notifikasi::where('user_id', $waliUser->id)->where('is_dibaca', false)->count());
        $this->assertFileExists(public_path('offline.html'));
    }
}
