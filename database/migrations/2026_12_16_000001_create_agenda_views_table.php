<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Waktu terakhir pengguna membuka menu Agenda.
     *
     * Dipakai balon notifikasi pada menu Agenda (web) dan tab Agenda (Android):
     * angka hanya menghitung permintaan/tanggapan yang belum dilihat, lalu
     * balon hilang setelah menu dibuka.
     */
    public function up(): void
    {
        Schema::create('agenda_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agenda_views');
    }
};
