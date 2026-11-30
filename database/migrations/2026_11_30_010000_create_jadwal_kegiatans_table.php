<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tabel jadwal kegiatan. Pegawai yang mengikuti kegiatan disimpan pada
     * tabel pivot jadwal_kegiatan_pegawai.
     * Non-destruktif: hanya membuat tabel baru.
     */
    public function up(): void
    {
        Schema::create('jadwal_kegiatans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('acara', 255);
            $table->date('tanggal_kegiatan');
            $table->time('jam')->nullable();
            $table->string('tempat', 150);
            $table->timestamps();

            $table->index('tanggal_kegiatan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('jadwal_kegiatans');
    }
};
