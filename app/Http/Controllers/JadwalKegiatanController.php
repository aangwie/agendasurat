<?php

namespace App\Http\Controllers;

use App\Http\Requests\JadwalKegiatanRequest;
use App\Models\JadwalKegiatan;
use App\Models\JadwalNotifikasi;
use App\Models\Pegawai;
use App\Services\JadwalNotifier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class JadwalKegiatanController extends Controller
{
    /**
     * Pilihan jumlah baris per halaman (slice data), terkecil 10.
     *
     * @var list<int>
     */
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    private const DEFAULT_PER_PAGE = 10;

    public function __construct(private readonly JadwalNotifier $notifier) {}

    /**
     * Tampilkan datatable jadwal kegiatan.
     */
    public function index(Request $request): View|Response
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $canManageJadwal = $request->user()?->isAdmin() === true;

        $jadwals = JadwalKegiatan::query()
            ->with(['pegawais.user', 'user'])
            ->withCount('pegawais')
            ->search($search)
            ->orderByDesc('tanggal_kegiatan')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $data = [
            'jadwals' => $jadwals,
            'search' => $search,
            'perPage' => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'totalJadwal' => JadwalKegiatan::query()->count(),
            'upcomingJadwal' => JadwalKegiatan::query()->whereDate('tanggal_kegiatan', '>=', today())->count(),
            'pendingNotifikasi' => $this->notifier->pendingCount(),
            'canManageJadwal' => $canManageJadwal,
            // Pilihan pegawai untuk multiselect (dengan pencarian).
            'pegawaiOptions' => $canManageJadwal
                ? Pegawai::query()->with('user')->orderBy('nama')->get()
                : collect(),
            'openForm' => session('open_form'),
            'openFormId' => session('open_form_id'),
        ];

        // Permintaan AJAX (datatable) hanya mengembalikan partial tabel.
        if ($request->ajax()) {
            return response()->view('jadwal._results', $data);
        }

        return view('jadwal.index', $data);
    }

    /**
     * Simpan jadwal kegiatan baru beserta rencana & notifikasi langsung.
     */
    public function store(JadwalKegiatanRequest $request): RedirectResponse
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

        // Rencanakan notifikasi (langsung & pengingat H-1) lalu kirim yang langsung.
        $this->notifier->plan($jadwal);
        $immediate = $this->notifier->sendImmediately($jadwal);

        $message = "Jadwal kegiatan \"{$jadwal->acara}\" tanggal {$jadwal->tanggalLabel()} berhasil ditambahkan.";

        if (($immediate['sent'] ?? 0) > 0 || ($immediate['failed'] ?? 0) > 0 || ($immediate['skipped'] ?? 0) > 0) {
            $message .= ' '.$immediate['message'];
        }

        return redirect()
            ->route('jadwal-kegiatan.index')
            ->with('status', $message);
    }

    /**
     * Perbarui jadwal kegiatan (rencana pending disusun ulang).
     */
    public function update(JadwalKegiatanRequest $request, JadwalKegiatan $jadwal): RedirectResponse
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

        return redirect()
            ->route('jadwal-kegiatan.index')
            ->with('status', "Jadwal kegiatan \"{$jadwal->acara}\" berhasil diperbarui.");
    }

    /**
     * Hapus jadwal kegiatan beserta rencana notifikasinya.
     */
    public function destroy(Request $request, JadwalKegiatan $jadwal): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin() === true, 403);

        $acara = $jadwal->acara;

        $jadwal->delete();

        return redirect()
            ->route('jadwal-kegiatan.index')
            ->with('status', "Jadwal kegiatan \"{$acara}\" berhasil dihapus.");
    }
}
