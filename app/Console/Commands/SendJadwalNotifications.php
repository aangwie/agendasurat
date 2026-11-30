<?php

namespace App\Console\Commands;

use App\Services\JadwalNotifier;
use Illuminate\Console\Command;

/**
 * Kirim notifikasi jadwal kegiatan yang sudah jatuh tempo.
 *
 * Dijadwalkan setiap menit pada routes/console.php dan dipanggil cron hosting:
 *
 *   * * * * * cd /path/agendasurat && php artisan schedule:run >> /dev/null 2>&1
 *
 * Command ini juga dapat dijalankan manual:
 *
 *   php artisan jadwal:kirim-notifikasi
 */
class SendJadwalNotifications extends Command
{
    protected $signature = 'jadwal:kirim-notifikasi {--dry-run : Tampilkan ringkasan tanpa mengirim}';

    protected $description = 'Kirim notifikasi WhatsApp jadwal kegiatan yang sudah waktunya (langsung & pengingat H-1)';

    public function handle(JadwalNotifier $notifier): int
    {
        $pending = $notifier->pendingCount();

        if ($this->option('dry-run')) {
            $this->info("Notifikasi jadwal menunggu: {$pending}.");

            return self::SUCCESS;
        }

        $result = $notifier->sendDue();

        $this->line($result['message']);
        $this->line(sprintf(
            'Terkirim: %d, dilewati: %d, gagal: %d, sisa menunggu: %d.',
            $result['sent'],
            $result['skipped'],
            $result['failed'],
            $result['pending'],
        ));

        return self::SUCCESS;
    }
}
