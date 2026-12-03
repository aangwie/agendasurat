<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom `year` (tahun agenda) pada surat masuk.
     *
     * Nomor agenda dimulai ulang dari 1 setiap tahun baru, sehingga keunikan
     * nomor agenda hanya berlaku dalam satu tahun. Kolom ini juga dipakai
     * sebagai dasar filter tahun pada datatable surat masuk.
     */
    public function up(): void
    {
        Schema::table('incoming_letters', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->nullable()->after('id');
        });

        // Isi tahun dari tanggal diterima untuk surat yang sudah tercatat.
        DB::table('incoming_letters')
            ->select(['id', 'received_date'])
            ->chunkById(200, function ($letters): void {
                foreach ($letters as $letter) {
                    DB::table('incoming_letters')
                        ->where('id', $letter->id)
                        ->update(['year' => (int) substr((string) $letter->received_date, 0, 4)]);
                }
            });

        Schema::table('incoming_letters', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->nullable(false)->change();

            // Nomor agenda tidak lagi unik global: nomor yang sama boleh dipakai
            // lagi pada tahun berikutnya.
            $table->dropUnique('incoming_letters_agenda_number_unique');
            $table->unique(['year', 'agenda_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('incoming_letters', function (Blueprint $table) {
            $table->dropUnique(['year', 'agenda_number']);
            $table->unique('agenda_number');
            $table->dropColumn('year');
        });
    }
};
