/**
 * Permintaan nomor surat keluar (khusus akun non-administrator).
 *
 * Menampilkan popup SweetAlert2 berisi nomor kode (mis. 800.1.11.1 atau
 * 400.3.5), uraian kegiatan, dan tanggal surat. Kode bidang diambil otomatis
 * dari akun pemohon sehingga administrator langsung tahu bidang peminta.
 */
const SWAL_STYLE = {
    popup: 'rounded-2xl font-sans',
    confirmButton: 'rounded-xl',
    cancelButton: 'rounded-xl',
    input: 'form-input',
};

const escapeHtml = (value) =>
    String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');

export function initLetterNumberRequests() {
    const modal = document.querySelector('[data-request-number-modal]');

    if (!modal || !window.Swal) {
        return;
    }

    const storeUrl = modal.dataset.storeUrl;
    const updateTemplate = modal.dataset.updateTemplate ?? '';
    const bidangName = modal.dataset.bidangName ?? '';
    const kodeBidang = (modal.dataset.kodeBidang ?? '').trim();
    const defaultDate = modal.dataset.defaultDate ?? '';
    const letterType = (modal.dataset.letterType ?? 'outgoing').trim() || 'outgoing';

    if (!storeUrl) {
        return;
    }

    /**
     * @param {{id?: number, letter_prefix?: string, subject?: string, letter_date?: string, update_url?: string}|null} request
     */
    const openPopup = async (request = null) => {
        const isEdit = Boolean(request?.id);
        const initialPrefix = escapeHtml(request?.letter_prefix ?? '');
        const initialSubject = escapeHtml(request?.subject ?? '');
        const initialDate = escapeHtml(request?.letter_date ?? defaultDate);
        const existingAttachment = isEdit ? (request?.attachment_name ?? '') : '';
        const hadAttachment = existingAttachment !== '';

        let attachmentFile = null;

        const { value: formValues } = await window.Swal.fire({
            title: isEdit ? 'Edit Permintaan Nomor Surat' : 'Request Nomor Surat',
            width: '34rem',
            html: `
                <p class="mb-4 text-left text-xs leading-relaxed text-zinc-500">
                    ${isEdit
                        ? 'Perbarui nomor kode, uraian kegiatan, atau tanggal surat selama nomor belum diterbitkan.'
                        : 'Nomor surat akan diterbitkan oleh administrator. Anda akan menerima notifikasi WhatsApp setelah nomornya terbit.'}
                </p>

                <div class="space-y-3 text-left">
                    <div>
                        <label for="request-letter-prefix" class="form-label">
                            Nomor Kode <span class="text-rose-500">*</span>
                        </label>
                        <input id="request-letter-prefix" class="swal2-input form-input"
                            placeholder="Contoh: 800.1.11.1 atau 400.3.5" autocomplete="off"
                            value="${initialPrefix}">
                    </div>

                    <div>
                        <label for="request-subject" class="form-label">
                            Uraian Kegiatan <span class="text-rose-500">*</span>
                        </label>
                        <textarea id="request-subject" rows="3" class="swal2-textarea form-input"
                            maxlength="255" placeholder="Ringkasan kegiatan surat">${initialSubject}</textarea>
                    </div>

                    <div>
                        <label for="request-letter-date" class="form-label">
                            Tanggal Surat <span class="text-rose-500">*</span>
                        </label>
                        <input id="request-letter-date" type="date" class="swal2-input form-input"
                            value="${initialDate}">
                    </div>

                    <div>
                        <p class="form-label">Lampiran Surat <span class="font-normal text-zinc-400">(opsional)</span></p>
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs font-semibold text-zinc-700">
                                <span>Pilih Gambar/PDF</span>
                                <input id="request-attachment" type="file"
                                    accept="image/*,application/pdf" class="sr-only">
                            </label>
                            <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs font-semibold text-zinc-700">
                                <span>Ambil Foto</span>
                                <input id="request-attachment-camera" type="file"
                                    accept="image/*" capture="environment" class="sr-only">
                            </label>
                        </div>
                        <p id="request-attachment-name" class="mt-1 text-[11px] text-zinc-500"></p>
                        ${hadAttachment
                            ? `<label class="mt-2 flex items-center gap-2 text-xs text-rose-600">
                                <input id="request-remove-attachment" type="checkbox">
                                Hapus lampiran lama (${escapeHtml(existingAttachment)})
                            </label>`
                            : ''}
                    </div>

                    <div>
                        <p class="form-label">Bidang</p>
                        <div class="flex items-center gap-2 rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-700">
                            <span class="min-w-0 truncate font-medium">${escapeHtml(bidangName)}</span>
                            <span class="ml-auto shrink-0 rounded-md bg-zinc-900 px-2 py-0.5 font-mono text-[11px] font-semibold text-white">
                                ${escapeHtml(kodeBidang || '—')}
                            </span>
                        </div>
                    </div>
                </div>
            `,
            focusConfirm: false,
            showCancelButton: true,
            confirmButtonText: isEdit ? 'Simpan Perubahan' : 'Kirim Permintaan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#e11d48',
            cancelButtonColor: '#52525b',
            reverseButtons: true,
            customClass: SWAL_STYLE,
            didOpen: () => {
                const storageInput = document.getElementById('request-attachment');
                const cameraInput = document.getElementById('request-attachment-camera');
                const nameLabel = document.getElementById('request-attachment-name');
                const removeCheckbox = document.getElementById('request-remove-attachment');

                const describe = (file) => {
                    if (nameLabel === null) {
                        return;
                    }

                    if (file) {
                        const sizeKb = Math.max(1, Math.ceil(file.size / 1024));

                        nameLabel.textContent = `${file.name} (${sizeKb} KB)`;

                        return;
                    }

                    nameLabel.textContent = hadAttachment
                        ? `Lampiran lama: ${existingAttachment}`
                        : 'Belum ada lampiran.';
                };

                const chooseFile = (file) => {
                    attachmentFile = file;
                    describe(file);
                };

                describe(null);

                storageInput?.addEventListener('change', () => {
                    const file = storageInput.files?.[0] ?? null;

                    if (file) {
                        if (cameraInput) {
                            cameraInput.value = '';
                        }

                        if (removeCheckbox) {
                            removeCheckbox.checked = false;
                        }

                        chooseFile(file);
                    }
                });

                cameraInput?.addEventListener('change', () => {
                    const file = cameraInput.files?.[0] ?? null;

                    if (file) {
                        if (storageInput) {
                            storageInput.value = '';
                        }

                        if (removeCheckbox) {
                            removeCheckbox.checked = false;
                        }

                        chooseFile(file);
                    }
                });

                removeCheckbox?.addEventListener('change', () => {
                    if (removeCheckbox.checked) {
                        attachmentFile = null;

                        if (storageInput) {
                            storageInput.value = '';
                        }

                        if (cameraInput) {
                            cameraInput.value = '';
                        }

                        if (nameLabel) {
                            nameLabel.textContent = 'Lampiran lama akan dihapus.';
                        }
                    } else {
                        describe(null);
                    }
                });
            },
            preConfirm: () => {
                const letterPrefix = document.getElementById('request-letter-prefix')?.value.trim() ?? '';
                const subject = document.getElementById('request-subject')?.value.trim() ?? '';
                const letterDate = document.getElementById('request-letter-date')?.value ?? '';
                const removeCheckbox = document.getElementById('request-remove-attachment');

                if (letterPrefix === '') {
                    window.Swal.showValidationMessage('Nomor kode surat wajib diisi.');

                    return false;
                }

                if (!/^[A-Za-z0-9][A-Za-z0-9.-]*$/.test(letterPrefix)) {
                    window.Swal.showValidationMessage(
                        'Nomor kode hanya boleh berisi huruf, angka, titik, dan tanda hubung.',
                    );

                    return false;
                }

                if (subject === '') {
                    window.Swal.showValidationMessage('Uraian kegiatan wajib diisi.');

                    return false;
                }

                if (letterDate === '') {
                    window.Swal.showValidationMessage('Tanggal surat wajib diisi.');

                    return false;
                }

                if (attachmentFile && attachmentFile.size > 10 * 1024 * 1024) {
                    window.Swal.showValidationMessage('Ukuran lampiran maksimal 10 MB.');

                    return false;
                }

                return {
                    letter_prefix: letterPrefix,
                    subject,
                    letter_date: letterDate,
                    file: attachmentFile,
                    remove_attachment: Boolean(removeCheckbox?.checked),
                };
            },
        });

        if (!formValues) {
            return;
        }

        const endpoint = isEdit
            ? (request.update_url || updateTemplate.replace('__ID__', String(request.id)))
            : storeUrl;

        const formData = new FormData();
        formData.append('letter_prefix', formValues.letter_prefix);
        formData.append('subject', formValues.subject);
        formData.append('letter_date', formValues.letter_date);

        // Jenis surat hanya dikirim saat membuat permintaan baru.
        if (!isEdit) {
            formData.append('letter_type', letterType);
        } else {
            // PHP tidak mengurai berkas pada PUT multipart; gunakan POST + _method.
            formData.append('_method', 'PUT');
        }

        if (formValues.remove_attachment) {
            formData.append('remove_attachment', '1');
        }

        if (formValues.file instanceof File) {
            formData.append('attachment', formValues.file);
        }

        try {
            window.Swal.fire({
                title: isEdit ? 'Menyimpan perubahan…' : 'Mengirim permintaan…',
                allowOutsideClick: false,
                didOpen: () => window.Swal.showLoading(),
            });

            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: formData,
            });

            const data = await response.json().catch(() => ({}));

            if (response.status === 422) {
                const firstError = Object.values(data?.errors ?? {}).flat()[0];

                window.Swal.fire({
                    icon: 'error',
                    title: 'Periksa kembali isian',
                    text: firstError ?? 'Data permintaan belum lengkap.',
                    confirmButtonColor: '#e11d48',
                    customClass: SWAL_STYLE,
                });

                return;
            }

            if (!response.ok) {
                window.Swal.fire({
                    icon: 'error',
                    title: isEdit ? 'Gagal menyimpan' : 'Gagal mengirim',
                    text: data?.message
                        ?? (isEdit
                            ? 'Perubahan permintaan gagal disimpan. Coba lagi.'
                            : 'Permintaan nomor surat gagal dikirim. Coba lagi.'),
                    confirmButtonColor: '#e11d48',
                    customClass: SWAL_STYLE,
                });

                return;
            }

            window.Swal.fire({
                icon: 'success',
                title: isEdit ? 'Permintaan diperbarui' : 'Permintaan terkirim',
                text: data?.message ?? 'Administrator akan menerbitkan nomor surat Anda.',
                confirmButtonText: 'Muat ulang',
                confirmButtonColor: '#e11d48',
                customClass: SWAL_STYLE,
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.reload();
                }
            });
        } catch (error) {
            window.Swal.fire({
                icon: 'error',
                title: 'Koneksi bermasalah',
                text: isEdit
                    ? 'Perubahan permintaan gagal disimpan. Periksa jaringan lalu coba lagi.'
                    : 'Permintaan nomor surat gagal dikirim. Periksa jaringan lalu coba lagi.',
                confirmButtonColor: '#e11d48',
                customClass: SWAL_STYLE,
            });
        }
    };

    document.addEventListener('click', (event) => {
        const editButton = event.target.closest('[data-request-number-edit]');

        if (editButton) {
            event.preventDefault();

            let payload = null;

            try {
                payload = JSON.parse(editButton.dataset.requestPayload ?? '{}');
            } catch (error) {
                payload = null;
            }

            if (payload?.id) {
                openPopup(payload);
            }

            return;
        }

        if (event.target.closest('[data-request-number-open]')) {
            event.preventDefault();
            openPopup();
        }
    });
}
