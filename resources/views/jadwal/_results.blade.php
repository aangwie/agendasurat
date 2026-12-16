@php
    $first = $jadwals->firstItem() ?? 0;
    $last = $jadwals->lastItem() ?? 0;
    $total = $jadwals->total();
    $current = $jadwals->currentPage();
    $lastPage = max(1, $jadwals->lastPage());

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
        jadwal
        @if ($search !== '')
            <span class="text-zinc-400">&middot; pencarian “{{ $search }}”</span>
        @endif
    </p>

    <p class="text-zinc-400">Halaman {{ $current }} dari {{ $lastPage }}</p>
</div>

<div class="overflow-x-auto">
    <table class="w-full min-w-[62rem] text-left text-sm">
        <caption class="sr-only">Daftar jadwal kegiatan</caption>

        <thead class="border-b border-zinc-100 bg-white text-[10px] tracking-wider text-zinc-500 uppercase">
            <tr>
                <th scope="col" class="w-14 px-4 py-3 font-semibold">No.</th>
                <th scope="col" class="px-4 py-3 font-semibold">Acara</th>
                <th scope="col" class="w-40 px-4 py-3 font-semibold">Tanggal</th>
                <th scope="col" class="w-24 px-4 py-3 font-semibold">Jam</th>
                <th scope="col" class="px-4 py-3 font-semibold">Tempat</th>
                <th scope="col" class="px-4 py-3 font-semibold">Pegawai</th>
                @if ($canManageJadwal)
                    <th scope="col" class="w-28 px-4 py-3 text-center font-semibold">Aksi</th>
                @endif
            </tr>
        </thead>

        <tbody class="divide-y divide-zinc-100">
            @forelse ($jadwals as $jadwal)
                <tr data-row class="transition hover:bg-rose-50/40">
                    <td class="px-4 py-3 align-top font-mono text-[11px] text-zinc-400">
                        {{ $first + $loop->index }}
                    </td>

                    <td class="px-4 py-3 align-top">
                        <p class="line-clamp-2 max-w-[20rem] font-semibold text-zinc-900">{{ $jadwal->acara }}</p>
                    </td>

                    <td class="px-4 py-3 align-top whitespace-nowrap">
                        <span class="font-semibold text-zinc-900">{{ $jadwal->tanggalLabel() }}</span>
                        <span class="mt-0.5 block text-[11px] text-zinc-400">
                            {{ $jadwal->tanggal_kegiatan?->locale('id')->translatedFormat('l') }}
                        </span>
                    </td>

                    <td class="px-4 py-3 align-top whitespace-nowrap">
                        <span
                            class="inline-flex rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-[12px] font-semibold text-zinc-700 ring-1 ring-zinc-200">
                            {{ $jadwal->jamLabel() }}
                        </span>
                    </td>

                    <td class="px-4 py-3 align-top text-zinc-700">
                        <p class="line-clamp-2 max-w-[14rem]">{{ $jadwal->tempat }}</p>
                    </td>

                    <td class="px-4 py-3 align-top">
                        <div class="flex flex-wrap gap-1">
                            @forelse ($jadwal->pegawais as $peserta)
                                <span
                                    class="inline-flex max-w-[13rem] items-center gap-1 rounded-full bg-zinc-100 px-2.5 py-1 text-[11px] font-semibold text-zinc-700 ring-1 ring-zinc-200"
                                    title="{{ $peserta->pickerLabel() }}">
                                    <x-icon name="user" class="size-3 shrink-0 text-zinc-400" />
                                    <span class="truncate">{{ $peserta->nama }}</span>
                                </span>
                            @empty
                                <span class="text-xs text-zinc-300">—</span>
                            @endforelse
                        </div>
                    </td>

                    @if ($canManageJadwal)
                        <td class="px-4 py-3 align-top">
                            <div class="flex items-center justify-center gap-1">
                                @include('jadwal._actions', ['jadwal' => $jadwal])
                            </div>
                        </td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $canManageJadwal ? 7 : 6 }}" class="px-6 py-14 text-center">
                        <span class="mx-auto grid size-12 place-items-center rounded-full bg-zinc-100 text-zinc-400">
                            <x-icon name="bell" class="size-6" />
                        </span>

                        <p class="mt-3 text-sm font-semibold text-zinc-900">
                            {{ $search !== '' ? 'Jadwal tidak ditemukan' : 'Belum ada jadwal kegiatan' }}
                        </p>

                        <p class="mt-1 text-xs text-zinc-500">
                            @if ($search !== '')
                                Tidak ada data yang cocok dengan “{{ $search }}”.
                            @else
                                Tambahkan jadwal kegiatan pertama.
                            @endif
                        </p>

                        @if ($search !== '')
                            <a href="{{ route('jadwal-kegiatan.index', ['per_page' => $perPage]) }}"
                                class="btn btn-secondary mt-4" data-table-reset>
                                <x-icon name="x-mark" class="size-4" />
                                Bersihkan pencarian
                            </a>
                        @elseif ($canManageJadwal)
                            <button type="button" class="btn btn-primary mt-4" data-jadwal-open="create">
                                <x-icon name="plus" class="size-4" />
                                Tambah Jadwal
                            </button>
                        @endif
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<x-datatable-pagination :paginator="$jadwals" :current="$current" :first="$first" :last="$last"
    :total="$total" :pages="$pages" label="jadwal kegiatan" />

