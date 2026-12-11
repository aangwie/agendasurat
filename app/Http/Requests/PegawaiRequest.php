<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PegawaiRequest extends FormRequest
{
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
        $phone = preg_replace('/[\s\-().]/', '', (string) $this->input('nomor_hp'));

        $this->merge([
            'nama' => trim((string) $this->input('nama')),
            'nip' => preg_replace('/\s+/', '', (string) $this->input('nip')),
            'jabatan' => trim((string) $this->input('jabatan')) ?: null,
            'nomor_hp' => $phone === '' ? null : $phone,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $pegawai = $this->route('pegawai');

        return [
            'nama' => ['required', 'string', 'max:150'],
            'nip' => [
                'required',
                'string',
                'max:30',
                'regex:/^[0-9]+$/',
                Rule::unique('pegawais', 'nip')->ignore($pegawai?->id),
            ],
            'jabatan' => ['nullable', 'string', 'max:150'],
            // Bidang diambil dari data pengguna, sehingga akun bidang wajib ada.
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'nomor_hp' => ['nullable', 'string', 'regex:/^(\+62|62|0)8[0-9]{7,13}$/'],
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
            'nama.required' => 'Nama pegawai wajib diisi.',
            'nama.max' => 'Nama pegawai maksimal 150 karakter.',
            'nip.required' => 'NIP wajib diisi.',
            'nip.regex' => 'NIP hanya boleh berisi angka.',
            'nip.unique' => 'NIP tersebut sudah dipakai pegawai lain.',
            'jabatan.max' => 'Jabatan maksimal 150 karakter.',
            'user_id.required' => 'Bidang wajib dipilih.',
            'user_id.exists' => 'Bidang yang dipilih tidak ditemukan.',
            'nomor_hp.regex' => 'No HP tidak valid. Contoh: 081234567890.',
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
            'nama' => 'nama pegawai',
            'nip' => 'NIP',
            'jabatan' => 'jabatan',
            'user_id' => 'bidang',
            'nomor_hp' => 'no HP',
        ];
    }

    /**
     * Reopen the create/edit modal after a validation failure.
     */
    protected function failedValidation(Validator $validator): void
    {
        $pegawai = $this->route('pegawai');

        // Permintaan API Android tidak memiliki sesi; cukup kirim 422 JSON.
        if ($this->hasSession()) {
            session()->flash('open_form', $pegawai ? 'edit' : 'create');

            if ($pegawai) {
                session()->flash('open_form_id', $pegawai->id);
            }
        }

        parent::failedValidation($validator);
    }
}
