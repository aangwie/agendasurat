<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LetterNumberRequestRequest;
use App\Models\LetterNumberRequest;
use App\Services\WhatsappNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        $letterNumberRequest->fill($request->validated())->save();

        return response()->json([
            'message' => 'Permintaan nomor surat berhasil diperbarui.',
            'data' => $this->payload($letterNumberRequest->fresh()),
            'pending_count' => $this->pendingCountFor($request, $letterNumberRequest->letter_type),
        ]);
    }

    /**
     * Hapus permintaan milik pemohon, atau batalkan permintaan oleh administrator.
     */
    public function destroy(Request $request, LetterNumberRequest $letterNumberRequest): JsonResponse
    {
        $user = $request->user();

        abort_unless($user !== null && $letterNumberRequest->canBeDeletedBy($user), 403);

        $letterType = $letterNumberRequest->letter_type;

        if ($user->isAdmin()) {
            $letterNumberRequest->forceFill([
                'status' => LetterNumberRequest::STATUS_REJECTED,
            ])->save();

            $message = "Permintaan nomor surat dari {$letterNumberRequest->bidang_name} dibatalkan.";
            $data = $this->payload($letterNumberRequest->fresh());
        } else {
            $letterNumberRequest->delete();

            $message = 'Permintaan nomor surat berhasil dihapus.';
            $data = null;
        }

        return response()->json([
            'message' => $message,
            'data' => $data,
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
        ];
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
