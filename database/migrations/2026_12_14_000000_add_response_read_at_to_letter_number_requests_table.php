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
        Schema::table('letter_number_requests', function (Blueprint $table) {
            // Waktu pemohon membuka tanggapan nomor surat (badge sidebar hilang).
            $table->timestamp('response_read_at')->nullable()->after('fulfilled_by');

            // Nama indeks dipendekkan agar tetap muat pada batas 64 karakter MySQL.
            $table->index(['user_id', 'letter_type', 'response_read_at'], 'letter_number_requests_unread_response_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('letter_number_requests', function (Blueprint $table) {
            $table->dropIndex('letter_number_requests_unread_response_index');
            $table->dropColumn('response_read_at');
        });
    }
};
