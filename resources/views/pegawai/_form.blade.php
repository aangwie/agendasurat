{{-- Modal tambah/edit data pegawai --}}
<div data-pegawai-modal class="fixed inset-0 z-[70] hidden" aria-hidden="true">
    <div data-modal-backdrop class="absolute inset-0 bg-zinc-950/60 backdrop-blur-sm"></div>

    <div class="relative flex min-h-full items-end justify-center p-4 sm:items-center">
        <div data-modal-panel role="dialog" aria-modal="true" aria-labelledby="pegawai-modal-title"
            class="max-h-[calc(100dvh-2rem)] w-full max-w-xl overflow-y-auto rounded-2xl bg-white shadow-2xl shadow-zinc-950/25">
            <div class="flex items-start justify-between gap-3 border-b border-zinc-100 px-5 py-4 sm:px-6">
                <div>
                    <h2 id="pegawai-modal-title" data-modal-title class="text-base font-bold text-zinc-900">
                        Tambah Pegawai
                    </h2>
                    <p data-modal-description class="mt-0.5 text-xs text-zinc-500">
                        Data pegawai beserta bidangnya.
                    </p>
                </div>

                <button type="button" data-modal-close aria-label="Tutup formulir"
                    class="grid size-9 shrink-0 place-items-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700">
                    <x-icon name="x-mark" class="size-5" />
                </button>
            </div>

            <form data-pegawai-form method="POST" action="{{ route('pegawai.store') }}"
                data-store-action="{{ route('pegawai.store') }}"
                data-update-template="{{ route('pegawai.update', ['pegawai' => '__ID__']) }}">
                @csrf
                <input type="hidden" name="_method" value="" data-method-input disabled>

                <div class="space-y-4 px-5 py-5 sm:px-6">
                    <x-input-field name="nama" label="Nama Pegawai" icon="user"
                        placeholder="Contoh: Budi Santoso, S.Pd." maxlength="150" />

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-input-field name="nip" label="NIP" icon="document-text" placeholder="198501012010011001"
                            inputmode="numeric" maxlength="30" hint="Hanya angka." />

                        <x-input-field name="jabatan" label="Jabatan" icon="clipboard-document-list"
                            placeholder="Contoh: Analis Kepegawaian" maxlength="150" :required="false" />
                    </div>

                    {{-- Bidang diambil dari data pengguna (users), bukan input bebas. --}}
                    <div>
                        <label for="user_id" class="form-label">
                            <x-icon name="building-office" class="size-4 text-zinc-400" />
                            Bidang
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>

                        <select id="user_id" name="user_id" required data-searchable
                            data-placeholder="Pilih bidang" data-search-placeholder="Cari bidang..."
                            @error('user_id') aria-invalid="true" aria-describedby="user_id-error" @enderror
                            @class(['form-input', 'form-input-error' => $errors->has('user_id')])>
                            <option value="" data-placeholder hidden>Pilih bidang</option>

                            @foreach ($bidangOptions as $option)
                                <option value="{{ $option->id }}" @selected((string) old('user_id') === (string) $option->id)>
                                    {{ $option->name }}{{ filled($option->kode_bidang) ? ' — '.$option->kode_bidang : '' }}
                                </option>
                            @endforeach
                        </select>

                        <p class="mt-1.5 text-xs text-zinc-400">
                            Daftar bidang berasal dari data pengguna (menu Pengguna).
                        </p>

                        <x-form-error field="user_id" />
                    </div>

                    <x-input-field name="nomor_hp" label="Nomor HP" icon="whatsapp" placeholder="081234567890"
                        inputmode="tel" maxlength="30" :required="false"
                        hint="Dipakai untuk notifikasi WhatsApp jadwal kegiatan." />
                </div>

                <div class="flex flex-col-reverse gap-2 border-t border-zinc-100 bg-zinc-50/70 px-5 py-4 sm:flex-row sm:justify-end sm:px-6">
                    <button type="button" data-modal-close class="btn btn-secondary">Batal</button>

                    <button type="submit" data-modal-submit class="btn btn-primary">
                        <x-icon name="check-circle" class="size-4" />
                        Simpan Pegawai
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
