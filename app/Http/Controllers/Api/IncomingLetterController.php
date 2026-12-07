<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Http\Requests\IncomingLetterRequest;
use App\Models\IncomingLetter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
}
