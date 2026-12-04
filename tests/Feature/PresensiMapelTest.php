<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\Notifikasi;
use App\Models\Presensi;
use App\Models\Siswa;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PresensiMapelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_role_wali_kelas_dan_guru_mapel_tersedia_dan_dapat_mengakses_panel_guru(): void
    {
        $waliKelas = User::where('username', 'guru1')->first();
        $guruMapel = User::where('username', 'guru3')->first();

        $this->assertTrue($waliKelas->hasRole('wali_kelas'));
        $this->assertTrue($guruMapel->hasRole('guru_mapel'));

        $this->actingAs($waliKelas)->get('/guru/dashboard')->assertStatus(200);
        $this->actingAs($guruMapel)->get('/guru/dashboard')->assertStatus(200);
        $this->actingAs($waliKelas)->get('/guru/presensi/rekap-wali')->assertStatus(200);
    }

    public function test_guru_mapel_input_absensi_mapel_otomatis_terintegrasi_ke_wali_kelas(): void
    {
        $guruMapel = User::where('username', 'guru3')->first();
        $waliKelas = User::where('username', 'guru1')->first();
        $mapelBar = MataPelajaran::where('kode_mapel', 'BAR-01')->first();
        $siswaFarhan = Siswa::where('nama_panggilan', 'Farhan')->first();
        $siswaRayyan = Siswa::where('nama_panggilan', 'Rayyan')->first();
        $kelas1Id = $siswaFarhan->kelasAktif->kelas_id;
        $tanggal = Carbon::today()->toDateString();

        // Guru Mapel (guru3) menginput absensi Bahasa Arab untuk kelas 1
        $response = $this->actingAs($guruMapel)->post('/guru/presensi', [
            'kelas_id'          => $kelas1Id,
            'mata_pelajaran_id' => $mapelBar->id,
            'tanggal'           => $tanggal,
            'presensi'          => [
                $siswaFarhan->id => 'hadir',
                $siswaRayyan->id => 'alpa',
            ],
            'keterangan'        => [
                $siswaFarhan->id => 'Hadir tepat waktu',
                $siswaRayyan->id => 'Tanpa keterangan',
            ],
        ]);

        $response->assertRedirect();

        // Pastikan tercatat di tabel presensi dengan mata_pelajaran_id
        $this->assertTrue(
            Presensi::where('siswa_id', $siswaFarhan->id)
                ->where('mata_pelajaran_id', $mapelBar->id)
                ->whereDate('tanggal', $tanggal)
                ->where('status', 'hadir')
                ->exists()
        );

        $this->assertTrue(
            Presensi::where('siswa_id', $siswaRayyan->id)
                ->where('mata_pelajaran_id', $mapelBar->id)
                ->whereDate('tanggal', $tanggal)
                ->where('status', 'alpa')
                ->exists()
        );

        // Pastikan Wali Kelas (guru1) otomatis mendapat notifikasi ketidakhadiran dari Guru Mapel
        $this->assertTrue(
            Notifikasi::where('user_id', $waliKelas->id)
                ->where('tipe', 'presensi_mapel')
                ->exists()
        );

        // Pastikan muncul di halaman Rekap Absensi Terintegrasi Wali Kelas
        $rekapResponse = $this->actingAs($waliKelas)->get('/guru/presensi/rekap-wali?kelas_id=' . $kelas1Id . '&tanggal=' . $tanggal);
        $rekapResponse->assertStatus(200);
        $rekapResponse->assertSee('Bahasa Arab');
        $rekapResponse->assertSee($siswaRayyan->nama_lengkap);
    }

    public function test_guru_mapel_input_nilai_dan_wali_murid_lihat_absensi_per_mapel(): void
    {
        $guruMapel = User::where('username', 'guru3')->first();
        $waliUser = User::where('username', 'wali1')->first();
        $mapelBar = MataPelajaran::where('kode_mapel', 'BAR-01')->first();
        $siswaFarhan = Siswa::where('nama_panggilan', 'Farhan')->first();
        $kelas1Id = $siswaFarhan->kelasAktif->kelas_id;

        // Guru Mapel input nilai Bahasa Arab untuk siswa
        $this->actingAs($guruMapel)->post('/guru/nilai', [
            'kelas_id'          => $kelas1Id,
            'mata_pelajaran_id' => $mapelBar->id,
            'jenis_nilai'       => 'tugas',
            'nilai'             => [
                $siswaFarhan->id => 92,
            ],
            'capaian'           => [
                $siswaFarhan->id => 'Sangat baik dalam kosakata Bahasa Arab.',
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('nilai', [
            'siswa_id'          => $siswaFarhan->id,
            'mata_pelajaran_id' => $mapelBar->id,
            'jenis_nilai'       => 'tugas',
            'nilai_angka'       => 92,
        ]);

        // Wali Murid melihat absensi anak berdasarkan mata pelajaran di PWA
        $waliResponse = $this->actingAs($waliUser)
            ->withSession(['anak_aktif_id' => $siswaFarhan->id])
            ->get('/wali/presensi');

        $waliResponse->assertStatus(200);
        $waliResponse->assertSee('Pendidikan Agama Islam');
        $waliResponse->assertSee('Kemuhammadiyahan');
    }
}
