@php
    $pending = $pendingRequests ?? collect();
    $responseRouteName = $responseRouteName ?? 'surat-keluar.index';
    $requestKindLabel = $requestKindLabel ?? 'Surat Keluar';
@endphp

<div class="card overflow-hidden" data-request-panel>
    <div class="flex flex-col gap-3 border-b border-zinc-100 bg-amber-50/60 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
        <div class="flex items-start gap-2.5">
            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-amber-500 text-white">
                <x-icon name="bell" class="size-4" />
            </span>
            <div>
                <p class="text-sm font-bold text-zinc-900">
                    Permintaan Nomor Surat
                    <span data-request-badge
                        class="ml-1 inline-flex items-center rounded-full bg-amber-500 px-2 py-0.5 text-[11px] font-bold text-white">
                        {{ $pending->count() }}
                    </span>
                </p>
                <p class="mt-0.5 text-xs text-zinc-500">
                    Bidang menunggu nomor surat diterbitkan. Klik <span class="font-semibold">Tanggapi</span>
                    untuk langsung mengisi formulir Tambah {{ $requestKindLabel }}, atau
                    <span class="font-semibold">Batalkan</span> bila permintaan tidak dilanjutkan.
                </p>
            </div>
        </div>
    </div>

    @if ($pending->isEmpty())
        <p class="px-5 py-6 text-center text-xs text-zinc-400">
            Tidak ada permintaan nomor surat yang menunggu.
        </p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full min-w-[60rem] text-left text-sm">
                <caption class="sr-only">Permintaan nomor surat dari bidang</caption>

                <thead class="border-b border-zinc-100 bg-white text-[10px] tracking-wider text-zinc-500 uppercase">
                    <tr>
                        <th scope="col" class="w-32 px-4 py-2.5 font-semibold">Nomor Kode</th>
                        <th scope="col" class="px-4 py-2.5 font-semibold">Uraian Kegiatan</th>
                        <th scope="col" class="w-32 px-4 py-2.5 font-semibold">Tanggal</th>
                        <th scope="col" class="w-40 px-4 py-2.5 font-semibold">Kode Bidang</th>
                        <th scope="col" class="w-32 px-4 py-2.5 font-semibold">Diminta</th>
                        <th scope="col" class="w-48 px-4 py-2.5 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-zinc-100">
                    @foreach ($pending as $request)
                        <tr data-request-row="{{ $request->id }}">
                            <td class="px-4 py-2.5 align-top">
                                <span class="font-mono text-[12px] font-bold whitespace-nowrap text-rose-600">
                                    {{ $request->letter_prefix }}
                                </span>
                            </td>

                            <td class="px-4 py-2.5 align-top">
                                <p class="line-clamp-2 max-w-[22rem] font-medium text-zinc-800">
                                    {{ $request->subject }}
                                </p>
                                @if ($request->hasStoredAttachment())
                                    <a href="{{ route('surat-keluar.permintaan.lampiran', $request) }}"
                                        target="_blank" rel="noopener"
                                        class="mt-1 inline-flex items-center gap-1 text-[11px] font-semibold text-sky-600 hover:text-sky-700">
                                        <x-icon name="paper-clip" class="size-3.5" />
                                        Lihat lampiran ({{ $request->attachmentLabel() }})
                                    </a>
                                @endif
                            </td>

                            <td class="px-4 py-2.5 align-top whitespace-nowrap text-zinc-600">
                                {{ $request->letter_date?->locale('id')->translatedFormat('d M Y') }}
                            </td>

                            <td class="px-4 py-2.5 align-top">
                                <span
                                    class="inline-flex items-center rounded-md bg-zinc-900 px-2 py-0.5 font-mono text-[11px] font-semibold text-white">
                                    {{ $request->kode_bidang ?: '—' }}
                                </span>
                                <p class="mt-1 max-w-[12rem] truncate text-[11px] text-zinc-500"
                                    title="{{ $request->bidang_name }}">
                                    {{ $request->bidang_name }}
                                </p>
                            </td>

                            <td class="px-4 py-2.5 align-top whitespace-nowrap text-[11px] text-zinc-400">
                                {{ $request->created_at?->locale('id')->diffForHumans() }}
                            </td>

                            <td class="px-4 py-2.5 align-top">
                                <div class="flex items-center justify-center gap-1">
                                    <a href="{{ route($responseRouteName, ['request_id' => $request->id]) }}"
                                        title="Tanggapi permintaan"
                                        aria-label="Tanggapi permintaan nomor dari {{ $request->bidang_name }}"
                                        class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-[11px] font-semibold text-white transition hover:bg-emerald-700">
                                        <x-icon name="check-circle" class="size-3.5" />
                                        Tanggapi
                                    </a>

                                    <form method="POST"
                                        action="{{ route('surat-keluar.permintaan.destroy', $request) }}"
                                        data-confirm-delete data-confirm-button="Ya, batalkan"
                                        data-confirm-title="Batalkan permintaan nomor surat?"
                                        data-confirm-text="Permintaan nomor surat dari {{ $request->bidang_name }} ({{ $request->letter_prefix }}) akan dibatalkan dan dihapus dari daftar permintaan pemohon. Pemohon tidak menerima nomor surat dari permintaan ini."
                                        class="inline-flex">
                                        @csrf
                                        @method('DELETE')

                                        <button type="submit" title="Batalkan permintaan"
                                            aria-label="Batalkan permintaan nomor dari {{ $request->bidang_name }}"
                                            class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-white px-2.5 py-1.5 text-[11px] font-semibold text-rose-600 transition hover:bg-rose-600 hover:text-white">
                                            <x-icon name="x-mark" class="size-3.5" />
                                            Batalkan
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
