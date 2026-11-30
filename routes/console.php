<?php

use App\Console\Commands\SendJadwalNotifications;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Cron Job Hosting
|--------------------------------------------------------------------------
|
| Kirim notifikasi WhatsApp jadwal kegiatan (notifikasi langsung & pengingat
| H-1). Dijalankan setiap menit agar pesan terkirim tepat waktu sesuai kolom
| jadwal_notifikasis.jadwal_kirim.
|
| Di hosting cukup tambahkan satu baris cron:
|
|   * * * * * cd /path/ke/agendasurat && php artisan schedule:run >> /dev/null 2>&1
|
| Tanpa overlapping() & runInBackground() agar aman pada shared hosting.
|
*/
Schedule::command(SendJadwalNotifications::class)
    ->everyMinute()
    ->withoutOverlapping()
    ->description('Kirim notifikasi WhatsApp jadwal kegiatan');

