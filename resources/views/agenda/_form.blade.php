{{-- Modal tambah/edit agenda --}}
<div data-agenda-modal class="fixed inset-0 z-[70] hidden" aria-hidden="true">
    <div data-modal-backdrop class="absolute inset-0 bg-zinc-950/60 backdrop-blur-sm"></div>

    <div class="relative flex min-h-full items-end justify-center p-4 sm:items-center">
        <div data-modal-panel role="dialog" aria-modal="true" aria-labelledby="agenda-modal-title"
            class="max-h-[calc(100dvh-2rem)] w-full max-w-xl overflow-y-auto rounded-2xl bg-white shadow-2xl shadow-zinc-950/25">
            <div class="flex items-start justify-between gap-3 border-b border-zinc-100 px-5 py-4 sm:px-6">
                <div>
                    <h2 id="agenda-modal-title" data-modal-title class="text-base font-bold text-zinc-900">
                        Tambah Agenda
                    </h2>
                    <p data-modal-description class="mt-0.5 text-xs text-zinc-500">
                        Catat kegiatan yang akan dilaksanakan.
                    </p>
                </div>

                <button type="button" data-modal-close aria-label="Tutup formulir"
                    class="grid size-9 shrink-0 place-items-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700">
                    <x-icon name="x-mark" class="size-5" />
                </button>
            </div>

            <form data-agenda-form method="POST" action="{{ route('agenda.store') }}"
                data-store-action="{{ route('agenda.store') }}"
                data-update-template="{{ route('agenda.update', ['agenda' => '__ID__']) }}"
                data-ketersediaan-url="{{ route('agenda.ketersediaan') }}">
                @csrf
                <input type="hidden" name="_method" value="" data-method-input disabled>

                <div class="space-y-4 px-5 py-5 sm:px-6">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="date" class="form-label">
                                <x-icon name="calendar" class="size-4 text-zinc-400" />
                                Tanggal
                                <span class="text-rose-500" aria-hidden="true">*</span>
                            </label>

                            <input id="date" name="date" type="date" value="{{ old('date', now()->format('Y-m-d')) }}"
                                required data-date-display="agenda-date-preview"
                                @error('date') aria-invalid="true" aria-describedby="date-error" @enderror
                                @class(['form-input', 'form-input-error' => $errors->has('date')])>

                            <p class="mt-1.5 text-xs text-zinc-400">
                                Tampil sebagai
                                <span id="agenda-date-preview" class="font-semibold text-zinc-700">—</span>
                            </p>

                            <x-form-error field="date" />
                        </div>

                        <x-input-field name="person_in_charge" label="Penanggung Jawab" icon="user"
                            placeholder="Nama penanggung jawab" maxlength="150" />
                    </div>

                    {{-- Jenis pinjaman menentukan pilihan tempat di bawahnya. --}}
                    <div>
                        <label for="jenis_pinjaman" class="form-label">
                            <x-icon name="folder" class="size-4 text-zinc-400" />
                            Jenis Pinjaman
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>

                        <select id="jenis_pinjaman" name="jenis_pinjaman" required data-agenda-jenis
                            @error('jenis_pinjaman') aria-invalid="true" aria-describedby="jenis_pinjaman-error" @enderror
                            @class(['form-input', 'form-input-error' => $errors->has('jenis_pinjaman')])>
                            <option value="" @selected(blank(old('jenis_pinjaman'))) hidden>Pilih jenis pinjaman</option>

                            @foreach (\App\Models\Agenda::JENIS_PINJAMAN as $value => $label)
                                <option value="{{ $value }}" @selected(old('jenis_pinjaman') === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>

                        <x-form-error field="jenis_pinjaman" />
                    </div>

                    {{-- Status peminjaman: hanya untuk kendaraan. --}}
                    <div data-agenda-status-wrap class="hidden">
                        <label for="status" class="form-label">
                            <x-icon name="check-circle" class="size-4 text-zinc-400" />
                            Status Kendaraan
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>

                        <select id="status" name="status" data-agenda-status
                            @error('status') aria-invalid="true" aria-describedby="status-error" @enderror
                            @class(['form-input', 'form-input-error' => $errors->has('status')])>
                            <option value="" @selected(blank(old('status'))) hidden>Pilih status</option>

                            @foreach (\App\Models\Agenda::STATUS_PINJAMAN as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', \App\Models\Agenda::STATUS_TERSEDIA) === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>

                        <p class="mt-1.5 text-xs text-zinc-400">
                            Selama berstatus Dipinjam, kendaraan tidak bisa dipinjam pada tanggal mana pun sampai status diubah menjadi Tersedia.
                        </p>

                        <x-form-error field="status" />
                    </div>

                    {{-- Rentang jam pemakaian: hanya untuk peminjaman ruangan. --}}
                    <div data-agenda-jam-wrap class="hidden">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="jam_mulai" class="form-label">
                                    <x-icon name="clock" class="size-4 text-zinc-400" />
                                    Jam Mulai
                                    <span class="text-rose-500" aria-hidden="true">*</span>
                                </label>

                                <input id="jam_mulai" name="jam_mulai" type="time" value="{{ old('jam_mulai') }}"
                                    data-agenda-jam-mulai
                                    @error('jam_mulai') aria-invalid="true" aria-describedby="jam_mulai-error" @enderror
                                    @class(['form-input', 'form-input-error' => $errors->has('jam_mulai')])>

                                <x-form-error field="jam_mulai" />
                            </div>

                            <div>
                                <label for="jam_selesai" class="form-label">
                                    <x-icon name="clock" class="size-4 text-zinc-400" />
                                    Jam Selesai
                                    <span class="text-rose-500" aria-hidden="true">*</span>
                                </label>

                                <input id="jam_selesai" name="jam_selesai" type="time" value="{{ old('jam_selesai') }}"
                                    data-agenda-jam-selesai
                                    @error('jam_selesai') aria-invalid="true" aria-describedby="jam_selesai-error" @enderror
                                    @class(['form-input', 'form-input-error' => $errors->has('jam_selesai')])>

                                <x-form-error field="jam_selesai" />
                            </div>
                        </div>

                        <p class="mt-1.5 text-xs text-zinc-400">
                            Ruangan dapat dipinjam kembali pada tanggal yang sama setelah jam selesai.
                        </p>
                    </div>

                    {{-- Tempat: dropdown ruangan/kendaraan, atau input bebas. --}}
                    <div>
                        <label for="tempat_select" class="form-label">
                            <x-icon name="map-pin" class="size-4 text-zinc-400" />
                            <span data-agenda-tempat-label>Tempat</span>
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>

                        {{-- Nilai final yang dikirim ke server. --}}
                        <input type="hidden" name="place" data-agenda-place-value value="{{ old('place') }}">

                        {{-- Dropdown pilihan ruangan/kendaraan (opsi diisi oleh JS). --}}
                        <select id="tempat_select" data-agenda-tempat-select
                            class="form-input hidden" aria-label="Pilih tempat">
                            <option value="" data-placeholder hidden>Pilih tempat</option>
                        </select>

                        {{-- Input bebas: jenis pinjaman "Lainnya" atau pilihan "Lainnya". --}}
                        <input type="text" data-agenda-tempat-custom maxlength="150"
                            value="{{ old('place') }}" placeholder="Contoh: Ruang Rapat Utama" autocomplete="off"
                            aria-label="Tempat atau kendaraan" class="form-input">

                        <p class="mt-1.5 text-xs text-zinc-400" data-agenda-tempat-hint>
                            Pilih jenis pinjaman terlebih dahulu.
                        </p>

                        {{-- Peringatan bentrok pemakaian (diperbarui oleh JS). --}}
                        <p data-agenda-bentrok role="alert"
                            class="mt-2 hidden items-start gap-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800">
                            <x-icon name="x-mark" class="mt-px size-3.5 shrink-0" />
                            <span data-agenda-bentrok-text></span>
                        </p>

                        <x-form-error field="place" />
                    </div>

                    {{-- Khusus kendaraan --}}
                    <div data-agenda-tujuan-wrap class="hidden">
                        <x-input-field name="tujuan" label="Tujuan" icon="arrow-right"
                            placeholder="Contoh: Kecamatan Sukamaju" maxlength="150" :required="false"
                            hint="Wajib diisi bila memilih kendaraan." />
                    </div>

                    {{-- Khusus kendaraan dengan pilihan "Lainnya" --}}
                    <div data-agenda-keterangan-wrap class="hidden">
                        <x-input-field name="keterangan" label="Keterangan" icon="document-text"
                            placeholder="Contoh: Elf 12 kursi" maxlength="255" :required="false"
                            hint="Wajib diisi bila memilih kendaraan dengan opsi Lainnya." />
                    </div>

                    <div>
                        <label for="participants" class="form-label">
                            <x-icon name="users" class="size-4 text-zinc-400" />
                            Kegiatan
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>

                        <textarea id="participants" name="participants" rows="3" required maxlength="255"
                            placeholder="Contoh: Rapat koordinasi persiapan verifikasi data"
                            @error('participants') aria-invalid="true" aria-describedby="participants-error" @enderror
                            @class(['form-input', 'resize-y', 'form-input-error' => $errors->has('participants')])>{{ old('participants') }}</textarea>

                        <x-form-error field="participants" />
                    </div>

                    <x-input-field name="jumlah_peserta" label="Jumlah Peserta" icon="users" type="number"
                        placeholder="Contoh: 25" inputmode="numeric" min="0" max="100000" :required="false"
                        hint="Boleh dikosongkan bila belum diketahui." />
                </div>

                <div class="flex flex-col-reverse gap-2 border-t border-zinc-100 bg-zinc-50/70 px-5 py-4 sm:flex-row sm:justify-end sm:px-6">
                    <button type="button" data-modal-close class="btn btn-secondary">Batal</button>

                    <button type="submit" data-modal-submit class="btn btn-primary">
                        <x-icon name="check-circle" class="size-4" />
                        Simpan Agenda
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
