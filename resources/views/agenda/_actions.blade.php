@php
    $user = auth()->user();
    $isAdmin = $user?->isAdmin() ?? false;
    $tanggal = $agenda->date?->locale('id')->translatedFormat('j F Y');
@endphp

@if ($agenda->canBeEditedBy($user))
    <button type="button" data-agenda-edit="{{ $agenda->id }}"
        data-agenda-payload="{{ json_encode([
            'id' => $agenda->id,
            'date' => $agenda->date?->format('Y-m-d'),
            'jam_mulai' => filled($agenda->jam_mulai) ? substr((string) $agenda->jam_mulai, 0, 5) : null,
            'jam_selesai' => filled($agenda->jam_selesai) ? substr((string) $agenda->jam_selesai, 0, 5) : null,
            'place' => $agenda->place,
            'jenis_pinjaman' => $agenda->jenis_pinjaman,
            'status' => $agenda->status,
            'tanggal_kembali' => $agenda->tanggal_kembali?->format('Y-m-d'),
            'tujuan' => $agenda->tujuan,
            'keterangan' => $agenda->keterangan,
            'person_in_charge' => $agenda->person_in_charge,
            'participants' => $agenda->participants,
            'jumlah_peserta' => $agenda->jumlah_peserta,
            'update_url' => route('agenda.update', $agenda),
        ]) }}"
        title="Edit agenda" aria-label="Edit agenda {{ $agenda->date?->format('d/m/Y') }}"
        class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-amber-500 hover:text-white">
        <x-icon name="pencil-square" class="size-4" />
    </button>
@endif

@if ($isAdmin && $agenda->isPending())
    <form method="POST" action="{{ route('agenda.approve', $agenda) }}" class="inline-flex">
        @csrf

        <button type="submit" title="Setujui permintaan"
            aria-label="Setujui permintaan peminjaman {{ $agenda->place }}"
            class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-emerald-600 hover:text-white">
            <x-icon name="check-circle" class="size-4" />
        </button>
    </form>

    <form method="POST" action="{{ route('agenda.reject', $agenda) }}" data-agenda-reject
        data-place="{{ $agenda->place }}" data-date="{{ $tanggal }}" class="inline-flex">
        @csrf
        <input type="hidden" name="review_note" value="">

        <button type="submit" title="Tolak permintaan"
            aria-label="Tolak permintaan peminjaman {{ $agenda->place }}"
            class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-rose-600 hover:text-white">
            <x-icon name="x-mark" class="size-4" />
        </button>
    </form>
@endif

@if ($agenda->canBeReturnedBy($user))
    <button type="button" data-agenda-return="{{ $agenda->id }}"
        data-return-url="{{ route('agenda.return', $agenda) }}"
        data-place="{{ $agenda->place }}" data-date="{{ $agenda->date?->format('Y-m-d') }}"
        title="Tandai kendaraan tersedia" aria-label="Tandai kendaraan {{ $agenda->place }} tersedia"
        class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-emerald-600 hover:text-white">
        <x-icon name="arrow-path" class="size-4" />
    </button>
@endif

@if ($agenda->canBeReturnCancelledBy($user))
    <form method="POST" action="{{ route('agenda.return.cancel', $agenda) }}" data-confirm-action
        data-confirm-title="Batalkan konfirmasi kendaraan kembali?"
        data-confirm-text="Kendaraan {{ $agenda->place }} akan kembali berstatus Dipinjam dan tanggal kembali dihapus."
        data-confirm-button="Ya, batalkan" class="inline-flex">
        @csrf

        <button type="submit" title="Batalkan konfirmasi kendaraan kembali"
            aria-label="Batalkan konfirmasi pengembalian kendaraan {{ $agenda->place }}"
            class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-amber-600 hover:text-white">
            <x-icon name="arrow-uturn-left" class="size-4" />
        </button>
    </form>
@endif

@if ($agenda->canBeDeletedBy($user))
    <form method="POST" action="{{ route('agenda.destroy', $agenda) }}" data-confirm-delete
        data-confirm-title="Hapus agenda?"
        data-confirm-text="Agenda {{ $tanggal }} di {{ $agenda->place }} akan dihapus permanen."
        class="inline-flex">
        @csrf
        @method('DELETE')

        <button type="submit" title="Hapus agenda" aria-label="Hapus agenda {{ $agenda->date?->format('d/m/Y') }}"
            class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-rose-600 hover:text-white">
            <x-icon name="trash" class="size-4" />
        </button>
    </form>
@endif
