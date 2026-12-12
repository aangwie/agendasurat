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
            // Jenis surat yang diminta: outgoing (surat keluar) atau task (surat tugas).
            $table->string('letter_type', 20)->default('outgoing')->after('bidang_name');

            // Surat tugas yang menerbitkan nomor untuk permintaan ini.
            $table->foreignId('task_letter_id')->nullable()->after('outgoing_letter_id')
                ->constrained('task_letters')->nullOnDelete();

            $table->index(['letter_type', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('letter_number_requests', function (Blueprint $table) {
            $table->dropIndex(['letter_type', 'status']);
            $table->dropConstrainedForeignId('task_letter_id');
            $table->dropColumn('letter_type');
        });
    }
};
