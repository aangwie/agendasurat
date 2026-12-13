@php
    $mine = $myRequests ?? collect();
    $pendingCount = $mine->where('status', \App\Models\LetterNumberRequest::STATUS_PENDING)->count();
    // ID tanggapan yang baru dibuka pada kunjungan ini (ditandai "Baru").
    $unreadResponseIds = $unreadResponseIds ?? [];
@endphp

<div class="card overflow-hidden" data-my-request-panel>
    <div class="flex items-start justify-between gap-3 border-b border-zinc-100 px-4 py-3 sm:px-5">
        <div class="flex items-start gap-2.5">
            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-zinc-900 text-white">
                <x-icon name="bell" class="size-4" />
            </span>
            <div>
                <p class="text-sm font-bold text-zinc-900">Permintaan Nomor Surat Saya</p>
                <p class="mt-0.5 text-xs text-zinc-500">
                    Nomor surat diterbitkan oleh administrator. Selama masih menunggu, permintaan
                    dapat diedit atau dihapus. Anda akan menerima notifikasi WhatsApp setelah nomornya terbit.
                </p>
            </div>
        </div>

        <div class="flex shrink-0 flex-col items-end gap-1">
            @if (count($unreadResponseIds) > 0)
                <span
                    class="rounded-full bg-emerald-600 px-2.5 py-1 text-[11px] font-bold whitespace-nowrap text-white shadow-sm shadow-emerald-900/20">
                    {{ count($unreadResponseIds) }} tanggapan baru
                </span>
            @endif

            @if ($pendingCount > 0)
                <span
                    class="shrink-0 rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold whitespace-nowrap text-amber-700 ring-1 ring-amber-200">
                    {{ $pendingCount }} menunggu
                </span>
            @endif
        </div>
    </div>

    @if ($mine->isEmpty())
        <p class="px-5 py-6 text-center text-xs text-zinc-400">
            Belum ada permintaan nomor surat. Klik tombol <span class="font-semibold">Request Nomor Surat</span>.
        </p>
    @else
        <ul class="divide-y divide-zinc-100">
            @foreach ($mine as $request)
                @php
                    $styles = [
                        \App\Models\LetterNumberRequest::STATUS_PENDING => 'bg-amber-50 text-amber-700 ring-1 ring-amber-200',
                        \App\Models\LetterNumberRequest::STATUS_FULFILLED => 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200',
                        \App\Models\LetterNumberRequest::STATUS_REJECTED => 'bg-rose-50 text-rose-700 ring-1 ring-rose-200',
                    ];
                @endphp

                <li class="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-zinc-800">{{ $request->subject }}</p>
                        <p class="mt-0.5 text-[11px] text-zinc-500">
                            <span class="font-mono font-semibold text-rose-600">{{ $request->letter_prefix }}</span>
                            &middot; {{ $request->letterDateLabel() }}
                            @php($fulfilledLetter = $request->fulfilledLetter())
                            @if ($fulfilledLetter)
                                &middot; nomor terbit:
                                <span class="font-mono font-semibold text-zinc-700">
                                    {{ $fulfilledLetter->fullCode() }}
                                </span>
                            @endif
                            @if ($request->hasStoredAttachment())
                                &middot;
                                <a href="{{ route('surat-keluar.permintaan.lampiran', $request) }}"
                                    target="_blank" rel="noopener"
                                    class="font-semibold text-sky-600 underline decoration-dotted underline-offset-2 hover:text-sky-700"
                                    title="Buka lampiran surat">
                                    Lampiran: {{ $request->attachmentLabel() }}
                                </a>
                            @endif
                        </p>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        @if (in_array($request->id, $unreadResponseIds, true))
                            <span class="badge shrink-0 bg-emerald-600 text-white"
                                title="Tanggapan baru dari administrator">Baru</span>
                        @endif

                        <span class="badge shrink-0 {{ $styles[$request->status] ?? 'bg-zinc-100 text-zinc-600' }}">
                            {{ $request->statusLabel() }}
                        </span>

                        @if ($request->isPending())
                            <button type="button" title="Edit permintaan"
                                aria-label="Edit permintaan nomor surat {{ $request->letter_prefix }}"
                                data-request-number-edit="{{ $request->id }}"
                                data-request-payload="{{ json_encode([
                                    'id' => $request->id,
                                    'letter_prefix' => $request->letter_prefix,
                                    'subject' => $request->subject,
                                    'letter_date' => $request->letter_date?->format('Y-m-d'),
                                    'attachment_name' => $request->hasStoredAttachment() ? $request->attachmentLabel() : null,
                                    'update_url' => route('surat-keluar.permintaan.update', $request),
                                ]) }}"
                                class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-amber-500 hover:text-white">
                                <x-icon name="pencil-square" class="size-4" />
                            </button>

                            <form method="POST" action="{{ route('surat-keluar.permintaan.destroy', $request) }}"
                                data-confirm-delete data-confirm-button="Ya, hapus"
                                data-confirm-title="Hapus permintaan nomor surat?"
                                data-confirm-text="Permintaan nomor surat {{ $request->letter_prefix }} ({{ $request->subject }}) akan dihapus permanen."
                                class="inline-flex">
                                @csrf
                                @method('DELETE')

                                <button type="submit" title="Hapus permintaan"
                                    aria-label="Hapus permintaan nomor surat {{ $request->letter_prefix }}"
                                    class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-rose-600 hover:text-white">
                                    <x-icon name="trash" class="size-4" />
                                </button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
