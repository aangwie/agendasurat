<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class JadwalKegiatanRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    /**
     * Normalize the input before validation.
     */
    protected function prepareForValidation(): void
    {
        $pegawai = $this->input('pegawai_ids');

        if (is_string($pegawai)) {
            $pegawai = array_filter(array_map('trim', explode(',', $pegawai)), static fn (string $id): bool => $id !== '');
        }

        if (is_array($pegawai)) {
            $pegawai = array_values(array_unique(array_map('intval', $pegawai)));
        }

        $this->merge([
            'acara' => trim((string) $this->input('acara')),
            'tempat' => trim((string) $this->input('tempat')),
            'jam' => trim((string) $this->input('jam')) ?: null,
            'pegawai_ids' => $pegawai,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'acara' => ['required', 'string', 'max:255'],
            'tanggal_kegiatan' => ['required', 'date'],
            'jam' => ['nullable', 'date_format:H:i'],
            'tempat' => ['required', 'string', 'max:150'],
            'pegawai_ids' => ['required', 'array', 'min:1'],
            'pegawai_ids.*' => ['integer', 'distinct', 'exists:pegawais,id'],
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
            'acara.required' => 'Nama acara wajib diisi.',
            'acara.max' => 'Nama acara maksimal 255 karakter.',
            'tanggal_kegiatan.required' => 'Tanggal kegiatan wajib diisi.',
            'tanggal_kegiatan.date' => 'Tanggal kegiatan tidak valid.',
            'jam.date_format' => 'Format jam tidak valid. Gunakan HH:MM.',
            'tempat.required' => 'Tempat wajib diisi.',
            'tempat.max' => 'Tempat maksimal 150 karakter.',
            'pegawai_ids.required' => 'Pilih minimal satu pegawai.',
            'pegawai_ids.min' => 'Pilih minimal satu pegawai.',
            'pegawai_ids.*.exists' => 'Pegawai yang dipilih tidak ditemukan.',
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
            'acara' => 'acara',
            'tanggal_kegiatan' => 'tanggal kegiatan',
            'jam' => 'jam',
            'tempat' => 'tempat',
            'pegawai_ids' => 'pegawai',
        ];
    }

    /**
     * Reopen the create/edit modal after a validation failure.
     */
    protected function failedValidation(Validator $validator): void
    {
        // Hanya permintaan dari halaman web (memiliki sesi) yang membuka ulang
        // modal; permintaan API Android langsung menerima respons 422 JSON.
        if ($this->hasSession()) {
            $jadwal = $this->route('jadwal');

            session()->flash('open_form', $jadwal ? 'edit' : 'create');

            if ($jadwal) {
                session()->flash('open_form_id', $jadwal->id);
            }
        }

        parent::failedValidation($validator);
    }
}
