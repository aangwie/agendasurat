<?php

namespace App\Http\Controllers;

use App\Http\Requests\AgendaRequest;
use App\Models\Agenda;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class AgendaController extends Controller
{
    /**
     * Pilihan jumlah baris per halaman (slice data), terkecil 10.
     *
     * @var list<int>
     */
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    private const DEFAULT_PER_PAGE = 10;

    /**
     * Tampilkan datatable agenda kegiatan.
     */
    public function index(Request $request): View|Response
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

        $data = [
            'agendas' => $agendas,
            'search' => $search,
            'perPage' => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'totalAgendas' => Agenda::query()->count(),
            'upcomingAgendas' => Agenda::query()->whereDate('date', '>=', today())->count(),
            'openForm' => session('open_form'),
            'openFormId' => session('open_form_id'),
        ];

        if ($request->ajax()) {
            return response()->view('agenda._results', $data);
        }

        return view('agenda.index', $data);
    }

    /**
     * Simpan agenda baru.
     */
    public function store(AgendaRequest $request): RedirectResponse
    {
        $agenda = Agenda::create($this->attributes($request->validated()));

        return redirect()
            ->route('agenda.index')
            ->with('status', 'Agenda tanggal '.$agenda->date?->locale('id')->translatedFormat('j F Y').' berhasil ditambahkan.');
    }

    /**
     * Perbarui agenda.
     */
    public function update(AgendaRequest $request, Agenda $agenda): RedirectResponse
    {
        $agenda->update($this->attributes($request->validated()));

        return redirect()
            ->route('agenda.index')
            ->with('status', 'Agenda tanggal '.$agenda->date?->locale('id')->translatedFormat('j F Y').' berhasil diperbarui.');
    }

    /**
     * Bersihkan atribut yang tidak relevan dengan jenis pinjaman.
     *
     * Tujuan hanya dipakai untuk kendaraan; keterangan hanya dipakai saat
     * memilih kendaraan "Lainnya". Untuk ruangan "Lainnya", nama tempat diisi
     * langsung pada kolom `place`.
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

        // Rentang jam hanya untuk peminjaman ruangan.
        if ($jenis !== 'ruangan') {
            $data['jam_mulai'] = null;
            $data['jam_selesai'] = null;
        }

        return $data;
    }

    /**
     * Data pemakaian tempat/kendaraan pada tanggal tertentu.
     *
     * Dipakai formulir agenda untuk menonaktifkan pilihan yang sudah dipinjam:
     * - kendaraan: seluruh hari terpakai;
     * - ruangan: hanya rentang jam yang beririsan.
     */
    public function ketersediaan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'jenis' => ['required', Rule::in(['ruangan', 'kendaraan'])],
            'kecuali' => ['nullable', 'integer'],
        ], [], [
            'tanggal' => 'tanggal',
            'jenis' => 'jenis pinjaman',
            'kecuali' => 'agenda',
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
     * Hapus agenda.
     */
    public function destroy(Agenda $agenda): RedirectResponse
    {
        $date = $agenda->date?->locale('id')->translatedFormat('j F Y');

        $agenda->delete();

        return redirect()
            ->route('agenda.index')
            ->with('status', 'Agenda tanggal '.$date.' berhasil dihapus.');
    }
}
