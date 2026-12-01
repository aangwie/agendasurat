<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Menambah status peminjaman kendaraan: "dipinjam" atau "tersedia".
     * Selama kendaraan berstatus "dipinjam", kendaraan tersebut tidak bisa
     * dipinjam pada tanggal mana pun sampai statusnya diubah menjadi
     * "tersedia" (selesai). Non-destruktif: hanya menambah kolom nullable.
     */
    public function up(): void
    {
        Schema::table('agendas', function (Blueprint $table) {
            $table->string('status', 20)->nullable()->after('jenis_pinjaman');

            $table->index(['jenis_pinjaman', 'place', 'status'], 'agendas_vehicle_status_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agendas', function (Blueprint $table) {
            $table->dropIndex('agendas_vehicle_status_index');
            $table->dropColumn('status');
        });
    }
};
