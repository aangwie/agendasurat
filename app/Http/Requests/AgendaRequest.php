<?php

namespace App\Http\Requests;

use App\Models\Agenda;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AgendaRequest extends FormRequest
{
    /**
     * Apakah pengguna mengirim nilai status secara eksplisit.
     *
     * Dipakai agar perubahan lain pada kendaraan yang sudah tersedia tidak
     * memaksa pengisian tanggal kembali (data lama mungkin belum memilikinya).
     */
    private bool $statusProvided = false;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Normalize the input before validation.
     */
    protected function prepareForValidation(): void
    {
        $jenis = trim((string) $this->input('jenis_pinjaman'));
        $jenis = $jenis !== '' ? $jenis : null;

        // Status hanya relevan untuk kendaraan. Akun bidang tidak menentukan
        // status: permintaannya masih menunggu persetujuan, sehingga status
        // baru ditetapkan administrator saat menyetujui. Saat administrator
        // mengubah agenda yang sudah disetujui tanpa mengirim status, status
        // lama dipertahankan (termasuk tanggal kembali bila tersedia).
        $isAdmin = $this->user()?->isAdmin() ?? false;
        $existing = $this->route('agenda');
        $isPending = $existing instanceof Agenda && $existing->isPending();

        $status = trim((string) $this->input('status'));
        $this->statusProvided = $status !== '';

        if ($jenis === 'kendaraan' && $isAdmin && ! $isPending) {
            $status = $status !== '' ? $status : ($existing?->status ?? Agenda::STATUS_DIPINJAM);
        } else {
            $status = null;
        }

        // Tanggal kembali hanya berarti saat kendaraan berstatus tersedia.
        $tanggalKembali = trim((string) $this->input('tanggal_kembali'));

        if ($status === Agenda::STATUS_TERSEDIA && $tanggalKembali === '' && $existing?->tanggal_kembali !== null) {
            $tanggalKembali = $existing->tanggal_kembali->format('Y-m-d');
        }

        $place = trim((string) $this->input('place'));

        // Keterangan hanya relevan untuk kendaraan; tujuan hanya untuk kendaraan.
        $tujuan = trim((string) $this->input('tujuan'));
        $keterangan = trim((string) $this->input('keterangan'));

        // Rentang jam hanya dipakai untuk peminjaman ruangan.
        $jamMulai = trim((string) $this->input('jam_mulai'));
        $jamSelesai = trim((string) $this->input('jam_selesai'));

        $this->merge([
            'jenis_pinjaman' => $jenis,
            'status' => $status,
            'tanggal_kembali' => $jenis === 'kendaraan' && $status === Agenda::STATUS_TERSEDIA && $tanggalKembali !== ''
                ? $tanggalKembali
                : null,
            'place' => $place,
            'tujuan' => $tujuan !== '' ? $tujuan : null,
            'keterangan' => $keterangan !== '' ? $keterangan : null,
            'jam_mulai' => $jenis === 'ruangan' && $jamMulai !== '' ? $jamMulai : null,
            'jam_selesai' => $jenis === 'ruangan' && $jamSelesai !== '' ? $jamSelesai : null,
            'person_in_charge' => trim((string) $this->input('person_in_charge')),
            'participants' => trim((string) $this->input('participants')),
            'jumlah_peserta' => $this->input('jumlah_peserta') === '' || $this->input('jumlah_peserta') === null
                ? null
                : $this->input('jumlah_peserta'),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $jenis = $this->input('jenis_pinjaman');
        $status = $this->input('status');
        $place = (string) $this->input('place');
        $existing = $this->route('agenda');

        // Tanggal kembali wajib saat kendaraan diubah menjadi tersedia, tetapi
        // tidak dipaksakan ketika hanya memperbarui data lain pada kendaraan
        // yang memang sudah tersedia (mis. data lama tanpa tanggal kembali).
        $requiresTanggalKembali = $jenis === 'kendaraan'
            && $status === Agenda::STATUS_TERSEDIA
            && ($this->statusProvided
                || ! $existing instanceof Agenda
                || $existing->status !== Agenda::STATUS_TERSEDIA);

        // Nama tempat/kendaraan "Lainnya" wajib diisi pada kolom keterangan
        // hanya ketika pengguna memilih opsi "Lainnya".
        $isLainnya = $place === Agenda::OPSI_LAINNYA;

        return [
            'date' => ['required', 'date'],
            'jenis_pinjaman' => ['required', Rule::in(array_keys(Agenda::JENIS_PINJAMAN))],
            'status' => ['nullable', Rule::in(array_keys(Agenda::STATUS_PINJAMAN))],
            'tanggal_kembali' => [
                Rule::requiredIf($requiresTanggalKembali),
                'nullable',
                'date',
            ],
            'place' => [
                'required',
                'string',
                'max:150',
                // Untuk ruangan, opsi "Lainnya" harus disertai nama ruangan
                // (diisi pada input tempat), sehingga nilai mentah "Lainnya"
                // tidak boleh tersimpan apa adanya.
                function (string $attribute, mixed $value, Closure $fail) use ($jenis): void {
                    if ($jenis === 'ruangan' && $value === Agenda::OPSI_LAINNYA) {
                        $fail('Tulis nama ruangan karena memilih opsi Lainnya.');
                    }
                },
            ],
            'tujuan' => [
                Rule::requiredIf($jenis === 'kendaraan'),
                'nullable',
                'string',
                'max:150',
            ],
            'keterangan' => [
                Rule::requiredIf($jenis === 'kendaraan' && $isLainnya),
                'nullable',
                'string',
                'max:255',
            ],
            'jam_mulai' => [
                Rule::requiredIf($jenis === 'ruangan'),
                'nullable',
                'date_format:H:i',
            ],
            'jam_selesai' => [
                Rule::requiredIf($jenis === 'ruangan'),
                'nullable',
                'date_format:H:i',
                'after:jam_mulai',
            ],
            'person_in_charge' => ['required', 'string', 'max:150'],
            'participants' => ['required', 'string', 'max:255'],
            'jumlah_peserta' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /**
     * Get custom validation messages in Indonesian.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.required' => 'Tanggal wajib diisi.',
            'date.date' => 'Tanggal tidak valid.',
            'jenis_pinjaman.required' => 'Jenis pinjaman wajib dipilih.',
            'jenis_pinjaman.in' => 'Jenis pinjaman tidak valid.',
            'status.in' => 'Status kendaraan tidak valid.',
            'tanggal_kembali.required' => 'Tanggal kembali wajib diisi bila kendaraan berstatus Tersedia.',
            'tanggal_kembali.date' => 'Tanggal kembali tidak valid.',
            'place.required' => 'Tempat wajib diisi.',
            'place.max' => 'Tempat maksimal 150 karakter.',
            'tujuan.required' => 'Tujuan wajib diisi bila memilih kendaraan.',
            'tujuan.max' => 'Tujuan maksimal 150 karakter.',
            'keterangan.required' => 'Keterangan wajib diisi bila memilih kendaraan "Lainnya".',
            'keterangan.max' => 'Keterangan maksimal 255 karakter.',
            'jam_mulai.required' => 'Jam mulai wajib diisi untuk peminjaman ruangan.',
            'jam_mulai.date_format' => 'Format jam mulai tidak valid. Gunakan HH:MM.',
            'jam_selesai.required' => 'Jam selesai wajib diisi untuk peminjaman ruangan.',
            'jam_selesai.date_format' => 'Format jam selesai tidak valid. Gunakan HH:MM.',
            'jam_selesai.after' => 'Jam selesai harus setelah jam mulai.',
            'person_in_charge.required' => 'Penanggung jawab wajib diisi.',
            'person_in_charge.max' => 'Penanggung jawab maksimal 150 karakter.',
            'participants.required' => 'Kegiatan wajib diisi.',
            'participants.max' => 'Kegiatan maksimal 255 karakter.',
            'jumlah_peserta.integer' => 'Jumlah peserta harus berupa angka.',
            'jumlah_peserta.min' => 'Jumlah peserta tidak boleh negatif.',
            'jumlah_peserta.max' => 'Jumlah peserta terlalu besar.',
        ];
    }

    /**
     * Get custom attribute names in Indonesian.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'date' => 'tanggal',
            'jenis_pinjaman' => 'jenis pinjaman',
            'status' => 'status kendaraan',
            'tanggal_kembali' => 'tanggal kembali',
            'place' => 'tempat',
            'tujuan' => 'tujuan',
            'keterangan' => 'keterangan',
            'jam_mulai' => 'jam mulai',
            'jam_selesai' => 'jam selesai',
            'person_in_charge' => 'penanggung jawab',
            'participants' => 'kegiatan',
            'jumlah_peserta' => 'jumlah peserta',
        ];
    }

    /**
     * Cek bentrok pemakaian tempat/kendaraan setelah validasi dasar lolos.
     *
     * - Kendaraan: tidak boleh dipakai lagi pada tanggal yang sama.
     * - Ruangan: tidak boleh beririsan jamnya; boleh dipinjam lagi setelah
     *   jam selesai pemakaian sebelumnya pada tanggal yang sama.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $agenda = $this->route('agenda');

            $bentrok = Agenda::bentrok(
                (string) $this->input('date'),
                $this->input('jenis_pinjaman'),
                (string) $this->input('place'),
                $this->input('jam_mulai'),
                $this->input('jam_selesai'),
                $agenda?->id,
            );

            if ($bentrok === null) {
                return;
            }

            $jenis = (string) $this->input('jenis_pinjaman');

            if ($jenis === 'kendaraan') {
                $masihDipinjam = $bentrok->status === Agenda::STATUS_DIPINJAM;

                $validator->errors()->add(
                    'place',
                    $masihDipinjam
                        ? 'Kendaraan ini masih berstatus dipinjam ('.$bentrok->participants.') sehingga belum bisa dipinjam. '
                            .'Ubah status peminjaman sebelumnya menjadi Tersedia terlebih dahulu.'
                        : 'Kendaraan ini sudah dipinjam pada tanggal tersebut ('.$bentrok->participants.'). '
                            .'Pilih kendaraan lain atau tanggal lain.',
                );

                return;
            }

            $validator->errors()->add(
                'jam_mulai',
                'Ruangan ini sudah dipakai pukul '.$bentrok->jamRangeLabel()
                .' pada tanggal tersebut ('.$bentrok->participants.'). '
                .'Pilih jam atau ruangan lain.',
            );
        });
    }

    /**
     * Reopen the create/edit modal after a validation failure.
     */
    protected function failedValidation(Validator $validator): void
    {
        // Hanya permintaan dari halaman web (memiliki sesi) yang membuka ulang
        // modal; permintaan API Android langsung menerima respons 422 JSON.
        if ($this->hasSession()) {
            $agenda = $this->route('agenda');

            session()->flash('open_form', $agenda ? 'edit' : 'create');

            if ($agenda) {
                session()->flash('open_form_id', $agenda->id);
            }
        }

        parent::failedValidation($validator);
    }
}
