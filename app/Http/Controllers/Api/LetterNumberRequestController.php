<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LetterNumberRequestRequest;
use App\Models\LetterNumberRequest;
use App\Services\WhatsappNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Permintaan nomor surat untuk aplikasi Android.
 *
 * Akun bidang mengirim permintaan nomor (surat keluar atau surat tugas),
 * administrator menanggapi/membatalkan, dan pemohon dapat mengubah atau
 * menghapus permintaannya selama nomor belum diterbitkan.
 */
class LetterNumberRequestController extends Controller
{
    public function __construct(private readonly WhatsappNotifier $notifier) {}

    /**
     * Daftar permintaan sesuai jenis surat.
     *
     * Administrator menerima antrean permintaan yang masih menunggu nomor,
     * sedangkan akun bidang menerima riwayat permintaannya sendiri.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $letterType = $this->letterType($request);

        if ($user->isAdmin()) {
            $requests = LetterNumberRequest::query()
                ->with('user')
                ->where('letter_type', $letterType)
                ->pending()
                ->orderBy('id')
                ->get()
                ->map(fn (LetterNumberRequest $item): array => $this->payload($item));
        } else {
            $requests = LetterNumberRequest::query()
                ->with(['outgoingLetter', 'taskLetter'])
                ->where('letter_type', $letterType)
                ->where('user_id', $user->id)
                ->visibleToOwner()
                ->orderByDesc('id')
                ->limit(20)
                ->get()
                ->map(fn (LetterNumberRequest $item): array => $this->payload($item));
        }

        return response()->json([
            'data' => $requests,
            'letter_type' => $letterType,
            'is_admin' => $user->isAdmin(),
            'pending_count' => $this->pendingCountFor($request, $letterType),
        ]);
    }

    /**
     * Kirim permintaan nomor surat (khusus akun non-administrator).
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

        return response()->json([
            'message' => $message,
            'notice' => $notice,
            'data' => $this->payload($letterRequest),
            'pending_count' => $this->pendingCountFor($request, $letterRequest->letter_type),
        ], 201);
    }

    /**
     * Perbarui permintaan nomor surat milik pemohon.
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

        return response()->json([
            'message' => 'Permintaan nomor surat berhasil diperbarui.',
            'data' => $this->payload($letterNumberRequest->fresh()),
            'pending_count' => $this->pendingCountFor($request, $letterNumberRequest->letter_type),
        ]);
    }

    /**
     * Hapus permintaan milik pemohon, atau batalkan permintaan oleh administrator.
     *
     * Permintaan yang dibatalkan administrator ikut dihapus agar hilang juga
     * dari riwayat pemohon (bidang yang mengirim permintaan).
     */
    public function destroy(Request $request, LetterNumberRequest $letterNumberRequest): JsonResponse
    {
        $user = $request->user();

        abort_unless($user !== null && $letterNumberRequest->canBeDeletedBy($user), 403);

        $letterType = $letterNumberRequest->letter_type;
        $isAdmin = $user->isAdmin();
        $bidangName = $letterNumberRequest->bidang_name;

        $letterNumberRequest->deleteAttachment();
        $letterNumberRequest->delete();

        return response()->json([
            'message' => $isAdmin
                ? "Permintaan nomor surat dari {$bidangName} dibatalkan dan dihapus."
                : 'Permintaan nomor surat berhasil dihapus.',
            'data' => null,
            'pending_count' => $this->pendingCountFor($request, $letterType),
        ]);
    }

    /**
     * Jenis surat dari query string (outgoing/task).
     */
    private function letterType(Request $request): string
    {
        $type = (string) $request->query('letter_type', LetterNumberRequest::TYPE_OUTGOING);

        return in_array($type, LetterNumberRequest::TYPES, true)
            ? $type
            : LetterNumberRequest::TYPE_OUTGOING;
    }

    /**
     * Jumlah permintaan yang masih menunggu nomor.
     */
    private function pendingCountFor(Request $request, string $letterType): int
    {
        $query = LetterNumberRequest::query()
            ->where('letter_type', $letterType)
            ->pending();

        if (! $request->user()?->isAdmin()) {
            $query->where('user_id', $request->user()?->id);
        }

        return $query->count();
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
            'user_id' => $request->user_id,
            'letter_type' => $request->letter_type,
            'letter_prefix' => $request->letter_prefix,
            'subject' => $request->subject,
            'letter_date' => $request->letter_date?->format('Y-m-d'),
            'letter_date_label' => $request->letterDateLabel(),
            'kode_bidang' => $request->kode_bidang,
            'bidang_name' => $request->bidang_name,
            'status' => $request->status,
            'status_label' => $request->statusLabel(),
            'requested_at_label' => $request->requestedAtLabel(),
            'letter_number' => $request->fulfilledLetter()?->fullCode(),
            'attachment_name' => $request->hasStoredAttachment() ? $request->attachmentLabel() : null,
            'attachment_kind' => $request->hasStoredAttachment() ? $request->attachmentPreviewKind() : null,
            'attachment_url' => $request->hasStoredAttachment()
                ? URL::temporarySignedRoute(
                    'api.permintaan-nomor.lampiran',
                    now()->addMinutes(60),
                    ['letterNumberRequest' => $request->id],
                    absolute: false,
                )
                : null,
        ];
    }

    /**
     * Tampilkan lampiran permintaan lewat tautan bertanda tangan (tanpa token).
     */
    public function attachment(LetterNumberRequest $letterNumberRequest): StreamedResponse
    {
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
