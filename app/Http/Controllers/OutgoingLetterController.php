<?php

namespace App\Http\Controllers;

use App\Http\Requests\OutgoingLetterRequest;
use App\Models\LetterNumberRequest;
use App\Models\LetterNumberRequestView;
use App\Models\OutgoingLetter;
use App\Models\User;
use App\Services\WhatsappNotifier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class OutgoingLetterController extends Controller
{
    /**
     * Pilihan jumlah baris per halaman (slice data), terkecil 10.
     *
     * @var list<int>
     */
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    private const DEFAULT_PER_PAGE = 10;

    public function __construct(private readonly WhatsappNotifier $notifier) {}

    /**
     * Tampilkan datatable surat keluar.
     */
    public function index(Request $request): View|Response
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $user = $request->user();

        // Membuka halaman ini menandai menu sudah dilihat: balon notifikasi
        // sidebar hilang, dan daftar permintaan menyimpan penanda "Baru"
        // untuk nomor yang terbit sejak kunjungan sebelumnya.
        $unreadResponseIds = [];

        if (! $request->ajax()) {
            $previousSeenAt = LetterNumberRequestView::seenAt($user, LetterNumberRequest::TYPE_OUTGOING);

            if (! $user->isAdmin()) {
                $unreadResponseIds = LetterNumberRequest::newlyFulfilledIds(
                    $user,
                    LetterNumberRequest::TYPE_OUTGOING,
                    $previousSeenAt,
                );
            }

            LetterNumberRequestView::markSeen($user, LetterNumberRequest::TYPE_OUTGOING);
        }

        $letters = OutgoingLetter::query()
            ->with(['user', 'numberRequest'])
            ->search($search)
            ->orderByDesc('year')
            ->orderByDesc('code')
            ->orderByDesc('sub_code')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $openForm = session('open_form');
        $openFormId = session('open_form_id');
        $openLetter = null;

        if ($openForm === 'edit' && $openFormId) {
            $openLetter = OutgoingLetter::query()
                ->whereKey($openFormId)
                ->where(fn ($query) => $user->isAdmin()
                    ? $query
                    : $query->where('user_id', $user->id))
                ->first();
        }

        // Tombol "Tanggapi" pada permintaan nomor surat membuka formulir tambah
        // dengan nomor kode dan perihal dari permintaan yang dipilih.
        $responseRequest = null;

        if ($user->isAdmin() && $request->filled('request_id')) {
            $responseRequest = LetterNumberRequest::query()
                ->with('user')
                ->whereKey($request->integer('request_id'))
                ->where('letter_type', LetterNumberRequest::TYPE_OUTGOING)
                ->pending()
                ->first();

            if ($responseRequest !== null) {
                $openForm = 'create';
                $openFormId = null;
                $openLetter = null;
            }
        }

        $usedByYear = OutgoingLetter::query()
            ->select(['year', 'code', 'sub_code'])
            ->get()
            ->groupBy('year')
            ->map(fn ($rows) => $rows->map(fn (OutgoingLetter $row) => $row->code.'-'.$row->sub_code)->values());

        // Administrator memilih bidang pemilik surat dari akun bidang yang sudah
        // memiliki kode bidang. Pengguna biasa memakai bidang akunnya sendiri.
        $bidangOptions = $user->isAdmin()
            ? User::query()
                ->whereNotNull('kode_bidang')
                ->where('kode_bidang', '<>', '')
                ->orderBy('name')
                ->get(['id', 'name', 'kode_bidang'])
            : collect();

        $data = [
            'letters' => $letters,
            'search' => $search,
            'perPage' => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'totalLetters' => OutgoingLetter::query()->count(),
            'yearLetters' => OutgoingLetter::query()->where('year', now()->year)->count(),
            'myBidangLetters' => OutgoingLetter::query()->where('bidang', $user->name)->count(),
            'usedByYear' => $usedByYear,
            'bidangOptions' => $bidangOptions,
            'months' => OutgoingLetter::MONTHS,
            'allCodes' => OutgoingLetter::allCodes(),
            'allSubCodes' => OutgoingLetter::allSubCodes(),
            'openForm' => $openForm,
            'openFormId' => $openFormId,
            'openLetter' => $openLetter,
            // Permintaan yang sedang ditanggapi (mengisi otomatis formulir tambah).
            'responseRequest' => $responseRequest,
            // CRUD arsip surat bernomor hanya untuk administrator; akun lain read only.
            'canManage' => $user->canManageNumberedLetters(),
            // Permintaan nomor surat dari bidang (badge notifikasi untuk admin).
            'pendingRequests' => $user->isAdmin()
                ? LetterNumberRequest::query()
                    ->with('user')
                    ->where('letter_type', LetterNumberRequest::TYPE_OUTGOING)
                    ->pending()
                    ->orderBy('id')
                    ->get()
                : collect(),
            'myRequests' => $user->isAdmin()
                ? collect()
                : LetterNumberRequest::query()
                    ->with(['outgoingLetter', 'taskLetter'])
                    ->where('letter_type', LetterNumberRequest::TYPE_OUTGOING)
                    ->where('user_id', $user->id)
                    ->visibleToOwner()
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get(),
            // Tanggapan nomor surat yang baru dibuka pada kunjungan ini (penanda "Baru").
            'unreadResponseIds' => $unreadResponseIds,
        ];

        // Permintaan AJAX (datatable) hanya mengembalikan partial tabel.
        if ($request->ajax()) {
            return response()->view('surat-keluar._results', $data);
        }

        return view('surat-keluar.index', $data);
    }

    /**
     * Simpan surat keluar baru.
     *
     * Bila ada permintaan nomor surat dari bidang pemohon yang cocok (kode depan,
     * uraian kegiatan, tanggal, dan kode bidang), permintaan tersebut ditandai
     * terpenuhi lalu bidang pemohon menerima notifikasi WhatsApp.
     */
    public function store(OutgoingLetterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $letter = OutgoingLetter::create([
            'user_id' => $request->user()->id,
            'year' => $validated['year'],
            'month' => $validated['month'],
            'code' => $validated['code'],
            'sub_code' => $validated['sub_code'],
            'letter_prefix' => $validated['letter_prefix'],
            'kode_bidang' => $validated['kode_bidang'],
            'letter_number' => $validated['letter_number'],
            'subject' => $validated['subject'],
            'letter_date' => $validated['letter_date'],
            'bidang' => $validated['bidang'],
        ]);

        $fulfilled = $this->fulfilLetterNumberRequest($letter, $request->user(), $validated['request_id'] ?? null);

        // Surat yang menanggapi permintaan nomor sudah diberitahukan ke bidang
        // pemohon; jangan kirim notifikasi "surat baru" ke administrator.
        $status = $this->statusMessage($letter, $fulfilled !== null
            ? ['message' => '']
            : $this->notifier->notifyOutgoingLetter($letter));

        if ($fulfilled !== null) {
            $status .= ' '.$fulfilled;
        }

        return redirect()
            ->route('surat-keluar.index')
            ->with('status', trim($status));
    }

    /**
     * Tandai permintaan nomor surat yang cocok sebagai terpenuhi.
     *
     * Bila administrator menanggapi permintaan tertentu, ID permintaan itu yang
     * dipakai. Tanpa ID, pencocokan memakai kode depan, uraian kegiatan, tanggal
     * surat, dan kode bidang pemohon. Bila ada beberapa permintaan identik, yang
     * paling awal dipilih agar antrean tetap adil.
     */
    private function fulfilLetterNumberRequest(OutgoingLetter $letter, User $admin, ?int $requestId = null): ?string
    {
        $letterRequest = null;

        if ($requestId !== null) {
            $letterRequest = LetterNumberRequest::query()
                ->with('user')
                ->pending()
                ->where('letter_type', LetterNumberRequest::TYPE_OUTGOING)
                ->whereKey($requestId)
                ->first();
        }

        $letterRequest ??= LetterNumberRequest::query()
            ->with('user')
            ->pending()
            ->where('letter_type', LetterNumberRequest::TYPE_OUTGOING)
            ->where('letter_prefix', $letter->letter_prefix)
            ->where('subject', $letter->subject)
            ->whereDate('letter_date', $letter->letter_date)
            ->where('kode_bidang', $letter->kode_bidang)
            ->orderBy('id')
            ->first();

        if ($letterRequest === null) {
            return null;
        }

        $notice = $this->notifier->notifyLetterNumberFulfilled($letterRequest, $letter);

        $letterRequest->forceFill([
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'outgoing_letter_id' => $letter->id,
            'fulfilled_at' => now(),
            'fulfilled_by' => $admin->id,
            'fulfilled_notify_status' => ($notice['ok'] ?? false) ? 'sent' : 'failed',
            'fulfilled_notify_message' => $notice['message'] ?? null,
        ])->save();

        $message = "Permintaan nomor dari {$letterRequest->bidang_name} ditandai terpenuhi.";

        if (filled($notice['message'] ?? null)) {
            $message .= ' '.$notice['message'];
        }

        return $message;
    }

    /**
     * Gabungkan pesan sukses dengan ringkasan notifikasi WhatsApp.
     *
     * @param  array{message: string}  $notice
     */
    private function statusMessage(OutgoingLetter $letter, array $notice): string
    {
        $message = "Surat keluar {$letter->fullCode()} berhasil ditambahkan.";

        return trim($message.' '.($notice['message'] ?? ''));
    }

    /**
     * Perbarui surat keluar.
     */
    public function update(OutgoingLetterRequest $request, OutgoingLetter $outgoingLetter): RedirectResponse
    {
        $outgoingLetter->update($request->validated());

        return redirect()
            ->route('surat-keluar.index')
            ->with('status', "Surat keluar {$outgoingLetter->fullCode()} berhasil diperbarui.");
    }

    /**
     * Hapus surat keluar.
     *
     * Riwayat permintaan nomor surat yang menerbitkan nomor ini ikut dihapus
     * agar log "Permintaan Nomor Surat Saya" milik bidang tidak lagi
     * menampilkan nomor surat yang sudah tidak ada.
     */
    public function destroy(Request $request, OutgoingLetter $outgoingLetter): RedirectResponse
    {
        abort_unless($outgoingLetter->canBeManagedBy($request->user()), 403);

        $code = $outgoingLetter->fullCode();

        $removedRequests = DB::transaction(function () use ($outgoingLetter): int {
            $removed = LetterNumberRequest::query()
                ->where('outgoing_letter_id', $outgoingLetter->id)
                ->delete();

            $outgoingLetter->delete();

            return $removed;
        });

        $message = "Surat keluar {$code} berhasil dihapus.";

        if ($removedRequests > 0) {
            $message .= " {$removedRequests} riwayat permintaan nomor surat terkait juga dihapus.";
        }

        return redirect()
            ->route('surat-keluar.index')
            ->with('status', $message);
    }
}
