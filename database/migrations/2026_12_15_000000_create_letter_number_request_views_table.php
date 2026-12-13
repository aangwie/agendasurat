<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Waktu terakhir setiap pengguna membuka menu surat keluar/surat tugas.
        // Dipakai balon notifikasi sidebar: angka hanya menghitung permintaan
        // dan tanggapan yang belum pernah dilihat, lalu balonnya hilang.
        Schema::create('letter_number_request_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('letter_type', 20);
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'letter_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('letter_number_request_views');
    }
};
