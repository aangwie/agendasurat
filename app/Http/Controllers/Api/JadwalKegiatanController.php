<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Http\Requests\JadwalKegiatanRequest;
use App\Models\JadwalKegiatan;
use App\Models\Pegawai;
use App\Services\JadwalNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    public function __construct(private readonly JadwalNotifier $notifier) {}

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
     * Opsi formulir jadwal: daftar pegawai peserta.
     */
    public function meta(): JsonResponse
    {
        return response()->json([
            'pegawais' => Pegawai::query()
                ->with('user')
                ->orderBy('nama')
                ->get()
                ->map(fn (Pegawai $pegawai): array => $this->pegawaiPayload($pegawai))
                ->values()
                ->all(),
            'notify_enabled' => $this->notifier->enabled(),
            'pending_notifikasi' => $this->notifier->pendingCount(),
            'total' => JadwalKegiatan::query()->count(),
            'upcoming' => JadwalKegiatan::query()->whereDate('tanggal_kegiatan', '>=', today())->count(),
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

    /**
     * Simpan jadwal kegiatan baru beserta rencana & notifikasi langsung.
     */
    public function store(JadwalKegiatanRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $jadwal = DB::transaction(function () use ($request, $validated): JadwalKegiatan {
            $jadwal = JadwalKegiatan::create([
                'user_id' => $request->user()->id,
                'acara' => $validated['acara'],
                'tanggal_kegiatan' => $validated['tanggal_kegiatan'],
                'jam' => $validated['jam'] ?? null,
                'tempat' => $validated['tempat'],
            ]);

            $jadwal->pegawais()->sync($validated['pegawai_ids']);

            return $jadwal;
        });

        $this->notifier->plan($jadwal);
        $immediate = $this->notifier->sendImmediately($jadwal);

        $message = "Jadwal kegiatan \"{$jadwal->acara}\" tanggal {$jadwal->tanggalLabel()} berhasil ditambahkan.";

        if (($immediate['sent'] ?? 0) > 0 || ($immediate['failed'] ?? 0) > 0 || ($immediate['skipped'] ?? 0) > 0) {
            $message .= ' '.$immediate['message'];
        }

        return response()->json([
            'message' => $message,
            'notice' => $immediate,
            'data' => $this->jadwalPayload($jadwal->fresh(['pegawais.user', 'user'])),
        ], 201);
    }

    /**
     * Perbarui jadwal kegiatan (rencana pending disusun ulang).
     */
    public function update(JadwalKegiatanRequest $request, JadwalKegiatan $jadwal): JsonResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($jadwal, $validated): void {
            $jadwal->update([
                'acara' => $validated['acara'],
                'tanggal_kegiatan' => $validated['tanggal_kegiatan'],
                'jam' => $validated['jam'] ?? null,
                'tempat' => $validated['tempat'],
            ]);

            $jadwal->pegawais()->sync($validated['pegawai_ids']);
        });

        $this->notifier->plan($jadwal->fresh(['pegawais']));

        return response()->json([
            'message' => "Jadwal kegiatan \"{$jadwal->acara}\" berhasil diperbarui.",
            'data' => $this->jadwalPayload($jadwal->fresh(['pegawais.user', 'user'])),
        ]);
    }

    /**
     * Hapus jadwal kegiatan beserta rencana notifikasinya.
     */
    public function destroy(Request $request, JadwalKegiatan $jadwal): JsonResponse
    {
        abort_unless($request->user()?->isAdmin() === true, 403);

        $acara = $jadwal->acara;

        $jadwal->delete();

        return response()->json([
            'message' => "Jadwal kegiatan \"{$acara}\" berhasil dihapus.",
        ]);
    }
}
