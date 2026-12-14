<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Http\Requests\AgendaRequest;
use App\Models\Agenda;
use App\Models\AgendaView;
use App\Services\WhatsappNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AgendaController extends Controller
{
    use PresentsApiData;

    public function __construct(private readonly WhatsappNotifier $notifier) {}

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

        $user = $request->user();
        $baseQuery = Agenda::query()->visibleTo($user);

        $agendas = (clone $baseQuery)
            ->with(['requester', 'reviewer'])
            ->search($search)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => collect($agendas->items())
                ->map(fn (Agenda $agenda): array => $this->agendaPayload($agenda, $user))
                ->all(),
            'meta' => $this->paginationMeta($agendas),
            'filters' => [
                'q' => $search,
                'per_page' => $perPage,
                'total' => (clone $baseQuery)->count(),
                'upcoming' => (clone $baseQuery)->whereDate('date', '>=', today())->count(),
            ],
        ]);
    }

    /**
     * Rincian satu agenda.
     */
    public function show(Request $request, Agenda $agenda): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user?->isAdmin()
                || $agenda->isApproved()
                || $agenda->isOwnedBy($user),
            403,
        );

        return response()->json([
            'data' => $this->agendaPayload($agenda->load(['requester', 'reviewer']), $user),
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
     * Simpan agenda baru (admin langsung disetujui, akun bidang mengajukan).
     */
    public function store(AgendaRequest $request): JsonResponse
    {
        $user = $request->user();
        $isAdmin = $user->isAdmin();

        $attributes = $this->attributes($request->validated());
        $attributes['approval_status'] = $isAdmin
            ? Agenda::APPROVAL_APPROVED
            : Agenda::APPROVAL_PENDING;
        $attributes['requested_by'] = $isAdmin ? null : $user->id;

        if (! $isAdmin) {
            $attributes['status'] = null;
            $attributes['tanggal_kembali'] = null;
        }

        $agenda = Agenda::create($attributes);

        $message = $isAdmin
            ? 'Agenda tanggal '.$agenda->date?->locale('id')->translatedFormat('j F Y').' berhasil ditambahkan.'
            : 'Permintaan peminjaman tanggal '.$agenda->date?->locale('id')->translatedFormat('j F Y')
                .' terkirim. Administrator akan menyetujuinya.';

        if (! $isAdmin) {
            $notice = $this->notifier->notifyAgendaRequest($agenda);

            if (filled($notice['message'] ?? null)) {
                $message .= ' '.$notice['message'];
            }
        }

        return response()->json([
            'message' => $message,
            'data' => $this->agendaPayload($agenda->fresh(['requester', 'reviewer']), $user),
        ], 201);
    }

    /**
     * Perbarui agenda.
     */
    public function update(AgendaRequest $request, Agenda $agenda): JsonResponse
    {
        $user = $request->user();

        abort_unless($agenda->canBeEditedBy($user), 403);

        $attributes = $this->attributes($request->validated());

        if ($agenda->isPending()) {
            $attributes['status'] = null;
            $attributes['tanggal_kembali'] = null;
        }

        $agenda->update($attributes);

        return response()->json([
            'message' => 'Agenda tanggal '.$agenda->date?->locale('id')->translatedFormat('j F Y').' berhasil diperbarui.',
            'data' => $this->agendaPayload($agenda->fresh(['requester', 'reviewer']), $user),
        ]);
    }

    /**
     * Hapus agenda.
     */
    public function destroy(Request $request, Agenda $agenda): JsonResponse
    {
        abort_unless($agenda->canBeDeletedBy($request->user()), 403);

        $date = $agenda->date?->locale('id')->translatedFormat('j F Y');

        $agenda->delete();

        return response()->json([
            'message' => 'Agenda tanggal '.$date.' berhasil dihapus.',
        ]);
    }

    /**
     * Setujui permintaan peminjaman (khusus administrator).
     */
    public function approve(Request $request, Agenda $agenda): JsonResponse
    {
        abort_unless($request->user()?->isAdmin() === true, 403);
        abort_unless($agenda->isPending(), 404);

        $agenda->forceFill([
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => null,
            'status' => $agenda->jenis_pinjaman === 'kendaraan'
                ? Agenda::STATUS_DIPINJAM
                : null,
        ])->save();

        $notice = $this->notifier->notifyAgendaReviewed($agenda, true);
        $message = 'Permintaan peminjaman '.$agenda->place.' disetujui.';

        if (filled($notice['message'] ?? null)) {
            $message .= ' '.$notice['message'];
        }

        return response()->json([
            'message' => $message,
            'data' => $this->agendaPayload($agenda->fresh(['requester', 'reviewer']), $request->user()),
        ]);
    }

    /**
     * Tolak permintaan peminjaman (khusus administrator).
     */
    public function reject(Request $request, Agenda $agenda): JsonResponse
    {
        abort_unless($request->user()?->isAdmin() === true, 403);
        abort_unless($agenda->isPending(), 404);

        $validated = $request->validate([
            'review_note' => ['nullable', 'string', 'max:255'],
        ], [], ['review_note' => 'alasan penolakan']);

        $agenda->forceFill([
            'approval_status' => Agenda::APPROVAL_REJECTED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $validated['review_note'] ?? null,
            'status' => null,
            'tanggal_kembali' => null,
        ])->save();

        $notice = $this->notifier->notifyAgendaReviewed($agenda, false);
        $message = 'Permintaan peminjaman '.$agenda->place.' ditolak.';

        if (filled($notice['message'] ?? null)) {
            $message .= ' '.$notice['message'];
        }

        return response()->json([
            'message' => $message,
            'data' => $this->agendaPayload($agenda->fresh(['requester', 'reviewer']), $request->user()),
        ]);
    }

    /**
     * Tandai kendaraan sudah kembali (dipinjam -> tersedia) (khusus admin).
     */
    public function markReturned(Request $request, Agenda $agenda): JsonResponse
    {
        abort_unless($request->user()?->isAdmin() === true, 403);
        abort_unless($agenda->jenis_pinjaman === 'kendaraan' && $agenda->status === Agenda::STATUS_DIPINJAM, 404);

        $validated = $request->validate([
            'tanggal_kembali' => ['required', 'date'],
        ], [
            'tanggal_kembali.required' => 'Tanggal kembali wajib diisi.',
            'tanggal_kembali.date' => 'Tanggal kembali tidak valid.',
        ], ['tanggal_kembali' => 'tanggal kembali']);

        $agenda->forceFill([
            'status' => Agenda::STATUS_TERSEDIA,
            'tanggal_kembali' => $validated['tanggal_kembali'],
        ])->save();

        return response()->json([
            'message' => 'Kendaraan '.$agenda->place.' ditandai tersedia per '.$agenda->tanggalKembaliLabel().'.',
            'data' => $this->agendaPayload($agenda->fresh(['requester', 'reviewer']), $request->user()),
        ]);
    }

    /**
     * Batalkan konfirmasi kendaraan kembali (tersedia -> dipinjam) bila
     * administrator salah menandai pengembalian (khusus administrator).
     */
    public function cancelReturn(Request $request, Agenda $agenda): JsonResponse
    {
        abort_unless($request->user()?->isAdmin() === true, 403);
        abort_unless($agenda->canBeReturnCancelledBy($request->user()), 404);

        $agenda->forceFill([
            'status' => Agenda::STATUS_DIPINJAM,
            'tanggal_kembali' => null,
        ])->save();

        return response()->json([
            'message' => 'Konfirmasi pengembalian kendaraan '.$agenda->place
                .' dibatalkan. Kendaraan kembali berstatus dipinjam.',
            'data' => $this->agendaPayload($agenda->fresh(['requester', 'reviewer']), $request->user()),
        ]);
    }

    /**
     * Notifikasi menu Agenda yang belum dilihat pengguna saat ini.
     *
     * Dipakai balon tab Agenda dan notifikasi lokal Android. Permintaan baru
     * dan tanggapan (disetujui/ditolak) sama-sama ditampilkan untuk semua peran.
     */
    public function notifications(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = Agenda::unseenFor($user);

        return response()->json([
            'count' => $items->count(),
            'items' => $items->map(fn (Agenda $agenda): array => [
                'id' => $agenda->id,
                'type' => match (true) {
                    $agenda->isPending() && $user?->isAdmin() => 'request',
                    $agenda->isPending() => 'submitted',
                    $agenda->isApproved() => 'approved',
                    default => 'rejected',
                },
                'approval_status' => $agenda->approval_status,
                'title' => match (true) {
                    $agenda->isPending() && $user?->isAdmin() => 'Permintaan Peminjaman Baru',
                    $agenda->isPending() => 'Permintaan Peminjaman Terkirim',
                    $agenda->isApproved() => 'Peminjaman Disetujui',
                    default => 'Peminjaman Ditolak',
                },
                'body' => match (true) {
                    $agenda->isPending() && $user?->isAdmin() => ($agenda->requester?->name ?? 'Bidang')
                        .': '.$agenda->place.' — '
                        .($agenda->date?->locale('id')->translatedFormat('j F Y') ?? '—'),
                    $agenda->isPending() => $agenda->place.' — '
                        .($agenda->date?->locale('id')->translatedFormat('j F Y') ?? '—')
                        .'. Menunggu persetujuan administrator.',
                    default => $agenda->place.' — '
                        .($agenda->date?->locale('id')->translatedFormat('j F Y') ?? '—')
                        .' oleh '.($agenda->reviewer?->name ?? 'administrator').'.',
                },
            ])->values()->all(),
        ]);
    }

    /**
     * Tandai notifikasi menu Agenda sudah dilihat (balon hilang).
     */
    public function markNotificationsSeen(Request $request): JsonResponse
    {
        AgendaView::markSeen($request->user());

        return response()->json([
            'message' => 'Notifikasi agenda ditandai sudah dilihat.',
            'count' => 0,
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
            $data['tanggal_kembali'] = null;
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
