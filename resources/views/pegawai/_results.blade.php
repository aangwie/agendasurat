@php
    $first = $pegawais->firstItem() ?? 0;
    $last = $pegawais->lastItem() ?? 0;
    $total = $pegawais->total();
    $current = $pegawais->currentPage();
    $lastPage = max(1, $pegawais->lastPage());

    $pages = [];
    for ($i = 1; $i <= $lastPage; $i++) {
        if ($i === 1 || $i === $lastPage || abs($i - $current) <= 1) {
            $pages[] = $i;
        } elseif (end($pages) !== '...') {
            $pages[] = '...';
        }
    }
@endphp

<div
    class="flex flex-col gap-1 border-b border-zinc-100 bg-zinc-50/60 px-4 py-3 text-xs text-zinc-500 sm:flex-row sm:items-center sm:justify-between sm:px-6">
    <p>
        Menampilkan
        <span class="font-semibold text-zinc-900">{{ $first }}–{{ $last }}</span>
        dari
        <span class="font-semibold text-zinc-900">{{ number_format($total, 0, ',', '.') }}</span>
        pegawai
        @if ($search !== '')
            <span class="text-zinc-400">&middot; pencarian “{{ $search }}”</span>
        @endif
    </p>

    <p class="text-zinc-400">Halaman {{ $current }} dari {{ $lastPage }}</p>
</div>

<div class="overflow-x-auto">
    <table class="w-full min-w-[58rem] text-left text-sm">
        <caption class="sr-only">Daftar pegawai</caption>

        <thead class="border-b border-zinc-100 bg-white text-[10px] tracking-wider text-zinc-500 uppercase">
            <tr>
                <th scope="col" class="w-14 px-4 py-3 font-semibold">No.</th>
                <th scope="col" class="px-4 py-3 font-semibold">Nama Pegawai</th>
                <th scope="col" class="w-48 px-4 py-3 font-semibold">NIP</th>
                <th scope="col" class="px-4 py-3 font-semibold">Jabatan</th>
                <th scope="col" class="px-4 py-3 font-semibold">Bidang</th>
                <th scope="col" class="w-44 px-4 py-3 font-semibold">No HP</th>
                <th scope="col" class="w-28 px-4 py-3 text-center font-semibold">Aksi</th>
            </tr>
        </thead>

        <tbody class="divide-y divide-zinc-100">
            @forelse ($pegawais as $pegawai)
                <tr data-row class="transition hover:bg-rose-50/40">
                    <td class="px-4 py-3 align-top font-mono text-[11px] text-zinc-400">
                        {{ $first + $loop->index }}
                    </td>

                    <td class="px-4 py-3 align-top">
                        <p class="font-semibold text-zinc-900">{{ $pegawai->nama }}</p>
                    </td>

                    <td class="px-4 py-3 align-top whitespace-nowrap">
                        <span
                            class="inline-flex rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-[12px] font-semibold text-zinc-700 ring-1 ring-zinc-200">
                            {{ $pegawai->nip }}
                        </span>
                    </td>

                    <td class="px-4 py-3 align-top text-zinc-600">
                        {{ $pegawai->jabatan ?: '—' }}
                    </td>

                    <td class="px-4 py-3 align-top">
                        @if ($pegawai->user)
                            <p class="font-medium text-zinc-800">{{ $pegawai->user->bidangLabel() }}</p>

                            @if (filled($pegawai->user->kode_bidang))
                                <span
                                    class="mt-1 inline-flex rounded-md bg-rose-50 px-2 py-0.5 font-mono text-[11px] font-semibold text-rose-700 ring-1 ring-rose-100">
                                    {{ $pegawai->user->kode_bidang }}
                                </span>
                            @endif
                        @else
                            <span class="badge bg-amber-50 text-amber-700 ring-1 ring-amber-100">
                                Bidang belum ditetapkan
                            </span>
                        @endif
                    </td>

                    <td class="px-4 py-3 align-top whitespace-nowrap">
                        <span class="font-mono text-[12px] text-zinc-600">{{ $pegawai->nomor_hp ?: '—' }}</span>
                    </td>

                    <td class="px-4 py-3 align-top">
                        <div class="flex items-center justify-center gap-1">
                            @include('pegawai._actions', ['pegawai' => $pegawai])
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-6 py-14 text-center">
                        <span class="mx-auto grid size-12 place-items-center rounded-full bg-zinc-100 text-zinc-400">
                            <x-icon name="user" class="size-6" />
                        </span>

                        <p class="mt-3 text-sm font-semibold text-zinc-900">
                            {{ $search !== '' ? 'Pegawai tidak ditemukan' : 'Belum ada data pegawai' }}
                        </p>

                        <p class="mt-1 text-xs text-zinc-500">
                            @if ($search !== '')
                                Tidak ada data yang cocok dengan “{{ $search }}”.
                            @else
                                Tambahkan pegawai pertama.
                            @endif
                        </p>

                        @if ($search !== '')
                            <a href="{{ route('pegawai.index', ['per_page' => $perPage]) }}"
                                class="btn btn-secondary mt-4" data-table-reset>
                                <x-icon name="x-mark" class="size-4" />
                                Bersihkan pencarian
                            </a>
                        @else
                            <button type="button" class="btn btn-primary mt-4" data-pegawai-open="create">
                                <x-icon name="plus" class="size-4" />
                                Tambah Pegawai
                            </button>
                        @endif
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<x-datatable-pagination :paginator="$pegawais" :current="$current" :first="$first" :last="$last"
    :total="$total" :pages="$pages" label="pegawai" />

