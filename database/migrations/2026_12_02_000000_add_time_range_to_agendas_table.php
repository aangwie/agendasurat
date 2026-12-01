<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Menambah rentang jam pemakaian untuk peminjaman ruangan. Kendaraan tidak
     * memakai kolom ini karena satu kendaraan hanya boleh dipakai sekali per
     * tanggal (sepanjang hari).
     * Non-destruktif: hanya menambah kolom nullable.
     */
    public function up(): void
    {
        Schema::table('agendas', function (Blueprint $table) {
            $table->time('jam_mulai')->nullable()->after('date');
            $table->time('jam_selesai')->nullable()->after('jam_mulai');

            $table->index(['date', 'jenis_pinjaman', 'place'], 'agendas_pinjam_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agendas', function (Blueprint $table) {
            $table->dropIndex('agendas_pinjam_index');
            $table->dropColumn(['jam_mulai', 'jam_selesai']);
        });
    }
};
