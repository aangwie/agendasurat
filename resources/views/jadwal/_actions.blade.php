<button type="button" data-jadwal-edit="{{ $jadwal->id }}"
    data-jadwal-payload="{{ json_encode([
        'id' => $jadwal->id,
        'acara' => $jadwal->acara,
        'tanggal_kegiatan' => $jadwal->tanggal_kegiatan?->format('Y-m-d'),
        'jam' => $jadwal->jam ? substr((string) $jadwal->jam, 0, 5) : '',
        'tempat' => $jadwal->tempat,
        'pegawai_ids' => $jadwal->pegawais->pluck('id')->values(),
        'update_url' => route('jadwal-kegiatan.update', $jadwal),
    ]) }}"
    title="Edit jadwal" aria-label="Edit jadwal {{ $jadwal->acara }}"
    class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-amber-500 hover:text-white">
    <x-icon name="pencil-square" class="size-4" />
</button>

<form method="POST" action="{{ route('jadwal-kegiatan.destroy', $jadwal) }}" data-confirm-delete
    data-confirm-title="Hapus jadwal kegiatan?"
    data-confirm-text="Jadwal {{ $jadwal->acara }} tanggal {{ $jadwal->tanggalLabel() }} akan dihapus permanen beserta rencana notifikasinya."
    class="inline-flex">
    @csrf
    @method('DELETE')

    <button type="submit" title="Hapus jadwal" aria-label="Hapus jadwal {{ $jadwal->acara }}"
        class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-rose-600 hover:text-white">
        <x-icon name="trash" class="size-4" />
    </button>
</form>
