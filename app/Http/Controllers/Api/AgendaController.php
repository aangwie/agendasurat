<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Http\Requests\AgendaRequest;
use App\Models\Agenda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AgendaController extends Controller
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
     * Daftar agenda kegiatan / peminjaman.
     */
    public function index(Request $request): JsonResponse
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $agendas = Agenda::query()
            ->search($search)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => collect($agendas->items())
                ->map(fn (Agenda $agenda): array => $this->agendaPayload($agenda))
                ->all(),
            'meta' => $this->paginationMeta($agendas),
            'filters' => [
                'q' => $search,
                'per_page' => $perPage,
                'total' => Agenda::query()->count(),
                'upcoming' => Agenda::query()->whereDate('date', '>=', today())->count(),
            ],
        ]);
    }

    /**
     * Rincian satu agenda.
     */
    public function show(Agenda $agenda): JsonResponse
    {
        return response()->json([
            'data' => $this->agendaPayload($agenda),
        ]);
    }

    /**
     * Pemakaian tempat/kendaraan pada tanggal tertentu.
     */
    public function ketersediaan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'jenis' => ['required', Rule::in(['ruangan', 'kendaraan'])],
            'kecuali' => ['nullable', 'integer'],
        ], [
            'tanggal.required' => 'Tanggal wajib diisi.',
            'tanggal.date' => 'Tanggal tidak valid.',
            'jenis.required' => 'Jenis pinjaman wajib dipilih.',
            'jenis.in' => 'Jenis pinjaman tidak valid.',
        ], [
            'tanggal' => 'tanggal',
            'jenis' => 'jenis pinjaman',
        ]);

        $pemakaian = Agenda::pemakaian(
            (string) $data['tanggal'],
            (string) $data['jenis'],
            isset($data['kecuali']) ? (int) $data['kecuali'] : null,
        );

        return response()->json([
            'tanggal' => (string) $data['tanggal'],
            'jenis' => (string) $data['jenis'],
            'bookings' => $pemakaian->values(),
        ]);
    }

    /**
     * Simpan agenda baru.
     */
    public function store(AgendaRequest $request): JsonResponse
    {
        $agenda = Agenda::create($this->attributes($request->validated()));

        return response()->json([
            'message' => 'Agenda tanggal '.$agenda->date?->locale('id')->translatedFormat('j F Y').' berhasil ditambahkan.',
            'data' => $this->agendaPayload($agenda),
        ], 201);
    }

    /**
     * Perbarui agenda.
     */
    public function update(AgendaRequest $request, Agenda $agenda): JsonResponse
    {
        $agenda->update($this->attributes($request->validated()));

        return response()->json([
            'message' => 'Agenda tanggal '.$agenda->date?->locale('id')->translatedFormat('j F Y').' berhasil diperbarui.',
            'data' => $this->agendaPayload($agenda),
        ]);
    }

    /**
     * Hapus agenda.
     */
    public function destroy(Agenda $agenda): JsonResponse
    {
        $date = $agenda->date?->locale('id')->translatedFormat('j F Y');

        $agenda->delete();

        return response()->json([
            'message' => 'Agenda tanggal '.$date.' berhasil dihapus.',
        ]);
    }

    /**
     * Bersihkan atribut yang tidak relevan dengan jenis pinjaman
     * (aturan sama dengan AgendaController versi web).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $jenis = $data['jenis_pinjaman'] ?? null;
        $place = (string) ($data['place'] ?? '');

        if ($jenis !== 'kendaraan') {
            $data['tujuan'] = null;
            $data['status'] = null;
        }

        if ($jenis !== 'kendaraan' || $place !== Agenda::OPSI_LAINNYA) {
            $data['keterangan'] = null;
        }

        if ($jenis !== 'ruangan') {
            $data['jam_mulai'] = null;
            $data['jam_selesai'] = null;
        }

        return $data;
    }
}
