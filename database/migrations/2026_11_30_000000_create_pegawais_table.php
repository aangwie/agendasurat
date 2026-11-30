<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tabel data pegawai. Bidang diambil dari data pengguna (users), bukan
     * input bebas, sehingga satu pegawai terhubung ke satu akun bidang.
     * Non-destruktif: hanya membuat tabel baru.
     */
    public function up(): void
    {
        Schema::create('pegawais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nama', 150);
            $table->string('nip', 30);
            $table->string('jabatan', 150)->nullable();
            $table->string('nomor_hp', 30)->nullable();
            $table->timestamps();

            $table->unique('nip');
            $table->index('nama');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pegawais');
    }
};
