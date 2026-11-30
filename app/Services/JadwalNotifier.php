<?php

namespace App\Services;

use App\Models\JadwalKegiatan;
use App\Models\JadwalNotifikasi;
use App\Models\Pegawai;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Perencanaan & pengiriman notifikasi WhatsApp jadwal kegiatan.
 *
 * Aturan (lihat config/jadwal.php):
 * 1. Bila tanggal kegiatan berada SETELAH tanggal input, pegawai menerima
 *    notifikasi langsung saat jadwal disimpan.
 * 2. Bila tanggal kegiatan lebih dari (hari ini + 1), pegawai juga menerima
 *    pengingat H-1 pada jam yang dikonfigurasi (bawaan 08.00).
 *
 * Contoh: input 27 Agustus 2026
 *   - kegiatan 28 Agustus 2026 -> hanya notifikasi langsung (27 Agustus).
 *   - kegiatan 31 Agustus 2026 -> notifikasi langsung (27 Agustus) dan
 *     pengingat (30 Agustus).
 *
 * Setiap rencana disimpan pada tabel jadwal_notifikasis beserta kolom
 * `jadwal_kirim`, sehingga "kapan notif dikirim" dapat dilihat dan diaudit.
 * Pengingat dikirim oleh cron/scheduler lewat command jadwal:kirim-notifikasi.
 */
class JadwalNotifier
{
    public function __construct(private readonly WhatsappNotifier $notifier) {}

    /**
     * Apakah notifikasi jadwal diaktifkan pada konfigurasi?
     */
    public function enabled(): bool
    {
        return (bool) config('jadwal.notify_enabled', true);
    }

    /**
     * Susun (atau perbarui) rencana notifikasi untuk sebuah jadwal kegiatan.
     *
     * Dipanggil saat jadwal disimpan/diubah. Baris yang sudah terkirim tidak
     * diubah agar riwayat tetap utuh; baris pending disesuaikan dengan tanggal
     * kegiatan & daftar pegawai terbaru.
     *
     * @return array{langsung: int, pengingat: int}
     */
    public function plan(JadwalKegiatan $jadwal): array
    {
        $jadwal->loadMissing('pegawais');
        $pegawais = $jadwal->pegawais;

        if (! $this->enabled() || $jadwal->tanggal_kegiatan === null) {
            return ['langsung' => 0, 'pengingat' => 0];
        }

        $today = Carbon::today();
        $tanggalKegiatan = $jadwal->tanggal_kegiatan->copy()->startOfDay();

        // Rencana yang sudah terkirim dipertahankan; hanya yang pending yang
        // disegarkan agar perubahan tanggal/pegawai langsung berlaku.
        JadwalNotifikasi::query()
            ->where('jadwal_kegiatan_id', $jadwal->id)
            ->where('status', JadwalNotifikasi::STATUS_PENDING)
            ->delete();

        $langsung = 0;
        $pengingat = 0;

        // 1. Notifikasi langsung: hanya bila kegiatan dilakukan setelah hari ini.
        $kirimLangsung = $tanggalKegiatan->greaterThan($today);
        $kirimPengingat = $this->needsReminder($tanggalKegiatan, $today);

        foreach ($pegawais as $pegawai) {
            if ($kirimLangsung) {
                $this->store($jadwal, $pegawai, JadwalNotifikasi::JENIS_LANGSUNG, now());
                $langsung++;
            }

            if ($kirimPengingat) {
                $this->store(
                    $jadwal,
                    $pegawai,
                    JadwalNotifikasi::JENIS_PENGINGAT,
                    $this->reminderDate($tanggalKegiatan),
                );
                $pengingat++;
            }
        }

        return ['langsung' => $langsung, 'pengingat' => $pengingat];
    }

    /**
     * Kirim notifikasi langsung sekarang (dipanggil setelah jadwal disimpan).
     *
     * @return array{ok: bool, sent: int, skipped: int, failed: int, message: string}
     */
    public function sendImmediately(JadwalKegiatan $jadwal): array
    {
        $pending = JadwalNotifikasi::query()
            ->with(['pegawai.user', 'jadwalKegiatan'])
            ->where('jadwal_kegiatan_id', $jadwal->id)
            ->where('jenis', JadwalNotifikasi::JENIS_LANGSUNG)
            ->where('status', JadwalNotifikasi::STATUS_PENDING)
            ->get();

        return $this->sendCollection($pending);
    }

    /**
     * Kirim semua notifikasi yang sudah waktunya (dipakai cron/scheduler).
     *
     * @return array{ok: bool, sent: int, skipped: int, failed: int, pending: int, message: string}
     */
    public function sendDue(): array
    {
        if (! $this->enabled()) {
            return $this->result(false, 0, 0, 0, 0, 'Notifikasi jadwal dinonaktifkan.');
        }

        $due = JadwalNotifikasi::query()
            ->with(['pegawai.user', 'jadwalKegiatan'])
            ->siapKirim()
            ->orderBy('jadwal_kirim')
            ->get();

        $summary = $this->sendCollection($due);

        return $this->result(
            $summary['ok'],
            $summary['sent'],
            $summary['skipped'],
            $summary['failed'],
            $this->pendingCount(),
            $summary['message'],
        );
    }

    /**
     * Apakah sebuah jadwal memerlukan pengingat H-1?
     *
     * Syarat: tanggal kegiatan lebih besar dari hari ini + jumlah hari
     * pengingat. Contoh (reminder_days = 1): kegiatan 28 Agustus & hari ini
     * 27 Agustus -> TIDAK perlu pengingat, kegiatan 31 Agustus -> perlu.
     */
    public function needsReminder(Carbon $tanggalKegiatan, ?Carbon $hariIni = null): bool
    {
        $hariIni = ($hariIni ?? Carbon::today())->copy()->startOfDay();
        $selisihHari = $hariIni->diffInDays($tanggalKegiatan->copy()->startOfDay(), false);

        return $selisihHari > max(1, (int) config('jadwal.reminder_days', 1));
    }

    /**
     * Waktu pengiriman pengingat: H-1 pada jam yang dikonfigurasi.
     */
    public function reminderDate(Carbon $tanggalKegiatan): Carbon
    {
        $days = max(1, (int) config('jadwal.reminder_days', 1));

        return $tanggalKegiatan->copy()
            ->startOfDay()
            ->subDays($days)
            ->setTime(
                (int) config('jadwal.notify_hour', 8),
                (int) config('jadwal.notify_minute', 0),
            );
    }

    /**
     * Isi pesan notifikasi jadwal kegiatan.
     */
    public function message(JadwalNotifikasi $notifikasi): string
    {
        $jadwal = $notifikasi->jadwalKegiatan;
        $pegawai = $notifikasi->pegawai;

        $heading = $notifikasi->jenis === JadwalNotifikasi::JENIS_PENGINGAT
            ? '*Pengingat Jadwal Kegiatan*'
            : '*Jadwal Kegiatan Baru*';

        $lines = [
            $heading,
            '',
            '*Acara:* '.($jadwal?->acara ?? '—'),
            '*Tanggal:* '.($jadwal?->tanggalLabel() ?? '—'),
            '*Jam:* '.($jadwal?->jamLabel() ?? '—').' WIB',
            '*Tempat:* '.($jadwal?->tempat ?? '—'),
        ];

        if ($pegawai !== null) {
            $lines[] = '*Peserta:* '.$pegawai->nama
                .(filled($pegawai->jabatan) ? ' ('.$pegawai->jabatan.')' : '');
        }

        if ($notifikasi->jenis === JadwalNotifikasi::JENIS_PENGINGAT) {
            $lines[] = '';
            $lines[] = 'Kegiatan dijadwalkan besok. Mohon hadir tepat waktu.';
        }

        $lines[] = '';
        $lines[] = 'Dikirim '.now()->locale('id')->translatedFormat('j F Y, H:i').' WIB.';
        $lines[] = (string) config('app.name', 'Agenda Surat');

        return implode("\n", $lines);
    }

    /**
     * Kirim sekumpulan notifikasi dan kembalikan ringkasannya.
     *
     * @param  Collection<int, JadwalNotifikasi>  $notifikasis
     * @return array{ok: bool, sent: int, skipped: int, failed: int, message: string}
     */
    private function sendCollection(Collection $notifikasis): array
    {
        if ($notifikasis->isEmpty()) {
            return $this->result(false, 0, 0, 0, 0, 'Tidak ada notifikasi jadwal yang perlu dikirim.');
        }

        $timeout = max(3, (int) config('jadwal.notify_timeout', 5));
        $gatewayPhone = $this->notifier->gatewayPhone();
        $health = null;

        $sent = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($notifikasis as $notifikasi) {
            $phone = filled($notifikasi->nomor_hp)
                ? $this->notifier->normalizePhone((string) $notifikasi->nomor_hp)
                : null;

            if ($phone === null) {
                $this->mark($notifikasi, JadwalNotifikasi::STATUS_DILEWATI, 'Pegawai belum memiliki nomor WhatsApp.');
                $skipped++;

                continue;
            }

            if ($gatewayPhone !== null && $phone === $gatewayPhone) {
                $this->mark($notifikasi, JadwalNotifikasi::STATUS_DILEWATI, 'Nomor pegawai sama dengan nomor gateway.');
                $skipped++;

                continue;
            }

            $health ??= $this->notifier->gatewayHealthy($timeout);

            if (! $health) {
                // Gateway sedang mati: biarkan pending agar dicoba lagi pada
                // cron berikutnya selama kegiatan belum dimulai.
                if ($this->canRetry($notifikasi)) {
                    $notifikasi->forceFill([
                        'keterangan' => 'Gateway WhatsApp tidak dapat dihubungi; akan dicoba lagi.',
                    ])->save();

                    continue;
                }

                $this->mark($notifikasi, JadwalNotifikasi::STATUS_GAGAL, 'Gateway WhatsApp tidak dapat dihubungi.');
                $failed++;

                continue;
            }

            try {
                $result = $this->notifier->sendMessage($phone, $this->message($notifikasi), $timeout);
            } catch (Throwable $exception) {
                $result = ['ok' => false, 'message' => $exception->getMessage()];
            }

            if (($result['ok'] ?? false) === true) {
                $this->mark($notifikasi, JadwalNotifikasi::STATUS_TERKIRIM, 'Notifikasi terkirim.');
                $sent++;

                continue;
            }

            $this->mark(
                $notifikasi,
                JadwalNotifikasi::STATUS_GAGAL,
                (string) ($result['message'] ?? 'Gagal dikirim.'),
            );
            $failed++;
        }

        if ($failed > 0) {
            Log::warning('Sebagian notifikasi jadwal kegiatan gagal dikirim.', [
                'failed' => $failed,
                'skipped' => $skipped,
            ]);
        }

        return $this->result(
            $sent > 0,
            $sent,
            $skipped,
            $failed,
            0,
            $this->summary($sent, $skipped, $failed),
        );
    }

    /**
     * Perbarui status satu notifikasi.
     */
    private function mark(JadwalNotifikasi $notifikasi, string $status, string $keterangan): void
    {
        $notifikasi->forceFill([
            'status' => $status,
            'terkirim_pada' => $status === JadwalNotifikasi::STATUS_TERKIRIM ? now() : null,
            'keterangan' => $keterangan,
        ])->save();
    }

    /**
     * Masih boleh dicoba lagi selama kegiatan belum dimulai.
     */
    private function canRetry(JadwalNotifikasi $notifikasi): bool
    {
        $kegiatan = $notifikasi->jadwalKegiatan;

        if ($kegiatan === null) {
            return false;
        }

        return now()->lessThan($kegiatan->waktuKegiatan());
    }

    /**
     * Ringkasan hasil pengiriman untuk pesan flash.
     */
    private function summary(int $sent, int $skipped, int $failed): string
    {
        $parts = [];

        if ($sent > 0) {
            $parts[] = "Notifikasi WhatsApp terkirim ke {$sent} pegawai.";
        }

        if ($failed > 0) {
            $parts[] = "{$failed} notifikasi gagal dikirim.";
        }

        if ($skipped > 0) {
            $parts[] = "{$skipped} pegawai dilewati (tanpa nomor atau memakai nomor gateway).";
        }

        if ($parts === []) {
            $parts[] = 'Tidak ada notifikasi WhatsApp yang dikirim.';
        }

        return implode(' ', $parts);
    }

    /**
     * @return array{ok: bool, sent: int, skipped: int, failed: int, pending: int, message: string}
     */
    private function result(bool $ok, int $sent, int $skipped, int $failed, int $pending, string $message): array
    {
        return [
            'ok' => $ok,
            'sent' => $sent,
            'skipped' => $skipped,
            'failed' => $failed,
            'pending' => $pending,
            'message' => $message,
        ];
    }

    /**
     * Jumlah notifikasi yang masih menunggu jadwal kirim.
     */
    public function pendingCount(): int
    {
        return JadwalNotifikasi::query()
            ->where('status', JadwalNotifikasi::STATUS_PENDING)
            ->count();
    }

    /**
     * Simpan satu rencana notifikasi (idempoten lewat kunci unik).
     */
    private function store(JadwalKegiatan $jadwal, Pegawai $pegawai, string $jenis, Carbon $jadwalKirim): void
    {
        JadwalNotifikasi::query()->updateOrCreate(
            [
                'jadwal_kegiatan_id' => $jadwal->id,
                'pegawai_id' => $pegawai->id,
                'jenis' => $jenis,
            ],
            [
                'jadwal_kirim' => $jadwalKirim,
                'status' => JadwalNotifikasi::STATUS_PENDING,
                'terkirim_pada' => null,
                'nomor_hp' => filled($pegawai->nomor_hp)
                    ? $this->notifier->normalizePhone((string) $pegawai->nomor_hp)
                    : null,
                'keterangan' => null,
            ],
        );
}

    }

