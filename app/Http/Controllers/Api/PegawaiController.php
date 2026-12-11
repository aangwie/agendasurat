<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Http\Requests\PegawaiRequest;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class PegawaiController extends Controller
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
     * Daftar pegawai beserta bidang (dari akun pengguna).
     */
    public function index(Request $request): JsonResponse
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $pegawais = Pegawai::query()
            ->with('user')
            ->search($search)
            ->orderBy('nama')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => collect($pegawais->items())
                ->map(fn (Pegawai $pegawai): array => $this->pegawaiPayload($pegawai))
                ->all(),
            'meta' => $this->paginationMeta($pegawais),
            'filters' => [
                'q' => $search,
                'per_page' => $perPage,
                'total' => Pegawai::query()->count(),
                'with_phone' => Pegawai::query()->whereNotNull('nomor_hp')->where('nomor_hp', '<>', '')->count(),
                'bidang_options' => $this->bidangOptions(),
            ],
        ]);
    }

    /**
     * Opsi formulir pegawai (bidang dari data pengguna).
     */
    public function meta(): JsonResponse
    {
        return response()->json([
            'bidang_options' => $this->bidangOptions(),
            'total' => Pegawai::query()->count(),
        ]);
    }

    /**
     * Simpan pegawai baru.
     */
    public function store(PegawaiRequest $request): JsonResponse
    {
        $pegawai = Pegawai::create($request->validated());

        return response()->json([
            'message' => "Pegawai {$pegawai->nama} berhasil ditambahkan.",
            'data' => $this->pegawaiPayload($pegawai->fresh('user')),
        ], 201);
    }

    /**
     * Perbarui data pegawai.
     */
    public function update(PegawaiRequest $request, Pegawai $pegawai): JsonResponse
    {
        $pegawai->update($request->validated());

        return response()->json([
            'message' => "Pegawai {$pegawai->nama} berhasil diperbarui.",
            'data' => $this->pegawaiPayload($pegawai->fresh('user')),
        ]);
    }

    /**
     * Hapus pegawai.
     */
    public function destroy(Pegawai $pegawai): JsonResponse
    {
        $nama = $pegawai->nama;

        $pegawai->delete();

        return response()->json([
            'message' => "Pegawai {$nama} berhasil dihapus.",
        ]);
    }

    /**
     * Akun bidang yang dapat dipilih sebagai unit pegawai.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function bidangOptions(): Collection
    {
        return User::query()
            ->orderBy('name')
            ->get(['id', 'name', 'alias', 'kode_bidang'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'alias' => $user->alias,
                'kode_bidang' => $user->kode_bidang,
                'label' => $user->bidangLabel(),
            ])
            ->values();
    }
}
