<?php

namespace App\Services;

use App\Models\Agenda;
use App\Models\IncomingLetter;
use App\Models\LetterNumberRequest;
use App\Models\OutgoingLetter;
use App\Models\SkKadisLetter;
use App\Models\TaskLetter;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Notifikasi WhatsApp untuk administrator dan bidang.
 *
 * Surat keluar/surat tugas baru diberitahukan ke nomor WhatsApp bidang pemilik
 * (atau bidang pemohon nomor), bukan ke administrator. Permintaan nomor baru,
 * SK Kadis, dan agenda tetap diberitahukan ke administrator. Nomor yang sama
 * dengan nomor WhatsApp gateway (perangkat pengirim) selalu dilewati.
 */
class WhatsappNotifier
{
    public function __construct(private readonly WhatsappGatewayService $gateway) {}

    /**
     * Apakah notifikasi surat diaktifkan pada konfigurasi?
     */
    public function enabled(): bool
    {
        return (bool) config('whatsapp-gateway.notify_letters', true);
    }

    /**
     * Nomor WhatsApp gateway yang tersimpan (tanpa memanggil jaringan).
     */
    public function gatewayPhone(): ?string
    {
        $phone = $this->gateway->savedSession()['phone_number'];

        return filled($phone) ? $this->gateway->normalizePhone((string) $phone) : null;
    }

    /**
     * Normalisasi nomor HP ke format gateway (62...).
     */
    public function normalizePhone(string $phone): string
    {
        return $this->gateway->normalizePhone($phone);
    }

    /**
     * Cek kesehatan gateway (tanpa melempar exception).
     *
     * Dipakai notifikasi terjadwal agar kegagalan jaringan tidak menghentikan
     * proses cron.
     */
    public function gatewayHealthy(?int $timeout = null): bool
    {
        try {
            return (bool) ($this->gateway->health($timeout)['ok'] ?? false);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Kirim satu pesan WhatsApp ke nomor tertentu.
     *
     * @return array{ok: bool, message: string, message_id: ?string, recipient: string}
     */
    public function sendMessage(string $phone, string $message, ?int $timeout = null): array
    {
        return $this->gateway->send($phone, $message, $timeout);
    }

    /**
     * Daftar administrator beserta status penerima notifikasi.
     *
     * @return array{sender_phone: ?string, admins: Collection<int, array{user: User, phone: ?string, is_gateway: bool, can_receive: bool}>}
     */
    public function recipients(?string $senderPhone = null): array
    {
        $sender = $senderPhone ?? $this->gatewayPhone();

        $admins = User::query()
            ->where('is_admin', true)
            ->orderBy('name')
            ->get()
            ->map(function (User $admin) use ($sender): array {
                $phone = filled($admin->phone)
                    ? $this->gateway->normalizePhone((string) $admin->phone)
                    : null;

                $isGateway = $phone !== null && $sender !== null && $phone === $sender;

                return [
                    'user' => $admin,
                    'phone' => $phone,
                    'is_gateway' => $isGateway,
                    'can_receive' => $phone !== null && ! $isGateway,
                ];
            });

        return ['sender_phone' => $sender, 'admins' => $admins];
    }

    /**
     * Kirim notifikasi surat keluar baru ke bidang pemilik surat.
     *
     * @return array{ok: bool, sent: int, skipped: int, failed: int, message: string}
     */
    public function notifyOutgoingLetter(OutgoingLetter $letter): array
    {
        return $this->notifyBidang(
            $letter->kode_bidang,
            $letter->bidang,
            $this->outgoingLetterMessage($letter),
        );
    }

    /**
     * Kirim notifikasi surat tugas baru ke bidang pemilik surat.
     *
     * @return array{ok: bool, sent: int, skipped: int, failed: int, message: string}
     */
    public function notifyTaskLetter(TaskLetter $letter): array
    {
        return $this->notifyBidang(
            $letter->kode_bidang,
            $letter->bidang,
            $this->taskLetterMessage($letter),
        );
    }

    /**
     * Kirim notifikasi SK Kadis baru ke seluruh administrator.
     *
     * @return array{ok: bool, sent: int, skipped: int, failed: int, message: string}
     */
    public function notifySkKadisLetter(SkKadisLetter $letter): array
    {
        return $this->notifyAdmins($this->skKadisLetterMessage($letter));
    }

    /**
     * Beri tahu administrator bahwa ada permintaan nomor surat baru.
     *
     * @return array{ok: bool, sent: int, skipped: int, failed: int, message: string}
     */
    public function notifyLetterNumberRequest(LetterNumberRequest $request): array
    {
        return $this->notifyAdmins($this->letterNumberRequestMessage($request));
    }

    /**
     * Beri tahu bidang pemohon bahwa nomor suratnya sudah terbit.
     *
     * @return array{ok: bool, message: string}
     */
    public function notifyLetterNumberFulfilled(LetterNumberRequest $request, OutgoingLetter|TaskLetter $letter): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'message' => 'Notifikasi WhatsApp dinonaktifkan.'];
        }

        $requester = $request->user;
        $phone = filled($requester?->phone)
            ? $this->gateway->normalizePhone((string) $requester->phone)
            : null;

        // Bila akun pemohon belum punya nomor, pakai nomor akun lain pada
        // bidang yang sama agar notifikasi tetap sampai ke bidang pemohon.
        if ($phone === null) {
            $bidang = $this->resolveBidangUser($request->kode_bidang, $request->bidang_name);

            if ($bidang !== null) {
                $phone = filled($bidang->phone)
                    ? $this->gateway->normalizePhone((string) $bidang->phone)
                    : null;
            }
        }

        if ($phone === null) {
            return ['ok' => false, 'message' => 'Pemohon belum memiliki nomor WhatsApp.'];
        }

        if ($phone === $this->gatewayPhone()) {
            return ['ok' => false, 'message' => 'Nomor pemohon sama dengan nomor gateway.'];
        }

        $timeout = max(3, (int) config('whatsapp-gateway.notify_timeout', 5));

        $health = $this->gateway->health($timeout);

        if (! $health['ok']) {
            return ['ok' => false, 'message' => 'Gateway WhatsApp tidak dapat dihubungi.'];
        }

        try {
            $result = $this->gateway->send($phone, $this->letterNumberFulfilledMessage($request, $letter), $timeout);
        } catch (Throwable $exception) {
            return ['ok' => false, 'message' => $exception->getMessage()];
        }

        return $result['ok']
            ? ['ok' => true, 'message' => 'Notifikasi nomor surat terkirim ke bidang pemohon.']
            : ['ok' => false, 'message' => (string) ($result['message'] ?? 'Gagal dikirim.')];
    }

    /**
     * Beri tahu administrator bahwa ada permintaan peminjaman baru.
     *
     * @return array{ok: bool, sent: int, skipped: int, failed: int, message: string}
     */
    public function notifyAgendaRequest(Agenda $agenda): array
    {
        return $this->notifyAdmins($this->agendaRequestMessage($agenda));
    }

    /**
     * Beri tahu pemohon bahwa permintaan peminjamannya disetujui/ditolak.
     *
     * @return array{ok: bool, message: string}
     */
    public function notifyAgendaReviewed(Agenda $agenda, bool $approved): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'message' => 'Notifikasi WhatsApp dinonaktifkan.'];
        }

        $phone = filled($agenda->requester?->phone)
            ? $this->gateway->normalizePhone((string) $agenda->requester->phone)
            : null;

        if ($phone === null) {
            return ['ok' => false, 'message' => 'Pemohon belum memiliki nomor WhatsApp.'];
        }

        if ($phone === $this->gatewayPhone()) {
            return ['ok' => false, 'message' => 'Nomor pemohon sama dengan nomor gateway.'];
        }

        $timeout = max(3, (int) config('whatsapp-gateway.notify_timeout', 5));

        $health = $this->gateway->health($timeout);

        if (! $health['ok']) {
            return ['ok' => false, 'message' => 'Gateway WhatsApp tidak dapat dihubungi.'];
        }

        try {
            $result = $this->gateway->send($phone, $this->agendaReviewedMessage($agenda, $approved), $timeout);
        } catch (Throwable $exception) {
            return ['ok' => false, 'message' => $exception->getMessage()];
        }

        return $result['ok']
            ? ['ok' => true, 'message' => 'Notifikasi tanggapan peminjaman terkirim ke pemohon.']
            : ['ok' => false, 'message' => (string) ($result['message'] ?? 'Gagal dikirim.')];
    }

    /**
     * Isi pesan permintaan peminjaman ruangan/kendaraan untuk administrator.
     */
    public function agendaRequestMessage(Agenda $agenda): string
    {
        $jenis = match ($agenda->jenis_pinjaman) {
            'ruangan' => 'Ruangan',
            'kendaraan' => 'Kendaraan',
            default => 'Lainnya',
        };

        $lines = [
            '*Permintaan Peminjaman '.$jenis.' Baru*',
            '',
            '*Tempat / Kendaraan:* '.$agenda->tempatLabel(),
            '*Tanggal:* '.($agenda->date?->locale('id')->translatedFormat('j F Y') ?? '—'),
            '*Waktu:* '.($agenda->jenis_pinjaman === 'ruangan' ? $agenda->jamRangeLabel() : 'sepanjang hari'),
        ];

        if (filled($agenda->tujuan)) {
            $lines[] = '*Tujuan:* '.$agenda->tujuan;
        }

        $lines[] = '*Kegiatan:* '.$agenda->participants;
        $lines[] = '*Penanggung Jawab:* '.$agenda->person_in_charge;
        $lines[] = '*Pemohon:* '.($agenda->requester?->name ?? '—');

        if (filled($agenda->requester?->kode_bidang)) {
            $lines[] = '*Kode Bidang:* '.$agenda->requester->kode_bidang;
        }

        $lines[] = '*Diajukan:* '.($agenda->created_at?->locale('id')->translatedFormat('j F Y, H:i') ?? '—').' WIB';
        $lines[] = '';
        $lines[] = 'Setujui atau tolak melalui menu Agenda.';
        $lines[] = (string) config('app.name', 'Agenda Surat');

        return implode("\n", $lines);
    }

    /**
     * Isi pesan tanggapan peminjaman untuk pemohon.
     */
    public function agendaReviewedMessage(Agenda $agenda, bool $approved): string
    {
        $lines = [
            $approved ? '*Permintaan Peminjaman Disetujui*' : '*Permintaan Peminjaman Ditolak*',
            '',
            '*Tempat / Kendaraan:* '.$agenda->tempatLabel(),
            '*Tanggal:* '.($agenda->date?->locale('id')->translatedFormat('j F Y') ?? '—'),
            '*Waktu:* '.($agenda->jenis_pinjaman === 'ruangan' ? $agenda->jamRangeLabel() : 'sepanjang hari'),
            '*Kegiatan:* '.$agenda->participants,
        ];

        if ($approved) {
            $lines[] = '';
            $lines[] = 'Peminjaman Anda sudah disetujui. Silakan digunakan sesuai jadwal.';
        } else {
            if (filled($agenda->review_note)) {
                $lines[] = '*Alasan:* '.$agenda->review_note;
            }

            $lines[] = '';
            $lines[] = 'Permintaan peminjaman ini ditolak administrator.';
        }

        $lines[] = 'Ditanggapi '.now()->locale('id')->translatedFormat('j F Y, H:i').' WIB.';
        $lines[] = (string) config('app.name', 'Agenda Surat');

        return implode("\n", $lines);
    }

    /**
     * Isi pesan permintaan nomor surat untuk administrator.
     */
    public function letterNumberRequestMessage(LetterNumberRequest $request): string
    {
        $isTask = $request->letter_type === LetterNumberRequest::TYPE_TASK;
        $menu = $isTask
            ? 'menu Surat Tugas → Tambah Surat Tugas.'
            : 'menu Surat Keluar → Tambah Surat Keluar.';

        $lines = [
            $isTask ? '*Permintaan Nomor Surat Tugas Baru*' : '*Permintaan Nomor Surat Baru*',
            '',
            '*Nomor Kode:* '.$request->letter_prefix,
            '*Uraian Kegiatan:* '.$request->subject,
            '*Tanggal Surat:* '.$request->letterDateLabel(),
            '*Kode Bidang:* '.($request->kode_bidang ?: '—'),
            '*Bidang:* '.($request->bidang_name ?: '—'),
            '*Diminta oleh:* '.($request->user?->name ?? '—'),
            '*Waktu:* '.$request->requestedAtLabel(),
            '*Lampiran:* '.($request->hasStoredAttachment()
                ? $request->attachmentLabel().' (buka di aplikasi/web)'
                : 'Tidak ada'),
            '',
            'Terbitkan nomor surat melalui '.$menu,
            (string) config('app.name', 'Agenda Surat'),
        ];

        return implode("\n", $lines);
    }

    /**
     * Isi pesan pemberitahuan nomor surat terbit untuk bidang pemohon.
     */
    public function letterNumberFulfilledMessage(LetterNumberRequest $request, OutgoingLetter|TaskLetter $letter): string
    {
        $isTask = $request->letter_type === LetterNumberRequest::TYPE_TASK
            || $letter instanceof TaskLetter;

        $lines = [
            $isTask ? '*Nomor Surat Tugas Anda Sudah Terbit*' : '*Nomor Surat Keluar Anda Sudah Terbit*',
            '',
            '*Nomor Surat:* '.$letter->fullCode(),
            '*Uraian Kegiatan:* '.$letter->subject,
            '*Tanggal Surat:* '.$letter->letterDateLabel(),
            '*Bidang:* '.($letter->bidang ?: '—'),
            '*Kode Bidang:* '.($letter->kode_bidang ?: '—'),
        ];

        if ($letter->letter_prefix !== $request->letter_prefix) {
            $lines[] = '*Nomor Kode Diminta:* '.$request->letter_prefix;
        }

        $lines[] = '';
        $lines[] = 'Nomor ini siap dipakai untuk surat Anda.';
        $lines[] = 'Diterbitkan '.($letter->created_at?->locale('id')->translatedFormat('j F Y, H:i') ?? '—').' WIB.';
        $lines[] = (string) config('app.name', 'Agenda Surat');

        return implode("\n", $lines);
    }

    /**
     * Isi pesan notifikasi surat keluar.
     */
    public function outgoingLetterMessage(OutgoingLetter $letter): string
    {
        return $this->letterMessage('Surat Keluar Baru', $letter);
    }

    /**
     * Isi pesan notifikasi surat tugas.
     */
    public function taskLetterMessage(TaskLetter $letter): string
    {
        return $this->letterMessage('Surat Tugas Baru', $letter);
    }

    /**
     * Isi pesan notifikasi SK Kadis.
     */
    public function skKadisLetterMessage(SkKadisLetter $letter): string
    {
        return $this->letterMessage('SK Kadis Baru', $letter);
    }

    /**
     * Daftar bidang (dari akun pengguna) yang dapat menerima disposisi.
     *
     * Satu bidang diwakili satu akun; bila ada beberapa akun pada bidang yang
     * sama, akun yang memiliki nomor WhatsApp dipilih lebih dulu.
     *
     * @return Collection<int, array{kode_bidang: string, name: string, user: User, phone: ?string}>
     */
    public function bidangRecipients(): Collection
    {
        return User::query()
            ->whereNotNull('kode_bidang')
            ->where('kode_bidang', '<>', '')
            ->orderBy('kode_bidang')
            ->orderBy('name')
            ->get()
            ->groupBy('kode_bidang')
            ->map(function (Collection $users, string $kodeBidang): array {
                /** @var User $user */
                $user = $users->first(fn (User $candidate): bool => filled($candidate->phone)) ?? $users->first();

                return [
                    'kode_bidang' => (string) $kodeBidang,
                    'name' => (string) $user->name,
                    'alias' => $user->alias,
                    'label' => $user->bidangLabel(),
                    'user' => $user,
                    'phone' => filled($user->phone) ? $this->gateway->normalizePhone((string) $user->phone) : null,
                ];
            })
            ->values();
    }

    /**
     * Kirim notifikasi disposisi surat masuk ke bidang yang dipilih.
     *
     * @param  Collection<int, array{kode_bidang: string, name: string, user: User, phone: ?string}>  $targets
     * @return array{ok: bool, results: array<int, array{kode_bidang: string, name: string, user_id: int, phone: ?string, status: string, message: string}>}
     */
    public function notifyDisposition(IncomingLetter $letter, Collection $targets, string $senderName): array
    {
        $message = $this->dispositionMessage($letter, $senderName);
        $timeout = max(3, (int) config('whatsapp-gateway.notify_timeout', 5));

        // Nomor gateway tidak perlu dikirimi disposisi (perangkat sendiri).
        $gatewayPhone = $this->gatewayPhone();
        $health = null;
        $results = [];

        foreach ($targets as $target) {
            $phone = $target['phone'];

            if ($phone === null) {
                $results[] = $this->dispositionResult($target, 'Bidang belum memiliki nomor WhatsApp.', 'skipped');

                continue;
            }

            if ($phone === $gatewayPhone) {
                $results[] = $this->dispositionResult($target, 'Nomor bidang sama dengan nomor gateway.', 'skipped');

                continue;
            }

            // Cek kesehatan gateway sekali saja sebelum pengiriman pertama.
            $health ??= $this->gateway->health($timeout);

            if (! $health['ok']) {
                $results[] = $this->dispositionResult($target, 'Gateway WhatsApp tidak dapat dihubungi.', 'failed');

                continue;
            }

            try {
                $result = $this->gateway->send($phone, $message, $timeout);
            } catch (Throwable $exception) {
                $result = ['ok' => false, 'message' => $exception->getMessage()];
            }

            $results[] = $result['ok']
                ? $this->dispositionResult($target, 'Notifikasi disposisi terkirim.', 'sent')
                : $this->dispositionResult($target, (string) ($result['message'] ?? 'Gagal dikirim.'), 'failed');
        }

        if (collect($results)->contains(fn (array $row): bool => $row['status'] === 'failed')) {
            Log::warning('Sebagian notifikasi disposisi surat masuk gagal dikirim.', [
                'letter_id' => $letter->id,
                'results' => $results,
            ]);
        }

        return [
            'ok' => collect($results)->contains(fn (array $row): bool => $row['status'] === 'sent'),
            'results' => $results,
        ];
    }

    /**
     * Kirim pemberitahuan pembatalan disposisi ke satu bidang.
     *
     * Dipakai saat disposisi salah kirim (mis. seharusnya PTK tetapi terkirim
     * ke SMP). Kegagalan pengiriman tidak membatalkan proses pembatalan.
     *
     * @param  array{kode_bidang: string, name: string, user: User, phone: ?string}  $target
     * @return array{ok: bool, message: string}
     */
    public function notifyDispositionCancelled(IncomingLetter $letter, array $target, string $reason, string $senderName): array
    {
        $phone = $target['phone'];

        if ($phone === null) {
            return ['ok' => false, 'message' => 'Bidang tidak memiliki nomor WhatsApp.'];
        }

        if ($phone === $this->gatewayPhone()) {
            return ['ok' => false, 'message' => 'Nomor bidang sama dengan nomor gateway.'];
        }

        $timeout = max(3, (int) config('whatsapp-gateway.notify_timeout', 5));

        $health = $this->gateway->health($timeout);

        if (! $health['ok']) {
            return ['ok' => false, 'message' => 'Gateway WhatsApp tidak dapat dihubungi.'];
        }

        try {
            $result = $this->gateway->send(
                $phone,
                $this->dispositionCancelMessage($letter, $reason, $senderName),
                $timeout,
            );
        } catch (Throwable $exception) {
            return ['ok' => false, 'message' => $exception->getMessage()];
        }

        return $result['ok']
            ? ['ok' => true, 'message' => 'Pemberitahuan pembatalan terkirim.']
            : ['ok' => false, 'message' => (string) ($result['message'] ?? 'Gagal dikirim.')];
    }

    /**
     * Susun isi pesan pembatalan disposisi.
     */
    public function dispositionCancelMessage(IncomingLetter $letter, string $reason, string $senderName): string
    {
        $lines = [
            '*Pembatalan Disposisi Surat Masuk*',
            '',
            '*Nomor Agenda:* '.$letter->agenda_number,
            '*Nomor Surat:* '.$letter->letter_number,
            '*Asal Surat:* '.$letter->sender,
            '*Perihal:* '.$letter->subject,
            '',
            'Disposisi surat ini kepada bidang Anda *dibatalkan* karena kekeliruan tujuan.',
        ];

        if (trim($reason) !== '') {
            $lines[] = '*Alasan:* '.trim($reason);
        }

        $lines[] = '';
        $lines[] = 'Mohon surat ini tidak ditindaklanjuti.';
        $lines[] = 'Dibatalkan oleh '.$senderName.'.';
        $lines[] = (string) config('app.name', 'Agenda Surat');

        return implode("\n", $lines);
    }

    /**
     * Susun isi pesan disposisi surat masuk beserta tautan unduhan.
     */
    public function dispositionMessage(IncomingLetter $letter, string $senderName): string
    {
        $lines = [
            '*Disposisi Surat Masuk*',
            '',
            '*Nomor Agenda:* '.$letter->agenda_number,
            '*Nomor Surat:* '.$letter->letter_number,
            '*Asal Surat:* '.$letter->sender,
            '*Perihal:* '.$letter->subject,
            '*Tanggal Surat:* '.($letter->letter_date?->locale('id')->translatedFormat('j F Y') ?? '—'),
            '*Diterima:* '.($letter->received_date?->locale('id')->translatedFormat('j F Y') ?? '—'),
        ];

        $sifat = $letter->sifatLabels();

        if ($sifat !== []) {
            $lines[] = '*Sifat:* '.implode(', ', $sifat);
        }

        $lines[] = '';
        $lines[] = $letter->hasAttachment()
            ? 'Silakan unduh lampiran surat melalui tautan berikut:'
            : 'Silakan buka detail surat melalui tautan berikut:';
        $lines[] = $this->publicUrl($letter);
        $lines[] = '';
        $lines[] = 'Didisposisikan oleh '.$senderName.'.';
        $lines[] = (string) config('app.name', 'Agenda Surat');

        return implode("\n", $lines);
    }

    /**
     * Tautan publik surat (lampiran bila ada, jika tidak lembar disposisi).
     *
     * Lampiran dibuka lewat tautan bertanda tangan sehingga penerima disposisi
     * dapat membukanya tanpa login. Tanda tangan dihitung dari URL relatif
     * (middleware `signed:relative`), sehingga domain publik pada
     * WHATSAPP_GATEWAY_PUBLIC_URL tetap dapat dipakai walau APP_URL menunjuk
     * localhost, dan tetap sah ketika aplikasi dipasang pada subdirektori.
     *
     * Lampiran hanya ditautkan bila berkasnya benar-benar tersimpan
     * (`hasStoredAttachment`). Bila belum/tidak ada, tautan diarahkan ke lembar
     * disposisi versi publik agar penerima tidak tertahan di halaman login.
     */
    public function publicUrl(IncomingLetter $letter): string
    {
        $route = $letter->hasStoredAttachment()
            ? 'surat-masuk.lampiran.umum'
            : 'surat-masuk.cetak.umum';

        return $this->publicBaseUrl().URL::temporarySignedRoute(
            $route,
            now()->addDays((int) config('whatsapp-gateway.public_link_ttl_days', 25)),
            ['incomingLetter' => $letter],
            false,
        );
    }

    /**
     * Basis URL publik aplikasi.
     *
     * Urutan prioritas:
     * 1. WHATSAPP_GATEWAY_PUBLIC_URL (paling eksplisit),
     * 2. APP_URL bila host-nya sama dengan host permintaan (skema resmi dipakai),
     * 3. host permintaan yang sedang berjalan — di hosting APP_URL sering masih
     *    "http://localhost" sehingga tautan WhatsApp tidak bisa dibuka penerima.
     */
    private function publicBaseUrl(): string
    {
        $override = trim((string) config('whatsapp-gateway.attachment_public_url', ''));

        if ($override !== '') {
            return rtrim($override, '/');
        }

        $appUrl = rtrim((string) config('app.url'), '/');

        if (app()->runningInConsole()) {
            return $appUrl;
        }

        $host = rtrim(request()->getSchemeAndHttpHost(), '/');

        if ($host === '') {
            return $appUrl;
        }

        if (parse_url($appUrl, PHP_URL_HOST) === parse_url($host, PHP_URL_HOST)) {
            return $appUrl;
        }

        return $host;
    }

    /**
     * @param  array{kode_bidang: string, name: string, user: User, phone: ?string}  $target
     * @return array{kode_bidang: string, name: string, user_id: int, phone: ?string, status: string, message: string}
     */
    private function dispositionResult(array $target, string $message, string $status): array
    {
        return [
            'kode_bidang' => $target['kode_bidang'],
            'name' => $target['name'],
            'user_id' => (int) $target['user']->id,
            'phone' => $target['phone'],
            'status' => $status,
            'message' => $message,
        ];
    }

    /**
     * Kirim pesan ke nomor WhatsApp bidang pemilik surat.
     *
     * @return array{ok: bool, sent: int, skipped: int, failed: int, message: string}
     */
    private function notifyBidang(?string $kodeBidang, ?string $bidangName, string $message): array
    {
        if (! $this->enabled()) {
            return $this->result(false, 0, 0, 0, 'Notifikasi WhatsApp dinonaktifkan.');
        }

        $user = $this->resolveBidangUser($kodeBidang, $bidangName);

        if ($user === null) {
            return $this->result(
                false,
                0,
                1,
                0,
                'Notifikasi WhatsApp tidak dikirim karena bidang pemilik surat tidak ditemukan.',
            );
        }

        $phone = filled($user->phone)
            ? $this->gateway->normalizePhone((string) $user->phone)
            : null;

        if ($phone === null) {
            return $this->result(
                false,
                0,
                1,
                0,
                'Notifikasi WhatsApp tidak dikirim karena bidang belum memiliki nomor WhatsApp.',
            );
        }

        if ($phone === $this->gatewayPhone()) {
            return $this->result(
                false,
                0,
                1,
                0,
                'Notifikasi WhatsApp tidak dikirim karena nomor bidang sama dengan nomor gateway.',
            );
        }

        $timeout = max(3, (int) config('whatsapp-gateway.notify_timeout', 5));

        $health = $this->gateway->health($timeout);

        if (! $health['ok']) {
            return $this->result(
                false,
                0,
                0,
                0,
                'Notifikasi WhatsApp tidak dikirim karena gateway tidak dapat dihubungi.',
            );
        }

        try {
            $result = $this->gateway->send($phone, $message, $timeout);
        } catch (Throwable $exception) {
            return $this->result(false, 0, 0, 1, 'Notifikasi WhatsApp tidak terkirim. '.$exception->getMessage());
        }

        if (! $result['ok']) {
            return $this->result(
                false,
                0,
                0,
                1,
                'Notifikasi WhatsApp tidak terkirim. '.(string) ($result['message'] ?? 'Gagal dikirim.'),
            );
        }

        return $this->result(
            true,
            1,
            0,
            0,
            'Notifikasi WhatsApp terkirim ke bidang '.$user->bidangLabel().'.',
        );
    }

    /**
     * Cari akun bidang berdasarkan kode bidang, lalu nama bidang sebagai cadangan.
     *
     * Bila satu bidang memiliki beberapa akun, akun yang memiliki nomor WhatsApp
     * dipilih lebih dulu.
     */
    private function resolveBidangUser(?string $kodeBidang, ?string $bidangName): ?User
    {
        $kodeBidang = trim((string) $kodeBidang);
        $bidangName = trim((string) $bidangName);

        $candidates = collect();

        if ($kodeBidang !== '') {
            $candidates = User::query()
                ->where('kode_bidang', $kodeBidang)
                ->orderBy('name')
                ->get();
        }

        if ($candidates->isEmpty() && $bidangName !== '') {
            $candidates = User::query()
                ->where('name', $bidangName)
                ->orderBy('name')
                ->get();
        }

        return $candidates->first(fn (User $user): bool => filled($user->phone))
            ?? $candidates->first();
    }

    /**
     * Kirim pesan ke seluruh administrator yang berhak menerima.
     *
     * @return array{ok: bool, sent: int, skipped: int, failed: int, message: string}
     */
    public function notifyAdmins(string $message): array
    {
        try {
            return $this->dispatchToAdmins($message);
        } catch (Throwable $exception) {
            Log::error('Notifikasi WhatsApp gagal diproses.', [
                'error' => $exception->getMessage(),
            ]);

            return $this->result(false, 0, 0, 0, 'Notifikasi WhatsApp gagal diproses.');
        }
    }

    /**
     * @return array{ok: bool, sent: int, skipped: int, failed: int, message: string}
     */
    private function dispatchToAdmins(string $message): array
    {
        if (! $this->enabled()) {
            return $this->result(false, 0, 0, 0, 'Notifikasi WhatsApp dinonaktifkan.');
        }

        // Nomor gateway hanya dibaca dari sesi tersimpan (tanpa permintaan HTTP
        // tambahan) agar pencatatan surat tetap cepat.
        $sender = $this->gatewayPhone();
        $timeout = max(3, (int) config('whatsapp-gateway.notify_timeout', 5));

        $admins = $this->recipients($sender)['admins'];
        $targets = $admins->where('can_receive', true)->values();
        $skipped = $admins->count() - $targets->count();

        if ($targets->isEmpty()) {
            return $this->result(
                false,
                0,
                $skipped,
                0,
                'Notifikasi WhatsApp tidak dikirim karena belum ada administrator dengan nomor yang bisa dihubungi.',
            );
        }

        $health = $this->gateway->health($timeout);

        if (! $health['ok']) {
            return $this->result(
                false,
                0,
                $skipped,
                0,
                'Notifikasi WhatsApp tidak dikirim karena gateway tidak dapat dihubungi.',
            );
        }

        $sent = 0;
        $failed = 0;
        $errors = [];

        foreach ($targets as $target) {
            try {
                $result = $this->gateway->send((string) $target['phone'], $message, $timeout);
            } catch (Throwable $exception) {
                $result = ['ok' => false, 'message' => $exception->getMessage()];
            }

            if ($result['ok']) {
                $sent++;

                continue;
            }

            $failed++;
            $errors[] = $target['user']->name.': '.($result['message'] ?? 'gagal dikirim');
        }

        if ($errors !== []) {
            Log::warning('Sebagian notifikasi WhatsApp surat gagal dikirim.', [
                'errors' => $errors,
                'skipped' => $skipped,
            ]);
        }

        return $this->result($sent > 0, $sent, $skipped, $failed, $this->summary($sent, $skipped, $failed));
    }

    /**
     * Ringkasan hasil pengiriman untuk pesan flash.
     */
    private function summary(int $sent, int $skipped, int $failed): string
    {
        $parts = [];

        if ($sent > 0) {
            $parts[] = "Notifikasi WhatsApp terkirim ke {$sent} admin.";
        }

        if ($failed > 0) {
            $parts[] = "{$failed} notifikasi gagal dikirim.";
        }

        if ($sent === 0 && $failed > 0) {
            array_unshift($parts, 'Notifikasi WhatsApp tidak terkirim.');
        }

        if ($skipped > 0) {
            $parts[] = "{$skipped} admin dilewati (tanpa nomor atau memakai nomor gateway).";
        }

        return implode(' ', $parts);
    }

    /**
     * @return array{ok: bool, sent: int, skipped: int, failed: int, message: string}
     */
    private function result(bool $ok, int $sent, int $skipped, int $failed, string $message): array
    {
        return [
            'ok' => $ok,
            'sent' => $sent,
            'skipped' => $skipped,
            'failed' => $failed,
            'message' => $message,
        ];
    }

    /**
     * Susun isi pesan notifikasi surat.
     */
    private function letterMessage(string $heading, OutgoingLetter|SkKadisLetter|TaskLetter $letter): string
    {
        $lines = [
            '*'.$heading.'*',
            '',
            '*Nomor:* '.$letter->fullCode(),
            '*Perihal:* '.$letter->subject,
            '*Tanggal:* '.$letter->letterDateLabel(),
            '*Bidang:* '.($letter->bidang ?: '—'),
            '*Dicatat oleh:* '.($letter->user?->name ?? '—'),
            '',
            'Dikirim '.now()->locale('id')->translatedFormat('j F Y, H:i').' WIB.',
            (string) config('app.name', 'Agenda Surat'),
        ];

        return implode("\n", $lines);
    }
}
