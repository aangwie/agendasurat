@php
    $mine = $myRequests ?? collect();
    $pendingCount = $mine->where('status', \App\Models\LetterNumberRequest::STATUS_PENDING)->count();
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
                    Nomor surat diterbitkan oleh administrator. Anda akan menerima notifikasi WhatsApp
                    setelah nomornya terbit.
                </p>
            </div>
        </div>

        @if ($pendingCount > 0)
            <span
                class="shrink-0 rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold whitespace-nowrap text-amber-700 ring-1 ring-amber-200">
                {{ $pendingCount }} menunggu
            </span>
        @endif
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
                            @if ($request->outgoingLetter)
                                &middot; nomor terbit:
                                <span class="font-mono font-semibold text-zinc-700">
                                    {{ $request->outgoingLetter->fullCode() }}
                                </span>
                            @endif
                        </p>
                    </div>

                    <span class="badge shrink-0 {{ $styles[$request->status] ?? 'bg-zinc-100 text-zinc-600' }}">
                        {{ $request->statusLabel() }}
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
