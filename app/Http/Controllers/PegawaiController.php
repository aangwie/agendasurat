<?php

namespace App\Http\Controllers;

use App\Http\Requests\PegawaiRequest;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PegawaiController extends Controller
{
    /**
     * Pilihan jumlah baris per halaman (slice data), terkecil 10.
     *
     * @var list<int>
     */
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    private const DEFAULT_PER_PAGE = 10;

    /**
     * Tampilkan datatable data pegawai.
     */
    public function index(Request $request): View|Response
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

        $data = [
            'pegawais' => $pegawais,
            'search' => $search,
            'perPage' => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'totalPegawai' => Pegawai::query()->count(),
            'pegawaiWithPhone' => Pegawai::query()->whereNotNull('nomor_hp')->where('nomor_hp', '<>', '')->count(),
            // Bidang diambil dari data pengguna, bukan input bebas.
            'bidangOptions' => User::query()->orderBy('name')->get(['id', 'name', 'alias', 'kode_bidang']),
            'openForm' => session('open_form'),
            'openFormId' => session('open_form_id'),
        ];

        // Permintaan AJAX (datatable) hanya mengembalikan partial tabel.
        if ($request->ajax()) {
            return response()->view('pegawai._results', $data);
        }

        return view('pegawai.index', $data);
    }

    /**
     * Simpan pegawai baru.
     */
    public function store(PegawaiRequest $request): RedirectResponse
    {
        $pegawai = Pegawai::create($request->validated());

        return redirect()
            ->route('pegawai.index')
            ->with('status', "Pegawai {$pegawai->nama} berhasil ditambahkan.");
    }

    /**
     * Perbarui data pegawai.
     */
    public function update(PegawaiRequest $request, Pegawai $pegawai): RedirectResponse
    {
        $pegawai->update($request->validated());

        return redirect()
            ->route('pegawai.index')
            ->with('status', "Pegawai {$pegawai->nama} berhasil diperbarui.");
    }

    /**
     * Hapus pegawai.
     */
    public function destroy(Pegawai $pegawai): RedirectResponse
    {
        $nama = $pegawai->nama;

        $pegawai->delete();

        return redirect()
            ->route('pegawai.index')
            ->with('status', "Pegawai {$nama} berhasil dihapus.");
    }
}
