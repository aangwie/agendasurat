<?php

namespace App\Http\Controllers;

use App\Http\Requests\AgendaRequest;
use App\Models\Agenda;
use App\Models\AgendaView;
use App\Services\WhatsappNotifier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class AgendaController extends Controller
{
    public function __construct(private readonly WhatsappNotifier $notifier) {}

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

        $user = $request->user();

        // Membuka menu Agenda dianggap sudah melihat seluruh notifikasi
        // (permintaan baru bagi admin, tanggapan baru bagi akun bidang).
        AgendaView::markSeen($user);

        $baseQuery = Agenda::query()->visibleTo($user);

        $agendas = (clone $baseQuery)
            ->with(['requester', 'reviewer'])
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
            'totalAgendas' => (clone $baseQuery)->count(),
            'upcomingAgendas' => (clone $baseQuery)->whereDate('date', '>=', today())->count(),
            'pendingAgendas' => Agenda::query()->pendingApproval()->count(),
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
     *
     * Administrator langsung membuat agenda yang disetujui. Akun bidang hanya
     * mengajukan permintaan; administrator menerima notifikasi WhatsApp dan
     * memutuskan lewat menu Agenda.
     */
    public function store(AgendaRequest $request): RedirectResponse
    {
        $user = $request->user();
        $isAdmin = $user->isAdmin();

        $attributes = $this->attributes($request->validated());
        $attributes['approval_status'] = $isAdmin
            ? Agenda::APPROVAL_APPROVED
            : Agenda::APPROVAL_PENDING;
        $attributes['requested_by'] = $isAdmin ? null : $user->id;

        // Permintaan yang belum disetujui belum dianggap sedang dipinjam.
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

        return redirect()
            ->route('agenda.index')
            ->with('status', $message);
    }

    /**
     * Perbarui agenda.
     */
    public function update(AgendaRequest $request, Agenda $agenda): RedirectResponse
    {
        $user = $request->user();

        abort_unless($agenda->canBeEditedBy($user), 403);

        $attributes = $this->attributes($request->validated());

        // Permintaan yang masih menunggu tetap menunggu setelah diubah; status
        // kendaraan baru ditentukan saat administrator menyetujui.
        if ($agenda->isPending()) {
            $attributes['status'] = null;
            $attributes['tanggal_kembali'] = null;
        }

        $agenda->update($attributes);

        return redirect()
            ->route('agenda.index')
            ->with('status', 'Agenda tanggal '.$agenda->date?->locale('id')->translatedFormat('j F Y').' berhasil diperbarui.');
    }

    /**
     * Setujui permintaan peminjaman (khusus administrator).
     */
    public function approve(Request $request, Agenda $agenda): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin() === true, 403);
        abort_unless($agenda->isPending(), 404);

        $agenda->forceFill([
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => null,
            // Kendaraan langsung dianggap dipinjam sampai ditandai kembali.
            'status' => $agenda->jenis_pinjaman === 'kendaraan'
                ? Agenda::STATUS_DIPINJAM
                : null,
        ])->save();

        $notice = $this->notifier->notifyAgendaReviewed($agenda, true);
        $message = 'Permintaan peminjaman '.$agenda->place.' disetujui.';

        if (filled($notice['message'] ?? null)) {
            $message .= ' '.$notice['message'];
        }

        return redirect()
            ->route('agenda.index')
            ->with('status', $message);
    }

    /**
     * Tolak permintaan peminjaman (khusus administrator).
     */
    public function reject(Request $request, Agenda $agenda): RedirectResponse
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

        return redirect()
            ->route('agenda.index')
            ->with('status', $message);
    }

    /**
     * Tandai kendaraan sudah kembali (status dipinjam -> tersedia) beserta
     * tanggal kembalinya (khusus administrator).
     */
    public function markReturned(Request $request, Agenda $agenda): RedirectResponse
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

        return redirect()
            ->route('agenda.index')
            ->with('status', 'Kendaraan '.$agenda->place.' ditandai tersedia per '
                .$agenda->tanggalKembaliLabel().'.');
    }

    /**
     * Batalkan konfirmasi kendaraan kembali (tersedia -> dipinjam) bila
     * administrator salah menandai pengembalian (khusus administrator).
     */
    public function cancelReturn(Request $request, Agenda $agenda): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin() === true, 403);
        abort_unless($agenda->canBeReturnCancelledBy($request->user()), 404);

        $agenda->forceFill([
            'status' => Agenda::STATUS_DIPINJAM,
            'tanggal_kembali' => null,
        ])->save();

        return redirect()
            ->route('agenda.index')
            ->with('status', 'Konfirmasi pengembalian kendaraan '.$agenda->place
                .' dibatalkan. Kendaraan kembali berstatus dipinjam.');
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
            $data['tanggal_kembali'] = null;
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
    public function destroy(Request $request, Agenda $agenda): RedirectResponse
    {
        abort_unless($agenda->canBeDeletedBy($request->user()), 403);

        $date = $agenda->date?->locale('id')->translatedFormat('j F Y');

        $agenda->delete();

        return redirect()
            ->route('agenda.index')
            ->with('status', 'Agenda tanggal '.$date.' berhasil dihapus.');
    }
}
