<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\LetterNumberRequest;
use App\Models\OutgoingLetter;
use App\Models\SkKadisLetter;
use App\Models\TaskLetter;
use App\Models\User;
use App\Services\WhatsappNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Logika bersama untuk arsip surat bernomor: surat keluar, surat tugas,
 * dan SK Kadis. Ketiga modul memiliki struktur data & aturan penomoran yang
 * sama, sehingga daftar, formulir, dan aksi CRUD disatukan di sini.
 *
 * Controller tetap menyediakan endpoint agar tipe FormRequest (dan pesan
 * validasinya) tetap spesifik untuk setiap modul.
 */
trait HandlesNumberedLetters
{
    /**
     * Daftar surat bernomor dengan pencarian dan paginasi.
     *
     * @param  class-string<Model>  $modelClass
     */
    protected function numberedIndex(Request $request, string $modelClass): JsonResponse
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $letters = $modelClass::query()
            ->with('user')
            ->search($search)
            ->orderByDesc('year')
            ->orderByDesc('code')
            ->orderByDesc('sub_code')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $user = $request->user();
        $module = $this->numberedModule($modelClass);

        return response()->json([
            'data' => collect($letters->items())
                ->map(fn (Model $letter): array => $this->numberedLetterPayload($letter, $module, $user))
                ->all(),
            'meta' => $this->paginationMeta($letters),
            'filters' => $this->numberedFilters($request, $modelClass),
        ]);
    }

    /**
     * Opsi formulir surat bernomor (tahun, bulan, kode, subkode, bidang).
     *
     * @param  class-string<Model>  $modelClass
     */
    protected function numberedMeta(Request $request, string $modelClass): JsonResponse
    {
        return response()->json($this->numberedFilters($request, $modelClass));
    }

    /**
     * Simpan surat bernomor baru.
     *
     * @param  class-string<Model>  $modelClass
     * @param  callable(Model): array<string, mixed>  $notify
     */
    protected function numberedStore(Request $request, string $modelClass, callable $notify): JsonResponse
    {
        $data = Arr::only($request->validated(), [
            'year',
            'month',
            'code',
            'sub_code',
            'letter_prefix',
            'kode_bidang',
            'letter_number',
            'subject',
            'letter_date',
            'bidang',
        ]);

        $data['user_id'] = $request->user()->id;

        $letter = $modelClass::create($data);

        $fulfilled = $this->fulfilLetterNumberRequest($letter, $request);

        // Surat keluar/surat tugas yang menanggapi permintaan nomor sudah
        // diberitahukan ke bidang pemohon; jangan kirim notifikasi ke admin.
        $notice = $fulfilled === null
            ? $notify($letter)
            : ['message' => null];

        $label = $this->numberedLabel($modelClass);
        $message = "{$label} {$letter->fullCode()} berhasil ditambahkan.";

        if (is_array($notice) && filled($notice['message'] ?? null)) {
            $message .= ' '.$notice['message'];
        }

        if ($fulfilled !== null) {
            $message .= ' '.$fulfilled;
        }

        return response()->json([
            'message' => $message,
            'notice' => $notice,
            'data' => $this->numberedLetterPayload($letter->fresh('user'), $this->numberedModule($modelClass), $request->user()),
            'filters' => $this->numberedFilters($request, $modelClass),
        ], 201);
    }

    /**
     * Tandai permintaan nomor surat yang cocok sebagai terpenuhi.
     *
     * Bila administrator menanggapi permintaan tertentu, ID permintaan itu yang
     * dipakai. Tanpa ID, pencocokan memakai kode depan, uraian kegiatan, tanggal
     * surat, dan kode bidang pemohon.
     */
    protected function fulfilLetterNumberRequest(Model $letter, Request $request): ?string
    {
        $admin = $request->user();

        if ($admin === null || ! $admin->isAdmin()) {
            return null;
        }

        // Hanya surat keluar & surat tugas yang memiliki antrean permintaan nomor.
        if (! $letter instanceof OutgoingLetter && ! $letter instanceof TaskLetter) {
            return null;
        }

        $type = $letter instanceof TaskLetter
            ? LetterNumberRequest::TYPE_TASK
            : LetterNumberRequest::TYPE_OUTGOING;

        $foreignKey = $type === LetterNumberRequest::TYPE_TASK
            ? 'task_letter_id'
            : 'outgoing_letter_id';

        $requestId = $request->input('request_id');

        $letterRequest = null;

        if (filled($requestId)) {
            $letterRequest = LetterNumberRequest::query()
                ->with('user')
                ->whereKey((int) $requestId)
                ->where('letter_type', $type)
                ->pending()
                ->first();
        }

        $letterRequest ??= LetterNumberRequest::query()
            ->with('user')
            ->where('letter_type', $type)
            ->pending()
            ->where('letter_prefix', $letter->letter_prefix)
            ->where('subject', $letter->subject)
            ->whereDate('letter_date', $letter->letter_date)
            ->where('kode_bidang', $letter->kode_bidang)
            ->orderBy('id')
            ->first();

        if ($letterRequest === null) {
            return null;
        }

        $notice = app(WhatsappNotifier::class)->notifyLetterNumberFulfilled($letterRequest, $letter);

        $letterRequest->forceFill([
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            $foreignKey => $letter->getKey(),
            'fulfilled_at' => now(),
            'fulfilled_by' => $admin->id,
            'fulfilled_notify_status' => ($notice['ok'] ?? false) ? 'sent' : 'failed',
            'fulfilled_notify_message' => $notice['message'] ?? null,
        ])->save();

        $message = "Permintaan nomor dari {$letterRequest->bidang_name} ditandai terpenuhi.";

        if (filled($notice['message'] ?? null)) {
            $message .= ' '.$notice['message'];
        }

        return $message;
    }

    /**
     * Perbarui surat bernomor. Nomor urut (tahun/bulan/kode/subkode) tetap.
     */
    protected function numberedUpdate(Request $request, Model $letter): JsonResponse
    {
        $letter->update(Arr::only($request->validated(), [
            'letter_prefix',
            'letter_number',
            'subject',
            'letter_date',
        ]));

        $label = $this->numberedLabel($letter::class);

        return response()->json([
            'message' => "{$label} {$letter->fullCode()} berhasil diperbarui.",
            'data' => $this->numberedLetterPayload($letter->fresh('user'), $this->numberedModule($letter::class), $request->user()),
        ]);
    }

    /**
     * Hapus surat bernomor. Administrator dan pembuat surat saja.
     */
    protected function numberedDestroy(Request $request, Model $letter): JsonResponse
    {
        abort_unless($letter->canBeManagedBy($request->user()), 403, 'Anda tidak berhak menghapus surat ini.');

        $code = $letter->fullCode();
        $label = $this->numberedLabel($letter::class);

        $removedRequests = DB::transaction(function () use ($letter): int {
            $foreignKey = match (true) {
                $letter instanceof OutgoingLetter => 'outgoing_letter_id',
                $letter instanceof TaskLetter => 'task_letter_id',
                default => null,
            };

            $removed = $foreignKey === null
                ? 0
                : LetterNumberRequest::query()->where($foreignKey, $letter->getKey())->delete();

            $letter->delete();

            return $removed;
        });

        $message = "{$label} {$code} berhasil dihapus.";

        if ($removedRequests > 0) {
            $message .= " {$removedRequests} riwayat permintaan nomor surat terkait juga dihapus.";
        }

        return response()->json([
            'message' => $message,
            'filters' => $this->numberedFilters($request, $letter::class),
        ]);
    }

    /**
     * Opsi isian & statistik untuk daftar/formulir surat bernomor.
     *
     * @param  class-string<Model>  $modelClass
     * @return array<string, mixed>
     */
    protected function numberedFilters(Request $request, string $modelClass): array
    {
        $user = $request->user();
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $currentYear = (int) now()->year;
        $currentMonth = (int) now()->month;

        $usedByYear = $modelClass::query()
            ->select(['year', 'code', 'sub_code'])
            ->get()
            ->groupBy('year')
            ->map(fn (Collection $rows): array => $rows
                ->map(fn (Model $row): string => $row->code.'-'.$row->sub_code)
                ->values()
                ->all())
            ->all();

        $monthCodes = [];
        foreach (array_keys($modelClass::MONTHS) as $month) {
            $monthCodes[(string) $month] = $modelClass::codesForMonth((int) $month);
        }

        $bidangUsers = collect();

        if ($user?->isAdmin()) {
            $bidangUsers = User::query()
                ->whereNotNull('kode_bidang')
                ->where('kode_bidang', '<>', '')
                ->orderBy('name')
                ->get(['id', 'name', 'alias', 'kode_bidang'])
                ->map(fn (User $bidang): array => [
                    'id' => $bidang->id,
                    'name' => $bidang->name,
                    'alias' => $bidang->alias,
                    'label' => $bidang->bidangLabel(),
                    'kode_bidang' => $bidang->kode_bidang,
                ])
                ->values();
        }

        return [
            'q' => $search,
            'per_page' => 10,
            'total' => $modelClass::query()->count(),
            'tahun' => $currentYear,
            'total_tahun_ini' => $modelClass::query()->where('year', $currentYear)->count(),
            'years' => collect(range($currentYear + 1, $currentYear - 5))->values()->all(),
            'months' => collect($modelClass::MONTHS)
                ->map(fn (string $label, int $month): array => [
                    'value' => $month,
                    'label' => $label,
                ])
                ->values()
                ->all(),
            'codes' => $modelClass::allCodes(),
            'sub_codes' => $modelClass::allSubCodes(),
            'month_codes' => $monthCodes,
            'used_by_year' => $usedByYear,
            'bidang_users' => $bidangUsers,
            'can_manage' => $user?->canManageNumberedLetters() ?? false,
            'can_select_bidang' => (bool) $user?->isAdmin(),
            'current_user' => $user === null ? null : [
                'id' => $user->id,
                'name' => $user->name,
                'alias' => $user->alias,
                'bidang_label' => $user->bidangLabel(),
                'kode_bidang' => $user->kode_bidang,
                'is_admin' => $user->isAdmin(),
            ],
            'defaults' => [
                'year' => $currentYear,
                'month' => $currentMonth,
                'code' => $modelClass::codesForMonth($currentMonth)[0] ?? '00',
                'sub_code' => '01',
                'letter_prefix' => '',
                'bidang_user_id' => null,
            ],
        ];
    }

    /**
     * Label modul untuk pesan respons.
     *
     * @param  class-string<Model>  $modelClass
     */
    protected function numberedLabel(string $modelClass): string
    {
        return match ($modelClass) {
            OutgoingLetter::class => 'Surat keluar',
            TaskLetter::class => 'Surat tugas',
            SkKadisLetter::class => 'SK Kadis',
            default => 'Surat',
        };
    }

    /**
     * Kunci modul untuk payload surat bernomor.
     *
     * @param  class-string<Model>  $modelClass
     */
    protected function numberedModule(string $modelClass): string
    {
        return match ($modelClass) {
            OutgoingLetter::class => 'surat-keluar',
            TaskLetter::class => 'surat-tugas',
            SkKadisLetter::class => 'sk-kadis',
            default => 'surat',
        };
    }
}
