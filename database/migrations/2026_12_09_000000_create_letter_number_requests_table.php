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
        Schema::create('letter_number_requests', function (Blueprint $table) {
            $table->id();

            // Akun bidang yang mengajukan permintaan nomor surat.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            // Kode bidang pemohon (disimpan agar riwayat tetap utuh).
            $table->string('kode_bidang', 30)->nullable();
            $table->string('bidang_name', 150);

            // Kode depan nomor surat, mis. 800.1.11.1 atau 400.3.5.
            $table->string('letter_prefix', 50);

            // Uraian kegiatan yang akan ditulis pada surat.
            $table->string('subject', 255);

            // Tanggal surat yang diinginkan pemohon.
            $table->date('letter_date');

            // pending | fulfilled | rejected
            $table->string('status', 20)->default('pending');

            // Notifikasi WhatsApp ke administrator saat permintaan dikirim.
            $table->string('notify_status', 20)->nullable();
            $table->text('notify_message')->nullable();

            // Surat keluar yang menerbitkan nomor untuk permintaan ini.
            $table->foreignId('outgoing_letter_id')->nullable()->constrained('outgoing_letters')->nullOnDelete();

            // Notifikasi WhatsApp ke bidang pemohon saat nomor surat terbit.
            $table->string('fulfilled_notify_status', 20)->nullable();
            $table->text('fulfilled_notify_message')->nullable();

            $table->timestamp('fulfilled_at')->nullable();
            $table->foreignId('fulfilled_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('letter_number_requests');
    }
};
