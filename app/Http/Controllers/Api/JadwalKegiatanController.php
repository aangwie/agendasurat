<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Models\JadwalKegiatan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JadwalKegiatanController extends Controller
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
     * Daftar jadwal kegiatan beserta pegawai peserta.
     */
    public function index(Request $request): JsonResponse
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $jadwals = JadwalKegiatan::query()
            ->with(['pegawais.user', 'user'])
            ->withCount('pegawais')
            ->search($search)
            ->orderByDesc('tanggal_kegiatan')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => collect($jadwals->items())
                ->map(fn (JadwalKegiatan $jadwal): array => $this->jadwalPayload($jadwal))
                ->all(),
            'meta' => $this->paginationMeta($jadwals),
            'filters' => [
                'q' => $search,
                'per_page' => $perPage,
                'total' => JadwalKegiatan::query()->count(),
                'upcoming' => JadwalKegiatan::query()->whereDate('tanggal_kegiatan', '>=', today())->count(),
            ],
        ]);
    }

    /**
     * Rincian satu jadwal kegiatan.
     */
    public function show(JadwalKegiatan $jadwal): JsonResponse
    {
        return response()->json([
            'data' => $this->jadwalPayload($jadwal),
        ]);
    }
}
