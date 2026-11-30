<button type="button" data-pegawai-edit="{{ $pegawai->id }}"
    data-pegawai-payload="{{ json_encode([
        'id' => $pegawai->id,
        'nama' => $pegawai->nama,
        'nip' => $pegawai->nip,
        'jabatan' => $pegawai->jabatan,
        'nomor_hp' => $pegawai->nomor_hp,
        'user_id' => $pegawai->user_id,
        'update_url' => route('pegawai.update', $pegawai),
    ]) }}"
    title="Edit pegawai" aria-label="Edit pegawai {{ $pegawai->nama }}"
    class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-amber-500 hover:text-white">
    <x-icon name="pencil-square" class="size-4" />
</button>

<form method="POST" action="{{ route('pegawai.destroy', $pegawai) }}" data-confirm-delete
    data-confirm-title="Hapus pegawai?"
    data-confirm-text="Data pegawai {{ $pegawai->nama }} (NIP {{ $pegawai->nip }}) akan dihapus permanen."
    class="inline-flex">
    @csrf
    @method('DELETE')

    <button type="submit" title="Hapus pegawai" aria-label="Hapus pegawai {{ $pegawai->nama }}"
        class="grid size-8 place-items-center rounded-lg text-zinc-500 transition hover:bg-rose-600 hover:text-white">
        <x-icon name="trash" class="size-4" />
    </button>
</form>
