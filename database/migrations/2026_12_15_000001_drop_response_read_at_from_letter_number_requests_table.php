<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Status "sudah dibaca" kini disimpan per menu (letter_number_request_views),
 * sehingga penanda per permintaan tidak diperlukan lagi.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('letter_number_requests', function (Blueprint $table) {
            $table->dropIndex('letter_number_requests_unread_response_index');
            $table->dropColumn('response_read_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('letter_number_requests', function (Blueprint $table) {
            $table->timestamp('response_read_at')->nullable()->after('fulfilled_by');
            $table->index(['user_id', 'letter_type', 'response_read_at'], 'letter_number_requests_unread_response_index');
        });
    }
};
