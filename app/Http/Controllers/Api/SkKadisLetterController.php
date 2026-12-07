<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Models\SkKadisLetter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SkKadisLetterController extends Controller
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
     * Daftar SK Kadis.
     */
    public function index(Request $request): JsonResponse
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $letters = SkKadisLetter::query()
            ->with('user')
            ->search($search)
            ->orderByDesc('year')
            ->orderByDesc('code')
            ->orderByDesc('sub_code')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $user = $request->user();

        return response()->json([
            'data' => collect($letters->items())
                ->map(fn (SkKadisLetter $letter): array => $this->numberedLetterPayload($letter, 'sk-kadis', $user))
                ->all(),
            'meta' => $this->paginationMeta($letters),
            'filters' => [
                'q' => $search,
                'per_page' => $perPage,
                'total' => SkKadisLetter::query()->count(),
                'tahun' => (int) now()->year,
                'total_tahun_ini' => SkKadisLetter::query()->where('year', now()->year)->count(),
            ],
        ]);
    }

    /**
     * Rincian satu SK Kadis.
     */
    public function show(Request $request, SkKadisLetter $skKadisLetter): JsonResponse
    {
        $skKadisLetter->load('user');

        return response()->json([
            'data' => $this->numberedLetterPayload($skKadisLetter, 'sk-kadis', $request->user()),
        ]);
    }
}
