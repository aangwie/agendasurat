<?php

namespace App\Http\Controllers;

use App\Http\Requests\LetterNumberRequestRequest;
use App\Models\LetterNumberRequest;
use App\Models\LetterNumberRequestView;
use App\Services\WhatsappNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LetterNumberRequestController extends Controller
{
    public function __construct(private readonly WhatsappNotifier $notifier) {}

    /**
     * Kirim permintaan nomor surat keluar (khusus akun non-administrator).
     *
     * Kode bidang otomatis diambil dari akun pemohon sehingga administrator
     * langsung tahu bidang mana yang meminta nomor.
     */
    public function store(LetterNumberRequestRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $attachment = $request->file('attachment');

        unset($validated['attachment'], $validated['remove_attachment']);

        $letterRequest = LetterNumberRequest::create([
            'user_id' => $user->id,
            'kode_bidang' => $user->kode_bidang,
            'bidang_name' => $user->name,
            'letter_type' => $validated['letter_type'] ?? LetterNumberRequest::TYPE_OUTGOING,
            'letter_prefix' => $validated['letter_prefix'],
            'subject' => $validated['subject'],
            'letter_date' => $validated['letter_date'],
            'status' => LetterNumberRequest::STATUS_PENDING,
        ]);

        if ($attachment instanceof UploadedFile) {
            $this->storeAttachment($letterRequest, $attachment);
        }

        // Notifikasi WhatsApp ke administrator (kegagalan tidak membatalkan request).
        $notice = $this->notifier->notifyLetterNumberRequest($letterRequest);

        $letterRequest->forceFill([
            'notify_status' => $this->notifyStatus($notice),
            'notify_message' => $notice['message'] ?? null,
        ])->save();

        $message = 'Permintaan nomor surat terkirim. Administrator akan menerbitkan nomornya.';

        if (filled($notice['message'] ?? null)) {
            $message .= ' '.$notice['message'];
        }

        // Permintaan yang baru dibuat pemohon tidak perlu menjadi balon
        // notifikasi untuk dirinya sendiri.
        LetterNumberRequestView::markSeen($user, $letterRequest->letter_type);

        return response()->json([
            'message' => $message,
            'notice' => $notice,
            'data' => $this->payload($letterRequest),
            'pending_count' => $this->pendingCountFor($request),
        ], 201);
    }

    /**
     * Riwayat permintaan nomor surat milik pengguna yang sedang masuk.
     */
    public function mine(Request $request): JsonResponse
    {
        $requests = LetterNumberRequest::query()
            ->with(['outgoingLetter', 'taskLetter'])
            ->where('user_id', $request->user()->id)
            ->visibleToOwner()
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (LetterNumberRequest $item): array => $this->payload($item));

        return response()->json([
            'data' => $requests,
            'pending_count' => $this->pendingCountFor($request),
        ]);
    }

    /**
     * Perbarui permintaan nomor surat milik pemohon (khusus non-administrator).
     */
    public function update(LetterNumberRequestRequest $request, LetterNumberRequest $letterNumberRequest): JsonResponse
    {
        $validated = $request->validated();
        $attachment = $request->file('attachment');
        $removeAttachment = (bool) ($validated['remove_attachment'] ?? false);

        unset($validated['attachment'], $validated['remove_attachment']);

        $letterNumberRequest->fill($validated)->save();

        if ($attachment instanceof UploadedFile) {
            $this->storeAttachment($letterNumberRequest, $attachment);
        } elseif ($removeAttachment) {
            $this->removeAttachment($letterNumberRequest);
        }

        // Perubahan oleh pemohon sendiri tidak dihitung sebagai notifikasi baru.
        LetterNumberRequestView::markSeen($request->user(), $letterNumberRequest->letter_type);

        return response()->json([
            'message' => 'Permintaan nomor surat berhasil diperbarui.',
            'data' => $this->payload($letterNumberRequest->fresh()),
            'pending_count' => $this->pendingCountFor($request),
        ]);
    }

    /**
     * Hapus permintaan milik pemohon, atau batalkan permintaan oleh administrator.
     *
     * Permintaan yang dibatalkan administrator ikut dihapus agar tidak lagi
     * tampil pada riwayat pemohon (bidang yang mengirim permintaan).
     */
    public function destroy(Request $request, LetterNumberRequest $letterNumberRequest): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user !== null && $letterNumberRequest->canBeDeletedBy($user), 403);

        $isAdmin = $user->isAdmin();
        $bidangName = $letterNumberRequest->bidang_name;
        $indexRoute = $this->indexRouteFor($letterNumberRequest);

        $letterNumberRequest->deleteAttachment();
        $letterNumberRequest->delete();

        return redirect()
            ->route($indexRoute)
            ->with('status', $isAdmin
                ? "Permintaan nomor surat dari {$bidangName} dibatalkan dan dihapus."
                : 'Permintaan nomor surat berhasil dihapus.');
    }

    /**
     * Halaman daftar surat yang sesuai dengan jenis permintaan.
     */
    private function indexRouteFor(LetterNumberRequest $letterRequest): string
    {
        return $letterRequest->letter_type === LetterNumberRequest::TYPE_TASK
            ? 'surat-tugas.index'
            : 'surat-keluar.index';
    }

    /**
     * Jumlah permintaan yang masih menunggu nomor (untuk badge notifikasi admin).
     */
    public function pendingCountFor(Request $request): int
    {
        if (! $request->user()?->isAdmin()) {
            return LetterNumberRequest::query()
                ->where('user_id', $request->user()?->id)
                ->pending()
                ->count();
        }

        return LetterNumberRequest::query()->pending()->count();
    }

    /**
     * Bentuk data permintaan untuk respons JSON.
     *
     * @return array<string, mixed>
     */
    private function payload(LetterNumberRequest $request): array
    {
        return [
            'id' => $request->id,
            'letter_prefix' => $request->letter_prefix,
            'subject' => $request->subject,
            'letter_date' => $request->letter_date?->format('Y-m-d'),
            'letter_date_label' => $request->letterDateLabel(),
            'kode_bidang' => $request->kode_bidang,
            'bidang_name' => $request->bidang_name,
            'letter_type' => $request->letter_type,
            'status' => $request->status,
            'status_label' => $request->statusLabel(),
            'requested_at_label' => $request->requestedAtLabel(),
            'letter_number' => $request->fulfilledLetter()?->fullCode(),
            'attachment_name' => $request->hasStoredAttachment() ? $request->attachmentLabel() : null,
            'attachment_kind' => $request->hasStoredAttachment() ? $request->attachmentPreviewKind() : null,
            'attachment_url' => $request->hasStoredAttachment()
                ? route('surat-keluar.permintaan.lampiran', $request)
                : null,
        ];
    }

    /**
     * Tampilkan lampiran permintaan nomor surat (admin atau pemohon).
     */
    public function attachment(Request $request, LetterNumberRequest $letterNumberRequest): StreamedResponse
    {
        $user = $request->user();

        abort_unless($user !== null
            && ($user->isAdmin() || $letterNumberRequest->user_id === $user->id), 403);

        abort_unless($letterNumberRequest->hasStoredAttachment(), 404, 'Permintaan ini tidak memiliki lampiran.');

        $disk = Storage::disk(LetterNumberRequest::ATTACHMENT_DISK);
        $path = (string) $letterNumberRequest->attachment_path;

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=600',
        ];

        return $disk->response($path, $letterNumberRequest->attachmentLabel(), $headers, 'inline');
    }

    /**
     * Simpan lampiran permintaan (mengganti lampiran lama bila ada).
     */
    private function storeAttachment(LetterNumberRequest $letterRequest, UploadedFile $file): void
    {
        $letterRequest->deleteAttachment();

        $letterRequest->forceFill([
            'attachment_path' => $file->store('letter-number-requests', LetterNumberRequest::ATTACHMENT_DISK),
            'attachment_name' => $file->getClientOriginalName(),
        ])->save();
    }

    /**
     * Hapus lampiran permintaan dari disk dan database.
     */
    private function removeAttachment(LetterNumberRequest $letterRequest): void
    {
        $letterRequest->deleteAttachment();

        $letterRequest->forceFill([
            'attachment_path' => null,
            'attachment_name' => null,
        ])->save();
    }

    /**
     * Ringkas status notifikasi menjadi satu kata untuk disimpan.
     *
     * @param  array{ok?: bool, sent?: int, failed?: int, message?: string}  $notice
     */
    private function notifyStatus(array $notice): string
    {
        if (($notice['sent'] ?? 0) > 0) {
            return 'sent';
        }

        return ($notice['failed'] ?? 0) > 0 ? 'failed' : 'skipped';
    }
}
