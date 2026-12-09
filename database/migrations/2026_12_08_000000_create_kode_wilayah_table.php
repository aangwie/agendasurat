<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kode Wilayah Kearsipan Pemerintah Kabupaten Pacitan mengikuti Lampiran
     * Peraturan Bupati Pacitan Nomor 87 Tahun 2016.
     */
    public function up(): void
    {
        Schema::create('kode_wilayah', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32);
            $table->text('name');
            $table->foreignId('parent_id')->nullable()->constrained('kode_wilayah')->nullOnDelete();
            $table->unsignedTinyInteger('level')->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique('code');
            $table->index('sort_order');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kode_wilayah');
    }
};
