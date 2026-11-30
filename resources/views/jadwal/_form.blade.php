{{-- Modal tambah/edit jadwal kegiatan --}}
<div data-jadwal-modal class="fixed inset-0 z-[70] hidden" aria-hidden="true">
    <div data-modal-backdrop class="absolute inset-0 bg-zinc-950/60 backdrop-blur-sm"></div>

    <div class="relative flex min-h-full items-end justify-center p-4 sm:items-center">
        <div data-modal-panel role="dialog" aria-modal="true" aria-labelledby="jadwal-modal-title"
            class="max-h-[calc(100dvh-2rem)] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white shadow-2xl shadow-zinc-950/25">
            <div class="flex items-start justify-between gap-3 border-b border-zinc-100 px-5 py-4 sm:px-6">
                <div>
                    <h2 id="jadwal-modal-title" data-modal-title class="text-base font-bold text-zinc-900">
                        Tambah Jadwal Kegiatan
                    </h2>
                    <p data-modal-description class="mt-0.5 text-xs text-zinc-500">
                        Pegawai terpilih akan menerima notifikasi WhatsApp.
                    </p>
                </div>

                <button type="button" data-modal-close aria-label="Tutup formulir"
                    class="grid size-9 shrink-0 place-items-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700">
                    <x-icon name="x-mark" class="size-5" />
                </button>
            </div>

            <form data-jadwal-form method="POST" action="{{ route('jadwal-kegiatan.store') }}"
                data-store-action="{{ route('jadwal-kegiatan.store') }}"
                data-update-template="{{ route('jadwal-kegiatan.update', ['jadwal' => '__ID__']) }}">
                @csrf
                <input type="hidden" name="_method" value="" data-method-input disabled>

                <div class="space-y-4 px-5 py-5 sm:px-6">
                    {{-- Nama pegawai: multi select dengan pencarian. --}}
                    <div>
                        <label for="pegawai_ids" class="form-label">
                            <x-icon name="users" class="size-4 text-zinc-400" />
                            Nama Pegawai
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>

                        <select id="pegawai_ids" name="pegawai_ids[]" multiple required data-multiselect
                            data-placeholder="Pilih pegawai" data-search-placeholder="Cari nama pegawai..."
                            @error('pegawai_ids') aria-invalid="true" aria-describedby="pegawai_ids-error" @enderror
                            @class(['form-input', 'form-input-error' => $errors->has('pegawai_ids')])>
                            @foreach ($pegawaiOptions as $option)
                                <option value="{{ $option->id }}" data-label="{{ $option->pickerLabel() }}"
                                    @selected(in_array($option->id, old('pegawai_ids', []), true))>
                                    {{ $option->pickerLabel() }}
                                </option>
                            @endforeach
                        </select>

                        <p class="mt-1.5 text-xs text-zinc-400">
                            Ketik untuk mencari, klik nama pegawai untuk memilih lebih dari satu.
                            @if ($pegawaiOptions->isEmpty())
                                <span class="font-semibold text-rose-600">Belum ada data pegawai — tambahkan dulu di menu Data Pegawai.</span>
                            @endif
                        </p>

                        <x-form-error field="pegawai_ids" />
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="tanggal_kegiatan" class="form-label">
                                <x-icon name="calendar" class="size-4 text-zinc-400" />
                            Tanggal Kegiatan
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>

                        <input id="tanggal_kegiatan" name="tanggal_kegiatan" type="date"
                            value="{{ old('tanggal_kegiatan', now()->format('Y-m-d')) }}" required
                            data-date-display="jadwal-date-preview"
                            @error('tanggal_kegiatan') aria-invalid="true" aria-describedby="tanggal_kegiatan-error" @enderror
                            @class(['form-input', 'form-input-error' => $errors->has('tanggal_kegiatan')])>

                        <p class="mt-1.5 text-xs text-zinc-400">
                            Tampil sebagai
                            <span id="jadwal-date-preview" class="font-semibold text-zinc-700">—</span>
                        </p>

                        <x-form-error field="tanggal_kegiatan" />
                    </div>

                        <div>
                            <label for="jam" class="form-label">
                                <x-icon name="clock" class="size-4 text-zinc-400" />
                                Jam
                                <span class="text-rose-500" aria-hidden="true">*</span>
                            </label>

                            <input id="jam" name="jam" type="time" value="{{ old('jam', '08:00') }}" required
                                @error('jam') aria-invalid="true" aria-describedby="jam-error" @enderror
                                @class(['form-input', 'form-input-error' => $errors->has('jam')])>

                            <x-form-error field="jam" />
                        </div>
                    </div>

                    <x-input-field name="tempat" label="Tempat" icon="map-pin"
                        placeholder="Contoh: Ruang Rapat Utama" maxlength="150" />

                    <div>
                        <label for="acara" class="form-label">
                            <x-icon name="document-text" class="size-4 text-zinc-400" />
                            Acara
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>

                        <textarea id="acara" name="acara" rows="3" required maxlength="255"
                            placeholder="Contoh: Rapat koordinasi persiapan verifikasi data"
                            @error('acara') aria-invalid="true" aria-describedby="acara-error" @enderror
                            @class(['form-input', 'resize-y', 'form-input-error' => $errors->has('acara')])>{{ old('acara') }}</textarea>

                        <x-form-error field="acara" />
                    </div>

                    {{-- Penjelasan kapan notifikasi dikirim. --}}
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50/70 p-4">
                        <p class="flex items-center gap-1.5 text-[11px] font-semibold tracking-wide text-zinc-500 uppercase">
                            <x-icon name="bell" class="size-3.5" />
                            Jadwal Notifikasi WhatsApp
                        </p>

                        <ul class="mt-2 space-y-1 text-xs leading-relaxed text-zinc-600">
                            <li>
                                &bull; <span class="font-semibold text-zinc-800">Langsung</span> — dikirim saat jadwal
                                disimpan bila tanggal kegiatan setelah hari ini.
                            </li>
                            <li>
                                &bull; <span class="font-semibold text-zinc-800">Pengingat H-1</span> — otomatis dikirim
                                pukul
                                {{ str_pad((string) config('jadwal.notify_hour', 8), 2, '0', STR_PAD_LEFT) }}.{{ str_pad((string) config('jadwal.notify_minute', 0), 2, '0', STR_PAD_LEFT) }}
                                WIB bila tanggal kegiatan lebih dari hari ini + 1.
                            </li>
                        </ul>

                        <p class="mt-2 text-xs text-zinc-400">
                            Contoh: input hari ini, kegiatan besok &rarr; hanya notifikasi langsung.
                            Kegiatan 4 hari lagi &rarr; notifikasi langsung sekarang dan pengingat H-1.
                        </p>
                    </div>
                </div>

                <div class="flex flex-col-reverse gap-2 border-t border-zinc-100 bg-zinc-50/70 px-5 py-4 sm:flex-row sm:justify-end sm:px-6">
                    <button type="button" data-modal-close class="btn btn-secondary">Batal</button>

                    <button type="submit" data-modal-submit class="btn btn-primary">
                        <x-icon name="check-circle" class="size-4" />
                        Simpan Jadwal
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
