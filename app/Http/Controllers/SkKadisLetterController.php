<?php

namespace App\Http\Controllers;

use App\Http\Requests\SkKadisLetterRequest;
use App\Models\SkKadisLetter;
use App\Models\User;
use App\Services\WhatsappNotifier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SkKadisLetterController extends Controller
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
     * Tampilkan datatable SK Kadis.
     */
    public function index(Request $request): View|Response
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $user = $request->user();

        $letters = SkKadisLetter::query()
            ->with('user')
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
            $openLetter = SkKadisLetter::query()
                ->whereKey($openFormId)
                ->where(fn ($query) => $user->isAdmin()
                    ? $query
                    : $query->where('user_id', $user->id))
                ->first();
        }

        $usedByYear = SkKadisLetter::query()
            ->select(['year', 'code', 'sub_code'])
            ->get()
            ->groupBy('year')
            ->map(fn ($rows) => $rows->map(fn (SkKadisLetter $row) => $row->code.'-'.$row->sub_code)->values());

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
            'totalLetters' => SkKadisLetter::query()->count(),
            'yearLetters' => SkKadisLetter::query()->where('year', now()->year)->count(),
            'myBidangLetters' => SkKadisLetter::query()->where('bidang', $user->name)->count(),
            'usedByYear' => $usedByYear,
            'bidangOptions' => $bidangOptions,
            'months' => SkKadisLetter::MONTHS,
            'allCodes' => SkKadisLetter::allCodes(),
            'allSubCodes' => SkKadisLetter::allSubCodes(),
            'openForm' => $openForm,
            'openFormId' => $openFormId,
            'openLetter' => $openLetter,
            // CRUD arsip surat bernomor hanya untuk administrator; akun lain read only.
            'canManage' => $user->canManageNumberedLetters(),
        ];

        // Permintaan AJAX (datatable) hanya mengembalikan partial tabel.
        if ($request->ajax()) {
            return response()->view('sk-kadis._results', $data);
        }

        return view('sk-kadis.index', $data);
    }

    /**
     * Simpan SK Kadis baru.
     */
    public function store(SkKadisLetterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $letter = SkKadisLetter::create([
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

        return redirect()
            ->route('sk-kadis.index')
            ->with('status', $this->statusMessage($letter, $this->notifier->notifySkKadisLetter($letter)));
    }

    /**
     * Gabungkan pesan sukses dengan ringkasan notifikasi WhatsApp.
     *
     * @param  array{message: string}  $notice
     */
    private function statusMessage(SkKadisLetter $letter, array $notice): string
    {
        $message = "SK Kadis {$letter->fullCode()} berhasil ditambahkan.";

        return trim($message.' '.($notice['message'] ?? ''));
    }

    /**
     * Perbarui SK Kadis.
     */
    public function update(SkKadisLetterRequest $request, SkKadisLetter $skKadisLetter): RedirectResponse
    {
        $skKadisLetter->update($request->validated());

        return redirect()
            ->route('sk-kadis.index')
            ->with('status', "SK Kadis {$skKadisLetter->fullCode()} berhasil diperbarui.");
    }

    /**
     * Hapus SK Kadis.
     */
    public function destroy(Request $request, SkKadisLetter $skKadisLetter): RedirectResponse
    {
        abort_unless($skKadisLetter->canBeManagedBy($request->user()), 403);

        $code = $skKadisLetter->fullCode();

        $skKadisLetter->delete();

        return redirect()
            ->route('sk-kadis.index')
            ->with('status', "SK Kadis {$code} berhasil dihapus.");
    }
}
