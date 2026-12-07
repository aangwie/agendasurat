<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LetterClassification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClassificationController extends Controller
{
    /**
     * Pilihan jumlah baris per halaman.
     *
     * @var list<int>
     */
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    private const DEFAULT_PER_PAGE = 25;

    /**
     * Klasifikasi surat (Permendagri 83/2022) dalam urutan dokumen.
     */
    public function index(Request $request): JsonResponse
    {
        $scope = in_array($request->query('scope'), LetterClassification::SCOPES, true)
            ? (string) $request->query('scope')
            : LetterClassification::SCOPE_PEMDA;

        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $rows = $this->rows($scope, $search);
        $total = count($rows);

        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->query('page', 1)), $lastPage);

        return response()->json([
            'data' => array_slice($rows, ($page - 1) * $perPage, $perPage),
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
                'from' => $total === 0 ? null : (($page - 1) * $perPage) + 1,
                'to' => $total === 0 ? null : min($total, $page * $perPage),
            ],
            'filters' => [
                'scope' => $scope,
                'scope_label' => LetterClassification::SCOPE_LABELS[$scope] ?? $scope,
                'q' => $search,
                'per_page' => $perPage,
                'counts' => $this->counts(),
            ],
        ]);
    }

    /**
     * Baris klasifikasi berurutan; saat mencari, induk dari baris yang cocok
     * tetap disertakan agar hierarki tetap terbaca.
     *
     * @return list<array{code: string, name: string, level: int, level_label: string, parent: ?string, matched: bool}>
     */
    private function rows(string $scope, string $search): array
    {
        $nodes = LetterClassification::query()
            ->forScope($scope)
            ->inDocumentOrder()
            ->get(['id', 'code', 'name', 'parent_id', 'level']);

        $codeById = $nodes->pluck('code', 'id');
        $nodeByCode = $nodes->keyBy('code');

        $included = [];
        $matched = [];

        if ($search === '') {
            foreach ($nodes as $node) {
                $included[$node->code] = true;
            }
        } else {
            $needle = mb_strtolower($search);

            foreach ($nodes as $node) {
                if (! str_contains(mb_strtolower($node->code), $needle)
                    && ! str_contains(mb_strtolower($node->name), $needle)) {
                    continue;
                }

                $matched[$node->code] = true;

                $cursor = $node;
                $guard = 0;

                while ($cursor !== null && $guard < 10) {
                    $included[$cursor->code] = true;
                    $cursor = $cursor->parent_id !== null
                        ? $nodeByCode[$codeById[$cursor->parent_id] ?? ''] ?? null
                        : null;
                    $guard++;
                }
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
                'level' => (int) $node->level,
                'level_label' => $node->levelLabel(),
                'parent' => $node->parent_id !== null ? ($codeById[$node->parent_id] ?? null) : null,
                'matched' => $search === '' || isset($matched[$node->code]),
            ];
        }

        return $rows;
    }

    /**
     * Jumlah baris per scope (badge tab).
     *
     * @return array<string, int>
     */
    private function counts(): array
    {
        $counts = LetterClassification::query()
            ->selectRaw('scope, count(*) as total')
            ->groupBy('scope')
            ->pluck('total', 'scope')
            ->all();

        $result = [];

        foreach (LetterClassification::SCOPES as $scope) {
            $result[$scope] = (int) ($counts[$scope] ?? 0);
        }

        return $result;
    }
}
