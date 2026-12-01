<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Menambah kolom pinjaman pada agenda: jenis pinjaman (ruangan/kendaraan/
     * lainnya), jumlah peserta, tujuan (khusus kendaraan), dan keterangan
     * (khusus kendaraan "Lainnya"). Kolom `place` tetap dipakai sebagai tempat
     * final (nama ruangan, nama kendaraan, atau teks bebas).
     * Non-destruktif: hanya menambah kolom nullable.
     */
    public function up(): void
    {
        Schema::table('agendas', function (Blueprint $table) {
            $table->string('jenis_pinjaman', 20)->nullable()->after('place');
            $table->unsignedSmallInteger('jumlah_peserta')->nullable()->after('participants');
            $table->string('tujuan', 150)->nullable()->after('jenis_pinjaman');
            $table->string('keterangan', 255)->nullable()->after('tujuan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agendas', function (Blueprint $table) {
            $table->dropColumn(['jenis_pinjaman', 'jumlah_peserta', 'tujuan', 'keterangan']);
        });
    }
};
