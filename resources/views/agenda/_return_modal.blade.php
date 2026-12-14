{{-- Modal tandai kendaraan kembali (status dipinjam -> tersedia) --}}
<div data-agenda-return-modal class="fixed inset-0 z-[70] hidden" aria-hidden="true">
    <div data-return-backdrop class="absolute inset-0 bg-zinc-950/60 backdrop-blur-sm"></div>

    <div class="relative flex min-h-full items-end justify-center p-4 sm:items-center">
        <div data-return-panel role="dialog" aria-modal="true" aria-labelledby="agenda-return-title"
            class="w-full max-w-md rounded-2xl bg-white shadow-2xl shadow-zinc-950/25">
            <div class="flex items-start justify-between gap-3 border-b border-zinc-100 px-5 py-4">
                <div>
                    <h2 id="agenda-return-title" class="text-base font-bold text-zinc-900">
                        Tandai Kendaraan Tersedia
                    </h2>
                    <p class="mt-0.5 text-xs text-zinc-500">
                        Catat tanggal kendaraan dikembalikan. Setelah tersedia, kendaraan dapat dipinjam lagi.
                    </p>
                </div>

                <button type="button" data-return-close aria-label="Tutup formulir"
                    class="grid size-9 shrink-0 place-items-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700">
                    <x-icon name="x-mark" class="size-5" />
                </button>
            </div>

            <form method="POST" action="" data-return-form>
                @csrf

                <div class="space-y-4 px-5 py-5">
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm">
                        <p class="font-semibold text-zinc-900" data-return-place>—</p>
                        <p class="text-xs text-zinc-500" data-return-date>—</p>
                    </div>

                    <div>
                        <label for="agenda-tanggal-kembali" class="form-label">
                            <x-icon name="calendar" class="size-4 text-zinc-400" />
                            Tanggal Kembali
                            <span class="text-rose-500" aria-hidden="true">*</span>
                        </label>

                        <input id="agenda-tanggal-kembali" name="tanggal_kembali" type="date"
                            value="{{ now()->format('Y-m-d') }}" required class="form-input">
                    </div>
                </div>

                <div class="flex flex-col-reverse gap-2 border-t border-zinc-100 bg-zinc-50/70 px-5 py-4 sm:flex-row sm:justify-end">
                    <button type="button" data-return-close class="btn btn-secondary">Batal</button>

                    <button type="submit" class="btn btn-primary">
                        <x-icon name="check-circle" class="size-4" />
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
