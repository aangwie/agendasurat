<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Alur persetujuan peminjaman ruangan/kendaraan serta tanggal kembali.
     *
     * - `approval_status`: pending (menunggu admin), approved, atau rejected.
     * - `requested_by` / `reviewed_by`: akun pemohon dan admin peninjau.
     * - `tanggal_kembali`: tanggal kendaraan dikembalikan (saat status tersedia).
     * - `review_note`: alasan penolakan (opsional).
     *
     * Data lama dianggap sudah disetujui agar tetap tampil seperti sebelumnya.
     * Non-destruktif: hanya menambah kolom nullable/default.
     */
    public function up(): void
    {
        Schema::table('agendas', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('approved')->after('status');
            $table->unsignedBigInteger('requested_by')->nullable()->after('approval_status');
            $table->unsignedBigInteger('reviewed_by')->nullable()->after('requested_by');
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->string('review_note', 255)->nullable()->after('reviewed_at');
            $table->date('tanggal_kembali')->nullable()->after('review_note');

            $table->index('requested_by', 'agendas_requested_by_index');
            $table->index('reviewed_by', 'agendas_reviewed_by_index');
            $table->index(['approval_status', 'created_at'], 'agendas_approval_created_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agendas', function (Blueprint $table) {
            $table->dropIndex('agendas_approval_created_index');
            $table->dropIndex('agendas_requested_by_index');
            $table->dropIndex('agendas_reviewed_by_index');
            $table->dropColumn(['approval_status', 'requested_by', 'reviewed_by', 'reviewed_at', 'review_note', 'tanggal_kembali']);
        });
    }
};
