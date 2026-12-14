import Swal from 'sweetalert2';
import { refreshDateDisplays } from './date-display';

/**
 * Pilihan tempat per jenis pinjaman. Opsi "Lainnya" selalu ditambahkan
 * terakhir dan memunculkan input bebas (tempat) atau keterangan (kendaraan).
 */
const TEMPAT_OPTIONS = {
    ruangan: ['Ki Hajar Dewantara', 'Dewi Sartika', 'Kartini'],
    kendaraan: ['Kijang Inova', 'Kijang LGX', 'Toyota Avanza', 'Pickup'],
};

const OPSI_LAINNYA = 'Lainnya';

/**
 * Modal tambah/edit agenda kegiatan.
 */
export function initAgendas() {
    const root = document.querySelector('[data-datatable="server"]');
    const modal = document.querySelector('[data-agenda-modal]');

    if (!root || !modal) {
        return;
    }

    const panel = modal.querySelector('[data-modal-panel]');
    const form = modal.querySelector('[data-agenda-form]');
    const methodInput = modal.querySelector('[data-method-input]');
    const title = modal.querySelector('[data-modal-title]');
    const description = modal.querySelector('[data-modal-description]');
    const submitLabel = modal.querySelector('[data-modal-submit]');
    const storeAction = form?.dataset.storeAction;
    const updateTemplate = form?.dataset.updateTemplate;

    if (!panel || !form || !storeAction || !updateTemplate) {
        return;
    }

    const fields = {
        date: form.querySelector('[name="date"]'),
        jam_mulai: form.querySelector('[data-agenda-jam-mulai]'),
        jam_selesai: form.querySelector('[data-agenda-jam-selesai]'),
        place: form.querySelector('[data-agenda-place-value]'),
        jenis_pinjaman: form.querySelector('[data-agenda-jenis]'),
        tujuan: form.querySelector('[name="tujuan"]'),
        keterangan: form.querySelector('[name="keterangan"]'),
        person_in_charge: form.querySelector('[name="person_in_charge"]'),
        participants: form.querySelector('[name="participants"]'),
        jumlah_peserta: form.querySelector('[name="jumlah_peserta"]'),
    };

    const tempatSelect = form.querySelector('[data-agenda-tempat-select]');
    const tempatCustom = form.querySelector('[data-agenda-tempat-custom]');
    const tempatLabel = modal.querySelector('[data-agenda-tempat-label]');
    const tempatHint = modal.querySelector('[data-agenda-tempat-hint]');
    const tujuanWrap = modal.querySelector('[data-agenda-tujuan-wrap]');
    const keteranganWrap = modal.querySelector('[data-agenda-keterangan-wrap]');
    const jamWrap = modal.querySelector('[data-agenda-jam-wrap]');
    const statusHint = modal.querySelector('[data-agenda-status-hint]');
    const bentrokBox = modal.querySelector('[data-agenda-bentrok]');
    const bentrokText = modal.querySelector('[data-agenda-bentrok-text]');

    // Pemakaian tempat pada tanggal terpilih (dari endpoint ketersediaan).
    let bookings = [];
    let currentId = null;
    let availabilityController = null;
    let availabilityTimeout = null;

    let lastFocused = null;

    /**
     * Rentang jam yang sedang diisi pengguna.
     */
    const jamTerpilih = () => ({
        mulai: fields.jam_mulai?.value ?? '',
        selesai: fields.jam_selesai?.value ?? '',
    });

    /**
     * Apakah sebuah pemakaian bentrok dengan jam yang sedang diisi?
     *
     * - Kendaraan: seluruh hari terpakai.
     * - Ruangan: hanya bila rentang jam beririsan. Tanpa jam (data lama)
     *   dianggap memakai seluruh hari.
     */
    const isBentrok = (booking) => {
        const jenis = fields.jenis_pinjaman?.value ?? '';

        if (jenis !== 'ruangan') {
            return true;
        }

        const { mulai, selesai } = jamTerpilih();

        if (mulai === '' || selesai === '' || mulai >= selesai) {
            return true;
        }

        if (!booking.jam_mulai || !booking.jam_selesai) {
            return true;
        }

        return booking.jam_mulai < selesai && booking.jam_selesai > mulai;
    };

    /**
     * Label pemakaian, mis. "08:00 – 12:30" atau "sepanjang hari".
     */
    const labelPemakaian = (booking) => {
        if (fields.jenis_pinjaman?.value === 'kendaraan') {
            return booking.status === 'dipinjam'
                ? `${booking.date ?? 'tanggal lain'} (dipinjam)`
                : (booking.date ?? 'sepanjang hari');
        }

        return booking.jam_mulai && booking.jam_selesai
            ? `${booking.jam_mulai} – ${booking.jam_selesai}`
            : 'sepanjang hari';
    };

    /**
     * Status pemakaian kendaraan saat ini berdasarkan data ketersediaan.
     *
     * - locked : kendaraan yang masih berstatus "dipinjam" (tanggal mana pun).
     * - booked : kendaraan yang sudah dipakai pada tanggal terpilih.
     */
    const vehicleState = () => {
        const locked = new Set();
        const booked = new Set();

        bookings.forEach((booking) => {
            if (booking.status === 'dipinjam') {
                locked.add(booking.place);
            }

            if (isBentrok(booking)) {
                booked.add(booking.place);
            }
        });

        return { locked, booked };
    };

    /**
     * Bangun ulang opsi dropdown tempat sesuai jenis pinjaman.
     *
     * Kendaraan yang sedang dipinjam atau sudah dipakai pada tanggal tersebut
     * tetap ditampilkan tetapi tidak dapat dipilih.
     */
    const buildTempatOptions = (jenis, preserve = '') => {
        if (!tempatSelect) {
            return;
        }

        const options = TEMPAT_OPTIONS[jenis] ?? [];
        const isKendaraan = jenis === 'kendaraan';
        const { locked, booked } = vehicleState();
        const current = tempatSelect.value;

        tempatSelect.replaceChildren();

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.hidden = true;
        placeholder.dataset.placeholder = '1';
        placeholder.textContent = isKendaraan ? 'Pilih kendaraan' : 'Pilih tempat';
        tempatSelect.appendChild(placeholder);

        const appendOption = (label) => {
            const option = document.createElement('option');
            option.value = label;
            option.textContent = label;
            tempatSelect.appendChild(option);

            return option;
        };

        options.forEach((label) => {
            const pemakaian = bookings.filter((booking) => booking.place === label);
            const terkunci = locked.has(label);
            const terpakai = booked.has(label);

            const option = appendOption(label);
            const disabled = isKendaraan ? (terkunci || terpakai) : terpakai;

            if (!disabled) {
                return;
            }

            option.disabled = true;

            if (isKendaraan && terkunci) {
                option.textContent = `${label} — sedang dipinjam`;
            } else {
                option.textContent = `${label} — dipakai ${pemakaian.map(labelPemakaian).join(', ')}`;
            }
        });

        // Opsi "Lainnya" selalu tersedia.
        appendOption(OPSI_LAINNYA);

        // Pertahankan pilihan selama opsinya masih tersedia.
        if (current !== '') {
            const match = Array.from(tempatSelect.options)
                .find((option) => option.value === current && !option.disabled);

            if (match) {
                tempatSelect.value = current;
            }
        }
    };

    /**
     * Sinkronkan UI bergantung jenis pinjaman & pilihan tempat.
     *
     * - ruangan   : dropdown ruangan; "Lainnya" -> input nama tempat bebas.
     * - kendaraan : dropdown kendaraan + tujuan; "Lainnya" -> input keterangan.
     * - lainnya   : input tempat bebas (tanpa dropdown/keterangan).
     */
    const syncTempat = ({ keepValue = false } = {}) => {
        const jenis = fields.jenis_pinjaman?.value ?? '';
        const hasJenis = jenis !== '';
        const hasDropdown = jenis === 'ruangan' || jenis === 'kendaraan';
        const isKendaraan = jenis === 'kendaraan';

        // Simpan pilihan dropdown sebelum opsinya dibangun ulang.
        const selected = tempatSelect?.value ?? '';
        const previous = (fields.place?.value ?? '').trim();
        const preserve = keepValue && previous !== '' ? previous : selected;

        buildTempatOptions(jenis, preserve);
        tempatSelect?.classList.toggle('hidden', !hasDropdown);

        if (tempatLabel) {
            tempatLabel.textContent = jenis === 'kendaraan' ? 'Kendaraan' : 'Tempat';
        }

        // Pulihkan pilihan dropdown yang sedang aktif / saat mode edit.
        if (hasDropdown) {
            const selectable = (value) => value !== ''
                && Array.from(tempatSelect.options)
                    .some((option) => option.value === value && !option.disabled);

            // Saat edit, nilai tersimpan lebih diutamakan daripada sisa pilihan
            // formulir sebelumnya.
            const preferred = keepValue && previous !== ''
                ? [previous, selected]
                : [selected, previous];

            let restored = preferred.some((value) => {
                if (!selectable(value)) {
                    return false;
                }

                tempatSelect.value = value;

                return true;
            });

            if (!restored
                && previous !== ''
                && selected === ''
                && keepValue
                && !TEMPAT_OPTIONS[jenis]?.includes(previous)
                && selectable(OPSI_LAINNYA)) {
                // Data lama di luar daftar dianggap memilih opsi "Lainnya".
                tempatSelect.value = OPSI_LAINNYA;

                if (tempatCustom && !tempatCustom.value) {
                    tempatCustom.value = previous;
                }

                restored = true;
            }

            if (!restored) {
                tempatSelect.value = '';
            }
        }

        const isLainnya = hasDropdown && tempatSelect?.value === OPSI_LAINNYA;

        // Input bebas hanya untuk jenis "Lainnya" dan ruangan "Lainnya".
        // Kendaraan "Lainnya" memakai kolom Keterangan, bukan input tempat.
        const showCustom = jenis === 'lainnya' || (jenis === 'ruangan' && isLainnya);

        tempatCustom?.classList.toggle('hidden', !showCustom);
        tempatCustom?.toggleAttribute('required', showCustom);

        if (fields.place) {
            fields.place.value = showCustom
                ? (tempatCustom?.value ?? '')
                : (tempatSelect?.value ?? '');
        }

        if (tempatHint) {
            if (!hasJenis) {
                tempatHint.textContent = 'Pilih jenis pinjaman terlebih dahulu.';
            } else if (jenis === 'lainnya') {
                tempatHint.textContent = 'Tulis nama tempat kegiatan.';
            } else if (jenis === 'ruangan') {
                tempatHint.textContent = isLainnya
                    ? 'Tulis nama ruangan karena memilih opsi Lainnya.'
                    : 'Pilih salah satu ruangan yang tersedia.';
            } else {
                tempatHint.textContent = 'Pilih kendaraan yang tersedia; isi Keterangan bila memilih Lainnya.';
            }
        }

        tujuanWrap?.classList.toggle('hidden', !isKendaraan);
        fields.tujuan?.toggleAttribute('required', isKendaraan);

        // Petunjuk status kendaraan hanya relevan untuk jenis kendaraan.
        statusHint?.classList.toggle('hidden', !isKendaraan);
        statusHint?.classList.toggle('flex', isKendaraan);

        keteranganWrap?.classList.toggle('hidden', !(jenis === 'kendaraan' && isLainnya));
        fields.keterangan?.toggleAttribute('required', jenis === 'kendaraan' && isLainnya);

        // Rentang jam hanya untuk peminjaman ruangan.
        const isRuangan = jenis === 'ruangan';
        jamWrap?.classList.toggle('hidden', !isRuangan);
        fields.jam_mulai?.toggleAttribute('required', isRuangan);
        fields.jam_selesai?.toggleAttribute('required', isRuangan);

        if (!isRuangan) {
            if (fields.jam_mulai) {
                fields.jam_mulai.value = '';
            }

            if (fields.jam_selesai) {
                fields.jam_selesai.value = '';
            }
        }

        updateBentrokWarning();
    };

    /**
     * Tampilkan peringatan bila tempat yang dipilih sudah dipakai.
     */
    const updateBentrokWarning = () => {
        if (!bentrokBox) {
            return;
        }

        const jenis = fields.jenis_pinjaman?.value ?? '';
        const tempat = (fields.place?.value ?? '').trim();
        const pemakaian = bookings.filter((booking) => booking.place === tempat);
        const bentrok = pemakaian.some((booking) => isBentrok(booking));

        bentrokBox.classList.toggle('hidden', !bentrok);
        bentrokBox.classList.toggle('flex', bentrok);

        if (bentrok && bentrokText) {
            const masihDipinjam = pemakaian.some((booking) => booking.status === 'dipinjam');

            bentrokText.textContent = jenis === 'kendaraan'
                ? (masihDipinjam
                    ? `Kendaraan "${tempat}" masih berstatus dipinjam (${pemakaian.map(labelPemakaian).join(', ')}). Ubah status peminjaman sebelumnya menjadi Tersedia terlebih dahulu.`
                    : `Kendaraan "${tempat}" sudah dipinjam pada tanggal ini (${pemakaian.map(labelPemakaian).join(', ')}). Pilih kendaraan lain atau tanggal lain.`)
                : `Ruangan "${tempat}" sudah dipakai pada rentang jam tersebut (${pemakaian.map(labelPemakaian).join(', ')}). Pilih jam atau ruangan lain.`;
        }
    };

    /**
     * Ambil daftar pemakaian tempat/kendaraan pada tanggal & jenis terpilih.
     *
     * Dipakai untuk menonaktifkan pilihan yang sudah dipinjam sehingga
     * pengguna tidak dapat memilih tempat yang sama (kendaraan: sepanjang
     * hari; ruangan: hanya bila jamnya beririsan).
     */
    const refreshAvailability = ({ immediate = false } = {}) => {
        const url = form.dataset.ketersediaanUrl;
        const tanggal = fields.date?.value ?? '';
        const jenis = fields.jenis_pinjaman?.value ?? '';

        window.clearTimeout(availabilityTimeout);

        const run = async () => {
            if (!url || tanggal === '' || !['ruangan', 'kendaraan'].includes(jenis)) {
                bookings = [];
                syncTempat({ keepValue: true });

                return;
            }

            availabilityController?.abort();
            availabilityController = new AbortController();

            const params = new URLSearchParams({ tanggal, jenis });

            if (currentId !== null) {
                params.set('kecuali', String(currentId));
            }

            try {
                const response = await fetch(`${url}?${params.toString()}`, {
                    headers: { Accept: 'application/json' },
                    signal: availabilityController.signal,
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const data = await response.json();
                bookings = Array.isArray(data.bookings) ? data.bookings : [];
            } catch (error) {
                if (error.name !== 'AbortError') {
                    bookings = [];
                }
            }

            syncTempat({ keepValue: true });
        };

        if (immediate) {
            run();

            return;
        }

        availabilityTimeout = window.setTimeout(run, 250);
    };

    const setMode = (mode) => {
        const isEdit = mode === 'edit';

        if (methodInput) {
            methodInput.value = isEdit ? 'PUT' : '';
            methodInput.disabled = !isEdit;
        }

        if (title) {
            title.textContent = isEdit ? 'Edit Agenda' : 'Tambah Agenda';
        }

        if (description) {
            description.textContent = isEdit
                ? 'Perbarui data agenda kegiatan.'
                : 'Catat kegiatan yang akan dilaksanakan.';
        }

        if (submitLabel) {
            submitLabel.lastChild.textContent = isEdit ? ' Perbarui Agenda' : ' Simpan Agenda';
        }
    };

    const open = () => {
        lastFocused = document.activeElement;
        modal.classList.remove('hidden');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('overflow-hidden');

        window.setTimeout(() => fields.date?.focus({ preventScroll: true }), 50);
    };

    const close = () => {
        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('overflow-hidden');

        if (lastFocused instanceof HTMLElement) {
            lastFocused.focus({ preventScroll: true });
        }
    };

    const openCreate = ({ reset = true } = {}) => {
        setMode('create');
        form.setAttribute('action', storeAction);
        currentId = null;

        if (reset) {
            form.reset();

            if (tempatCustom) {
                tempatCustom.value = '';
            }

            if (fields.place) {
                fields.place.value = '';
            }
        }

        syncTempat({ keepValue: !reset });
        refreshAvailability({ immediate: true });
        refreshDateDisplays();
        open();
    };

    const openEdit = (payload, { fill = true } = {}) => {
        setMode('edit');
        form.setAttribute('action', updateTemplate.replace('__ID__', String(payload?.id ?? '')));
        currentId = payload?.id != null ? Number(payload.id) : null;

        if (fill && payload) {
            Object.entries(fields).forEach(([key, field]) => {
                if (field) {
                    field.value = payload[key] ?? '';
                }
            });

            if (tempatCustom) {
                // Opsi "Lainnya" pada kendaraan memakai kolom Keterangan,
                // jadi input tempat bebas tidak boleh berisi teks "Lainnya".
                tempatCustom.value = payload?.place === OPSI_LAINNYA ? '' : (payload?.place ?? '');
            }
        }

        syncTempat({ keepValue: fill && Boolean(payload) });
        refreshAvailability({ immediate: true });
        refreshDateDisplays();
        open();
    };

    fields.jenis_pinjaman?.addEventListener('change', () => {
        if (tempatSelect) {
            tempatSelect.value = '';
        }

        if (tempatCustom) {
            tempatCustom.value = '';
        }

        if (fields.place) {
            fields.place.value = '';
        }

        syncTempat();
        refreshAvailability({ immediate: true });
    });

    // Tanggal menentukan pemakaian tempat pada hari tersebut.
    fields.date?.addEventListener('change', () => refreshAvailability({ immediate: true }));

    // Jam ruangan menentukan apakah sebuah ruangan masih tersedia.
    [fields.jam_mulai, fields.jam_selesai].forEach((input) => {
        input?.addEventListener('change', () => refreshAvailability({ immediate: true }));
        input?.addEventListener('input', () => refreshAvailability());
    });

    tempatSelect?.addEventListener('change', () => {
        if (tempatSelect.value === OPSI_LAINNYA && tempatCustom) {
            tempatCustom.value = '';
        }

        syncTempat();
    });

    tempatCustom?.addEventListener('input', () => {
        if (fields.place) {
            fields.place.value = tempatCustom.value;
        }
    });

    form.addEventListener('submit', () => {
        // Pastikan nilai final selalu terkirim sebelum formulir diproses.
        if (fields.place) {
            fields.place.value = tempatCustom && !tempatCustom.classList.contains('hidden')
                ? tempatCustom.value
                : (tempatSelect?.value ?? '');
        }
    });

    root.addEventListener('click', (event) => {
        const createButton = event.target.closest('[data-agenda-open="create"]');

        if (createButton) {
            event.preventDefault();
            openCreate();

            return;
        }

        const editButton = event.target.closest('[data-agenda-edit]');

        if (editButton) {
            event.preventDefault();

            try {
                openEdit(JSON.parse(editButton.dataset.agendaPayload ?? '{}'));
            } catch (error) {
                /* payload tidak valid: abaikan */
            }

            return;
        }

        const returnButton = event.target.closest('[data-agenda-return]');

        if (returnButton) {
            event.preventDefault();
            openReturn(returnButton);
        }
    });

    modal.querySelectorAll('[data-modal-close], [data-modal-backdrop]').forEach((button) => {
        button.addEventListener('click', close);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            close();
        }
    });

    modal.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab') {
            return;
        }

        const focusable = Array.from(
            panel.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select, textarea'),
        ).filter((element) => element.offsetParent !== null);

        if (focusable.length === 0) {
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });

    // Modal "Tandai Kendaraan Tersedia" (dipinjam -> tersedia).
    const returnModal = document.querySelector('[data-agenda-return-modal]');
    const returnForm = returnModal?.querySelector('[data-return-form]');
    const returnPlace = returnModal?.querySelector('[data-return-place]');
    const returnDateLabel = returnModal?.querySelector('[data-return-date]');
    const returnDateInput = returnModal?.querySelector('[name="tanggal_kembali"]');
    let returnFocused = null;

    const formatTanggal = (value) => {
        if (!value) {
            return '—';
        }

        const date = new Date(`${value}T00:00:00`);

        if (Number.isNaN(date.getTime())) {
            return value;
        }

        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(date);
    };

    const openReturn = (button) => {
        if (!returnModal || !returnForm) {
            return;
        }

        returnFocused = document.activeElement;
        returnForm.setAttribute('action', button.dataset.returnUrl ?? '');

        if (returnPlace) {
            returnPlace.textContent = button.dataset.place ?? '—';
        }

        if (returnDateLabel) {
            returnDateLabel.textContent = `Dipinjam pada ${formatTanggal(button.dataset.date)}`;
        }

        if (returnDateInput) {
            returnDateInput.value = button.dataset.date || new Date().toISOString().slice(0, 10);
        }

        returnModal.classList.remove('hidden');
        returnModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('overflow-hidden');

        window.setTimeout(() => returnDateInput?.focus({ preventScroll: true }), 50);
    };

    const closeReturn = () => {
        if (!returnModal) {
            return;
        }

        returnModal.classList.add('hidden');
        returnModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('overflow-hidden');

        if (returnFocused instanceof HTMLElement) {
            returnFocused.focus({ preventScroll: true });
        }
    };

    returnModal?.querySelectorAll('[data-return-close], [data-return-backdrop]').forEach((button) => {
        button.addEventListener('click', closeReturn);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && returnModal && !returnModal.classList.contains('hidden')) {
            closeReturn();
        }
    });

    // Penolakan permintaan: minta alasan (opsional) lalu kirim formulir.
    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement)
            || !form.matches('[data-agenda-reject]')
            || form.dataset.confirmed === 'true') {
            return;
        }

        event.preventDefault();

        Swal.fire({
            title: 'Tolak permintaan?',
            html: `<p class="text-sm text-zinc-600">Permintaan peminjaman <strong>${form.dataset.place ?? ''}</strong> pada ${form.dataset.date ?? '—'} akan ditolak.</p>`,
            input: 'textarea',
            inputLabel: 'Alasan penolakan (opsional)',
            inputPlaceholder: 'Contoh: jadwal bentrok dengan kegiatan lain',
            inputAttributes: { maxlength: 255 },
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, tolak',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#e11d48',
            cancelButtonColor: '#52525b',
            reverseButtons: true,
            focusCancel: true,
            customClass: {
                popup: 'rounded-2xl font-sans',
                confirmButton: 'rounded-xl',
                cancelButton: 'rounded-xl',
            },
        }).then((result) => {
            if (!result.isConfirmed) {
                return;
            }

            const note = form.querySelector('[name="review_note"]');

            if (note) {
                note.value = result.value ?? '';
            }

            form.dataset.confirmed = 'true';
            form.submit();
        });
    });

    const openForm = root.dataset.openForm;
    const openFormId = root.dataset.openFormId;

    if (openForm === 'create') {
        openCreate({ reset: false });
    } else if (openForm === 'edit' && openFormId) {
        openEdit({ id: openFormId }, { fill: false });
    }
}
