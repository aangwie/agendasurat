<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Rencana & riwayat pengiriman notifikasi WhatsApp jadwal kegiatan.
     * Kolom `jadwal_kirim` menentukan kapan cron/scheduler mengirim pesan,
     * sehingga "kapan notif dikirim" tersimpan eksplisit dan dapat diaudit.
     * Non-destruktif: hanya membuat tabel baru.
     */
    public function up(): void
    {
        Schema::create('jadwal_notifikasis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jadwal_kegiatan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pegawai_id')->constrained('pegawais')->cascadeOnDelete();

            // langsung = saat jadwal disimpan, pengingat = H-1 sebelum kegiatan.
            $table->string('jenis', 20);

            $table->dateTime('jadwal_kirim');
            $table->string('status', 20)->default('pending');
            $table->dateTime('terkirim_pada')->nullable();
            $table->string('nomor_hp', 30)->nullable();
            $table->text('keterangan')->nullable();
            $table->timestamps();

            $table->unique(['jadwal_kegiatan_id', 'pegawai_id', 'jenis'], 'jadwal_notifikasi_unique');
            $table->index(['status', 'jadwal_kirim']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('jadwal_notifikasis');
    }
};
