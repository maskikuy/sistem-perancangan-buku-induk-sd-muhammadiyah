<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom persetujuan Wali Kelas pada tabel nilai agar nilai dari
     * Guru Mata Pelajaran diverifikasi/disetujui Wali Kelas sebelum tampil ke Wali Murid.
     */
    public function up(): void
    {
        Schema::table('nilai', function (Blueprint $table) {
            $table->enum('status_persetujuan', ['menunggu', 'disetujui', 'ditolak'])
                  ->default('menunggu')
                  ->after('capaian_kompetensi');
            $table->foreignId('disetujui_oleh_user_id')
                  ->nullable()
                  ->after('status_persetujuan')
                  ->constrained('users')
                  ->nullOnDelete();
            $table->timestamp('disetujui_pada')->nullable()->after('disetujui_oleh_user_id');
            $table->text('catatan_revisi')->nullable()->after('disetujui_pada');
        });
    }

    /**
     * Kembalikan perubahan kolom persetujuan.
     */
    public function down(): void
    {
        Schema::table('nilai', function (Blueprint $table) {
            $table->dropConstrainedForeignId('disetujui_oleh_user_id');
            $table->dropColumn(['status_persetujuan', 'disetujui_pada', 'catatan_revisi']);
        });
    }
};
