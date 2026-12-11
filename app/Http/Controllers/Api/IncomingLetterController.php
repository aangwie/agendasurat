<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Http\Requests\IncomingLetterRequest;
use App\Models\IncomingLetter;
use App\Models\InstitutionProfile;
use App\Models\LetterDisposition;
use App\Services\WhatsappNotifier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncomingLetterController extends Controller
{
    use PresentsApiData;

    /**
     * Pilihan jumlah baris per halaman.
     *
     * @var list<int>
     */
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    private const DEFAULT_PER_PAGE = 10;

    /**
     * Batas ukuran lampiran surat (KB).
     */
    private const ATTACHMENT_MAX_KB = 10240;

    public function __construct(private readonly WhatsappNotifier $notifier) {}

    /**
     * Daftar surat masuk pada satu tahun agenda (default tahun berjalan).
     */
    public function index(Request $request): JsonResponse
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $currentYear = (int) now()->year;
        $requestedYear = filter_var($request->query('tahun'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1900, 'max_range' => 2999],
        ]);
        $year = $requestedYear === false ? $currentYear : (int) $requestedYear;

        $letters = IncomingLetter::query()
            ->with('dispositions.user')
            ->forYear($year)
            ->search($search)
            ->orderByDesc('received_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $user = $request->user();

        return response()->json([
            'data' => collect($letters->items())
                ->map(fn (IncomingLetter $letter): array => $this->incomingLetterPayload($letter, $user))
                ->all(),
            'meta' => $this->paginationMeta($letters),
            'filters' => [
                'q' => $search,
                'tahun' => $year,
                'per_page' => $perPage,
                'years' => IncomingLetter::availableYears(),
                'can_manage' => $user?->canManageIncomingLetters() ?? false,
                'suggested_agenda_number' => IncomingLetter::suggestAgendaNumber($year),
                'total_year' => IncomingLetter::query()->forYear($year)->count(),
            ],
        ]);
    }

    /**
     * Rincian satu surat masuk beserta riwayat disposisi.
     */
    public function show(Request $request, IncomingLetter $incomingLetter): JsonResponse
    {
        $incomingLetter->load('dispositions.user');

        return response()->json([
            'data' => $this->incomingLetterPayload($incomingLetter, $request->user(), detailed: true),
        ]);
    }

    /**
     * Catat surat masuk baru dari aplikasi.
     */
    public function store(IncomingLetterRequest $request): JsonResponse
    {
        $letter = IncomingLetter::create($request->validated());

        return response()->json([
            'message' => "Surat masuk {$letter->agenda_number} berhasil ditambahkan.",
            'data' => $this->incomingLetterPayload($letter, $request->user(), detailed: true),
        ], 201);
    }

    /**
     * Perbarui surat masuk.
     */
    public function update(IncomingLetterRequest $request, IncomingLetter $incomingLetter): JsonResponse
    {
        $incomingLetter->update($request->validated());

        return response()->json([
            'message' => "Surat masuk {$incomingLetter->agenda_number} berhasil diperbarui.",
            'data' => $this->incomingLetterPayload($incomingLetter->fresh('dispositions.user'), $request->user(), detailed: true),
        ]);
    }

    /**
     * Hapus surat masuk beserta lampirannya.
     */
    public function destroy(Request $request, IncomingLetter $incomingLetter): JsonResponse
    {
        $agendaNumber = $incomingLetter->agenda_number;

        $incomingLetter->deleteAttachment();
        $incomingLetter->delete();

        return response()->json([
            'message' => "Surat masuk {$agendaNumber} berhasil dihapus.",
        ]);
    }

    /**
     * Unduh/pratinjau lampiran lewat tautan bertanda tangan (tanpa token).
     */
    public function attachment(IncomingLetter $incomingLetter): StreamedResponse
    {
        abort_unless($incomingLetter->hasAttachment(), 404, 'Surat ini tidak memiliki lampiran.');

        $disk = Storage::disk(IncomingLetter::ATTACHMENT_DISK);
        $path = (string) $incomingLetter->attachment_path;

        abort_unless($disk->exists($path), 404, 'Berkas lampiran tidak ditemukan di server.');

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=600',
        ];

        return $disk->response($path, $incomingLetter->attachmentLabel(), $headers, 'inline');
    }

    /**
     * Lembar disposisi untuk dicetak (dibuka di browser ponsel).
     */
    public function print(IncomingLetter $incomingLetter): View
    {
        return view('surat-masuk.cetak', [
            'letter' => $incomingLetter,
            'profile' => InstitutionProfile::current(),
        ]);
    }

    /**
     * Data popup disposisi: daftar bidang, lampiran, dan riwayat terakhir.
     */
    public function disposition(IncomingLetter $incomingLetter): JsonResponse
    {
        $history = $incomingLetter->dispositions()
            ->orderByDesc('id')
            ->get()
            ->unique('kode_bidang')
            ->reject(fn (LetterDisposition $disposition): bool => ! $disposition->isActive())
            ->keyBy('kode_bidang');

        $bidangs = $this->notifier->bidangRecipients()
            ->map(function (array $recipient) use ($history): array {
                /** @var LetterDisposition|null $last */
                $last = $history->get($recipient['kode_bidang']);

                return [
                    'kode_bidang' => $recipient['kode_bidang'],
                    'name' => $recipient['name'],
                    'alias' => $recipient['alias'] ?? null,
                    'label' => $recipient['label'] ?? $recipient['name'],
                    'phone' => $recipient['phone'],
                    'can_receive' => $recipient['phone'] !== null,
                    'disposition_id' => $last?->id,
                    'last_status' => $last?->status,
                    'last_status_label' => $last?->statusLabel(),
                    'last_sent_at' => $last?->sent_at?->locale('id')->translatedFormat('j M Y, H:i'),
                ];
            })
            ->values();

        return response()->json([
            'ok' => true,
            'letter' => [
                'id' => $incomingLetter->id,
                'agenda_number' => $incomingLetter->agenda_number,
                'letter_number' => $incomingLetter->letter_number,
                'sender' => $incomingLetter->sender,
                'subject' => $incomingLetter->subject,
                'letter_date' => $incomingLetter->letter_date?->locale('id')->translatedFormat('j F Y'),
                'received_date' => $incomingLetter->received_date?->locale('id')->translatedFormat('j F Y'),
                'sifat' => $incomingLetter->sifatLabels(),
            ],
            'attachment' => $this->attachmentPayload($incomingLetter),
            'bidangs' => $bidangs,
        ]);
    }

    /**
     * Kirim disposisi surat masuk ke bidang yang dicentang via WhatsApp.
     */
    public function sendDisposition(Request $request, IncomingLetter $incomingLetter): JsonResponse
    {
        $data = $request->validate([
            'bidangs' => ['required', 'array', 'min:1'],
            'bidangs.*' => ['string', 'max:30'],
            'attachment' => ['nullable', ...$this->attachmentRules()],
        ], [
            'bidangs.required' => 'Pilih minimal satu bidang tujuan disposisi.',
            'bidangs.min' => 'Pilih minimal satu bidang tujuan disposisi.',
            ...$this->attachmentMessages(),
        ], [
            'bidangs' => 'bidang tujuan',
            'attachment' => 'lampiran',
        ]);

        $selected = array_values(array_unique($data['bidangs']));

        $targets = $this->notifier->bidangRecipients()
            ->filter(fn (array $recipient): bool => in_array($recipient['kode_bidang'], $selected, true))
            ->values();

        if ($targets->isEmpty()) {
            return response()->json([
                'ok' => false,
                'message' => 'Bidang yang dipilih tidak ditemukan.',
            ], 422);
        }

        $file = $request->file('attachment');

        if ($file !== null) {
            $this->storeAttachment($incomingLetter, $file);
        }

        $user = $request->user();
        $result = $this->notifier->notifyDisposition($incomingLetter, $targets, (string) $user?->name);

        $stored = [];

        foreach ($result['results'] as $row) {
            $record = LetterDisposition::create([
                'incoming_letter_id' => $incomingLetter->id,
                'kode_bidang' => $row['kode_bidang'],
                'bidang_name' => $row['name'],
                'user_id' => $row['user_id'],
                'phone' => $row['phone'],
                'status' => $row['status'],
                'message' => $row['message'],
                'disposed_by' => $user?->id,
                'sent_at' => $row['status'] === LetterDisposition::STATUS_SENT ? now() : null,
            ]);

            $row['disposition_id'] = $record->id;
            $row['sent_at'] = $record->sent_at?->locale('id')->translatedFormat('j M Y, H:i');
            $stored[] = $row;
        }

        $sent = collect($result['results'])->where('status', LetterDisposition::STATUS_SENT)->count();
        $failed = collect($result['results'])->where('status', LetterDisposition::STATUS_FAILED)->count();
        $skipped = collect($result['results'])->where('status', LetterDisposition::STATUS_SKIPPED)->count();

        $message = $this->dispositionSummary($sent, $failed, $skipped);

        if (! $incomingLetter->hasStoredAttachment()) {
            $message .= ' Lampiran surat belum tersimpan, sehingga tautan pada pesan mengarah ke lembar disposisi.';
        }

        return response()->json([
            'ok' => $sent > 0,
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'message' => $message,
            'results' => $stored,
            'attachment' => $this->attachmentPayload($incomingLetter),
        ]);
    }

    /**
     * Batalkan disposisi surat masuk pada satu bidang (mis. salah tujuan).
     */
    public function cancelDisposition(Request $request, IncomingLetter $incomingLetter): JsonResponse
    {
        $data = $request->validate([
            'kode_bidang' => ['required', 'string', 'max:30'],
            'reason' => ['nullable', 'string', 'max:255'],
            'notify' => ['nullable', 'boolean'],
        ], [
            'kode_bidang.required' => 'Pilih bidang yang disposisinya akan dibatalkan.',
            'reason.max' => 'Alasan pembatalan maksimal 255 karakter.',
        ], [
            'kode_bidang' => 'bidang',
            'reason' => 'alasan pembatalan',
        ]);

        $disposition = $incomingLetter->dispositions()
            ->where('kode_bidang', $data['kode_bidang'])
            ->whereIn('status', LetterDisposition::ACTIVE_STATUSES)
            ->orderByDesc('id')
            ->first();

        if ($disposition === null) {
            return response()->json([
                'ok' => false,
                'message' => 'Tidak ada disposisi aktif untuk bidang tersebut.',
            ], 422);
        }

        $user = $request->user();
        $reason = trim((string) ($data['reason'] ?? ''));

        $cancelled = LetterDisposition::create([
            'incoming_letter_id' => $incomingLetter->id,
            'kode_bidang' => $disposition->kode_bidang,
            'bidang_name' => $disposition->bidang_name,
            'user_id' => $disposition->user_id,
            'phone' => $disposition->phone,
            'status' => LetterDisposition::STATUS_CANCELLED,
            'message' => $reason !== '' ? $reason : 'Dibatalkan oleh '.$user?->name.'.',
            'disposed_by' => $user?->id,
            'cancelled_at' => now(),
            'cancel_reason' => $reason !== '' ? $reason : null,
        ]);

        $notification = null;

        if ($request->boolean('notify')) {
            $target = $this->notifier->bidangRecipients()
                ->firstWhere('kode_bidang', $disposition->kode_bidang);

            if (is_array($target)) {
                $notification = $this->notifier->notifyDispositionCancelled(
                    $incomingLetter,
                    $target,
                    $reason,
                    (string) $user?->name,
                );
            }
        }

        $label = $disposition->bidang_name;

        return response()->json([
            'ok' => true,
            'message' => 'Disposisi ke '.$label.' dibatalkan.'
                .($notification !== null ? ' '.$notification['message'] : ''),
            'notification' => $notification,
            'cancelled' => [
                'id' => $cancelled->id,
                'kode_bidang' => $cancelled->kode_bidang,
                'bidang_name' => $cancelled->bidang_name,
                'reason' => $cancelled->cancel_reason,
                'cancelled_at' => $cancelled->cancelled_at?->locale('id')->translatedFormat('j M Y, H:i'),
            ],
        ]);
    }

    /**
     * Unggah/ganti lampiran surat.
     */
    public function uploadAttachment(Request $request, IncomingLetter $incomingLetter): JsonResponse
    {
        $request->validate([
            'attachment' => ['required', ...$this->attachmentRules()],
        ], $this->attachmentMessages(), [
            'attachment' => 'lampiran',
        ]);

        $file = $request->file('attachment');
        abort_if($file === null, 422);

        $this->storeAttachment($incomingLetter, $file);

        return response()->json([
            'ok' => true,
            'message' => 'Lampiran surat berhasil diunggah.',
            'attachment' => $this->attachmentPayload($incomingLetter),
        ]);
    }

    /**
     * Hapus lampiran surat.
     */
    public function removeAttachment(IncomingLetter $incomingLetter): JsonResponse
    {
        $incomingLetter->deleteAttachment();
        $incomingLetter->update(['attachment_path' => null, 'attachment_name' => null]);

        return response()->json([
            'ok' => true,
            'message' => 'Lampiran surat dihapus.',
            'attachment' => $this->attachmentPayload($incomingLetter),
        ]);
    }

    /**
     * Ringkasan hasil pengiriman disposisi.
     */
    private function dispositionSummary(int $sent, int $failed, int $skipped): string
    {
        $parts = [];

        if ($sent > 0) {
            $parts[] = "Disposisi terkirim ke {$sent} bidang.";
        }

        if ($failed > 0) {
            $parts[] = "{$failed} bidang gagal dikirimi notifikasi.";
        }

        if ($skipped > 0) {
            $parts[] = "{$skipped} bidang dilewati (tanpa nomor WhatsApp atau memakai nomor gateway).";
        }

        if ($parts === []) {
            return 'Disposisi tidak terkirim.';
        }

        return implode(' ', $parts);
    }

    /**
     * Simpan berkas lampiran (mengganti lampiran lama bila ada).
     */
    private function storeAttachment(IncomingLetter $incomingLetter, UploadedFile $file): void
    {
        $incomingLetter->deleteAttachment();

        $incomingLetter->update([
            'attachment_path' => $file->store('incoming-letters', IncomingLetter::ATTACHMENT_DISK),
            'attachment_name' => $file->getClientOriginalName(),
        ]);
    }

    /**
     * Aturan validasi berkas lampiran surat.
     *
     * @return array<int, string>
     */
    private function attachmentRules(): array
    {
        return ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:'.self::ATTACHMENT_MAX_KB];
    }

    /**
     * Pesan validasi berkas lampiran surat.
     *
     * @return array<string, string>
     */
    private function attachmentMessages(): array
    {
        return [
            'attachment.required' => 'Pilih berkas lampiran terlebih dahulu.',
            'attachment.file' => 'Lampiran gagal diunggah. Silakan pilih ulang berkas.',
            'attachment.mimes' => 'Lampiran harus berupa PDF atau gambar (JPG, PNG, WEBP).',
            'attachment.max' => 'Ukuran lampiran maksimal 10 MB.',
            'attachment.uploaded' => 'Lampiran gagal diunggah. Batas ukuran berkas pada server hosting '
                .'kemungkinan lebih kecil dari ukuran berkas ini.',
        ];
    }
}
