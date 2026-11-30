<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Notifikasi Jadwal Kegiatan
    |--------------------------------------------------------------------------
    |
    | Aturan pengiriman (lihat App\Services\JadwalNotifier):
    | 1. Bila tanggal kegiatan SETELAH tanggal input, pegawai langsung menerima
    |    notifikasi WhatsApp saat jadwal disimpan.
    | 2. Bila tanggal kegiatan LEBIH DARI hari ini + 1, pegawai juga menerima
    |    pengingat satu hari sebelum kegiatan (dikirim oleh cron/scheduler).
    |
    | Contoh: input 27 Agustus 2026
    |   - kegiatan 28 Agustus 2026 -> notifikasi langsung (27 Agustus)
    |     (28 Agustus = hari ini + 1, jadi belum perlu pengingat H-1)
    |   - kegiatan 31 Agustus 2026 -> notifikasi langsung (27 Agustus)
    |     + pengingat H-1 (30 Agustus)
    |
    */

    'notify_enabled' => (bool) env('JADWAL_NOTIFY_ENABLED', true),

    /* Jam pengiriman pengingat H-1 (zona waktu app.timezone, Asia/Jakarta). */
    'notify_hour' => (int) env('JADWAL_NOTIFY_HOUR', 8),

    'notify_minute' => (int) env('JADWAL_NOTIFY_MINUTE', 0),

    /* Jumlah hari sebelum kegiatan untuk pengingat. */
    'reminder_days' => (int) env('JADWAL_REMINDER_DAYS', 1),

    /* Timeout (detik) pengiriman notifikasi agar cron tidak tertahan. */
    'notify_timeout' => (int) env('WHATSAPP_GATEWAY_NOTIFY_TIMEOUT', 5),

];
