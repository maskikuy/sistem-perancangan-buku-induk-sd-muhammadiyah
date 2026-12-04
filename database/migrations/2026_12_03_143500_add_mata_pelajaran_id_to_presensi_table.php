<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom mata_pelajaran_id pada tabel presensi agar absensi
     * dapat dicatat per mata pelajaran oleh Guru Mapel dan terintegrasi ke Wali Kelas.
     */
    public function up(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->foreignId('mata_pelajaran_id')
                  ->nullable()
                  ->after('semester_id')
                  ->constrained('mata_pelajaran')
                  ->nullOnDelete();

            // Tambahkan indeks unik baru terlebih dahulu agar foreign key siswa_id tetap memiliki indeks
            $table->unique(['siswa_id', 'tanggal', 'mata_pelajaran_id'], 'presensi_siswa_tanggal_mapel_unique');
            $table->dropUnique('presensi_siswa_id_tanggal_unique');
        });
    }

    /**
     * Kembalikan struktur tabel presensi seperti semula.
     */
    public function down(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->unique(['siswa_id', 'tanggal'], 'presensi_siswa_id_tanggal_unique');
            $table->dropUnique('presensi_siswa_tanggal_mapel_unique');
            $table->dropConstrainedForeignId('mata_pelajaran_id');
        });
    }
};
