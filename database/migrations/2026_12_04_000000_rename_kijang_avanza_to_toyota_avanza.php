<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Menyesuaikan nama kendaraan "Kijang Avanza" menjadi "Toyota Avanza"
     * pada data agenda yang sudah tersimpan.
     */
    public function up(): void
    {
        DB::table('agendas')
            ->where('jenis_pinjaman', 'kendaraan')
            ->where('place', 'Kijang Avanza')
            ->update(['place' => 'Toyota Avanza']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('agendas')
            ->where('jenis_pinjaman', 'kendaraan')
            ->where('place', 'Toyota Avanza')
            ->update(['place' => 'Kijang Avanza']);
    }
};
