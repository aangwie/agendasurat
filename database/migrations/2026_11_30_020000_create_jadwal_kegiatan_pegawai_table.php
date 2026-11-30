<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Pivot pegawai yang dipilih pada sebuah jadwal kegiatan.
     * Non-destruktif: hanya membuat tabel baru.
     */
    public function up(): void
    {
        Schema::create('jadwal_kegiatan_pegawai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jadwal_kegiatan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pegawai_id')->constrained('pegawais')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['jadwal_kegiatan_id', 'pegawai_id'], 'jadwal_pegawai_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('jadwal_kegiatan_pegawai');
    }
};
