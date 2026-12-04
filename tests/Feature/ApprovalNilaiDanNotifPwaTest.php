<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\Nilai;
use App\Models\Notifikasi;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalNilaiDanNotifPwaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_nilai_guru_mapel_harus_diapprove_wali_kelas_sebelum_tampil_ke_wali_murid(): void
    {
        $guruMapel = User::where('username', 'guru3')->first();
        $waliKelas = User::where('username', 'guru1')->first();
        $waliMurid = User::where('username', 'wali1')->first();
        $mapelBar = MataPelajaran::where('kode_mapel', 'BAR-01')->first();
        $siswaFarhan = Siswa::where('nama_panggilan', 'Farhan')->first();
        $kelas1Id = $siswaFarhan->kelasAktif->kelas_id;

        // 1. Guru Mapel input nilai UH Bahasa Arab (nilai 95)
        $this->actingAs($guruMapel)->post('/guru/nilai', [
            'kelas_id'          => $kelas1Id,
            'mata_pelajaran_id' => $mapelBar->id,
            'jenis_nilai'       => 'uh',
            'nilai'             => [
                $siswaFarhan->id => 95,
            ],
            'capaian'           => [
                $siswaFarhan->id => 'Nilai UH Bahasa Arab sangat memuaskan.',
            ],
        ])->assertRedirect();

        // Pastikan status awal adalah 'menunggu'
        $this->assertDatabaseHas('nilai', [
            'siswa_id'           => $siswaFarhan->id,
            'mata_pelajaran_id'  => $mapelBar->id,
            'jenis_nilai'        => 'uh',
            'nilai_angka'        => 95,
            'status_persetujuan' => 'menunggu',
        ]);

        // 2. Wali Murid cek rapor sebelum di-approve -> nilai 95.0 & capaian UH BELUM boleh tampil
        $waliBefore = $this->actingAs($waliMurid)
            ->withSession(['anak_aktif_id' => $siswaFarhan->id])
            ->get('/wali/nilai');
        $waliBefore->assertStatus(200);
        $waliBefore->assertDontSee('Nilai UH Bahasa Arab sangat memuaskan.');

        // 3. Wali Kelas membuka Rekap Hasil Belajar dan melakukan Approve untuk Farhan
        $this->actingAs($waliKelas)->get('/guru/nilai/rekap-wali')->assertStatus(200);

        $this->actingAs($waliKelas)->post('/guru/nilai/approve-wali', [
            'kelas_id' => $kelas1Id,
            'siswa_id' => $siswaFarhan->id,
            'aksi'     => 'setujui_siswa',
        ])->assertRedirect();

        // Pastikan status berubah menjadi 'disetujui'
        $this->assertDatabaseHas('nilai', [
            'siswa_id'               => $siswaFarhan->id,
            'mata_pelajaran_id'      => $mapelBar->id,
            'jenis_nilai'            => 'uh',
            'status_persetujuan'     => 'disetujui',
            'disetujui_oleh_user_id' => $waliKelas->id,
        ]);

        // 4. Wali Murid cek rapor setelah di-approve -> nilai & capaian SEKARANG TAMPIL
        $waliAfter = $this->actingAs($waliMurid)
            ->withSession(['anak_aktif_id' => $siswaFarhan->id])
            ->get('/wali/nilai');
        $waliAfter->assertStatus(200);
        $waliAfter->assertSee('Nilai UH Bahasa Arab sangat memuaskan.');
    }

    public function test_pengumuman_admin_otomatis_mengirim_notifikasi_ke_app_pwa_wali_murid(): void
    {
        $admin = User::where('username', 'admin')->first();
        $waliMurid = User::where('username', 'wali1')->first();

        // 1. Admin menerbitkan pengumuman untuk seluruh wali murid
        $this->actingAs($admin)->post('/admin/pengumuman', [
            'judul'          => 'Libur Awal Ramadhan 1448 H',
            'isi'            => 'Kegiatan belajar mengajar diliburkan selama 3 hari awal Ramadhan.',
            'sasaran'        => 'wali_semua',
            'tanggal_terbit' => '2026-12-03',
        ])->assertRedirect();

        // 2. Pastikan notifikasi otomatis dibuat untuk akun PWA wali murid
        $this->assertTrue(
            Notifikasi::where('user_id', $waliMurid->id)
                ->where('tipe', 'pengumuman')
                ->where('judul', 'Pengumuman: Libur Awal Ramadhan 1448 H')
                ->exists()
        );

        // 3. Cek endpoint polling JSON PWA mengembalikan notifikasi terbaru
        $cekJson = $this->actingAs($waliMurid)->getJson('/wali/notifikasi/cek-terbaru');
        $cekJson->assertStatus(200)
                ->assertJsonPath('latest.judul', 'Pengumuman: Libur Awal Ramadhan 1448 H');

        // 4. Cek halaman pusat notifikasi PWA menampilkan pengumuman tersebut
        $notifPage = $this->actingAs($waliMurid)->get('/wali/notifikasi');
        $notifPage->assertStatus(200);
        $notifPage->assertSee('Pengumuman: Libur Awal Ramadhan 1448 H');
    }
}
