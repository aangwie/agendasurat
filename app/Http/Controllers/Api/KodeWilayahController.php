<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KodeWilayah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class KodeWilayahController extends Controller
{
    /**
     * Pilihan jumlah baris per halaman.
     *
     * @var list<int>
     */
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    private const DEFAULT_PER_PAGE = 10;

    /**
     * Daftar hierarki Kode Wilayah Kearsipan (Perbup Pacitan 87/2016).
     */
    public function index(Request $request): JsonResponse
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $rows = $this->rows($search);
        $total = count($rows);

        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->query('page', 1)), $lastPage);

        $paginator = new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage),
            $total,
            $perPage,
            $page,
        );

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (array $row): array => [
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'level' => $row['level'],
                    'level_label' => KodeWilayah::LEVEL_LABELS[$row['level']] ?? 'Kode Wilayah',
                    'level_short_label' => KodeWilayah::LEVEL_SHORT_LABELS[$row['level']] ?? 'Kode',
                    'parent' => $row['parent'],
                    'matched' => $row['matched'],
                ])
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'filters' => [
                'q' => $search,
                'per_page' => $perPage,
                'total_all' => KodeWilayah::query()->count(),
                'kecamatan_count' => KodeWilayah::query()
                    ->where('level', 3)
                    ->where('code', 'like', '408.6%')
                    ->count(),
            ],
        ]);
    }

    /**
     * Susun baris berurutan; saat mencari, induk dari baris yang cocok
     * tetap disertakan agar konteks hierarki terlihat.
     *
     * @return list<array{code: string, name: string, level: int, parent: ?string, matched: bool}>
     */
    private function rows(string $search): array
    {
        $nodes = KodeWilayah::query()
            ->inDocumentOrder()
            ->get(['id', 'code', 'name', 'parent_id', 'level']);

        $codeById = $nodes->pluck('code', 'id');
        $nodeByCode = $nodes->keyBy('code');

        if ($search === '') {
            return $nodes->map(fn (KodeWilayah $node): array => [
                'code' => $node->code,
                'name' => $node->name,
                'level' => $node->level,
                'parent' => $node->parent_id !== null ? ($codeById[$node->parent_id] ?? null) : null,
                'matched' => true,
            ])->values()->all();
        }

        $needle = mb_strtolower($search);
        $matched = [];

        foreach ($nodes as $node) {
            if (str_contains(mb_strtolower($node->code), $needle)
                || str_contains(mb_strtolower($node->name), $needle)) {
                $matched[$node->code] = true;
            }
        }

        $included = [];

        foreach (array_keys($matched) as $code) {
            $cursor = $nodeByCode[$code] ?? null;
            $guard = 0;

            while ($cursor !== null && $guard < 10) {
                $included[$cursor->code] = true;
                $cursor = $cursor->parent_id !== null
                    ? ($nodeByCode[$codeById[$cursor->parent_id] ?? ''] ?? null)
                    : null;
                $guard++;
            }
        }

        $rows = [];

        foreach ($nodes as $node) {
            if (! isset($included[$node->code])) {
                continue;
            }

            $rows[] = [
                'code' => $node->code,
                'name' => $node->name,
                'level' => $node->level,
                'parent' => $node->parent_id !== null ? ($codeById[$node->parent_id] ?? null) : null,
                'matched' => isset($matched[$node->code]),
            ];
        }

        return $rows;
    }
}
