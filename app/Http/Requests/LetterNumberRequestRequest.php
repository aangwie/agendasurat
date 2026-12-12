<?php

namespace App\Http\Requests;

use App\Models\LetterNumberRequest;
use Illuminate\Foundation\Http\FormRequest;

class LetterNumberRequestRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $letterRequest = $this->route('letterNumberRequest');

        // Permintaan nomor surat hanya untuk akun non-administrator: administrator
        // menerbitkan nomor sendiri lewat formulir Surat Keluar. Saat mengubah,
        // hanya pemohon yang masih menunggu nomor yang diizinkan.
        if ($letterRequest instanceof LetterNumberRequest) {
            return $user !== null && $letterRequest->canBeEditedBy($user);
        }

        return $user !== null && ! $user->isAdmin();
    }

    /**
     * Normalize the input before validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'letter_prefix' => trim((string) $this->input('letter_prefix')),
            'subject' => trim((string) $this->input('subject')),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'letter_prefix' => [
                'required',
                'string',
                'max:50',
                // Sama seperti kode depan surat keluar: huruf/angka, titik, tanda hubung.
                'regex:/^[A-Za-z0-9][A-Za-z0-9.\-]*$/',
            ],
            'subject' => ['required', 'string', 'max:255'],
            'letter_date' => ['required', 'date'],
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
            'letter_prefix.required' => 'Nomor kode surat wajib diisi.',
            'letter_prefix.max' => 'Nomor kode surat maksimal 50 karakter.',
            'letter_prefix.regex' => 'Nomor kode hanya boleh berisi huruf, angka, titik, dan tanda hubung. Contoh: 800.1.11.1 atau 400.3.5.',
            'subject.required' => 'Uraian kegiatan wajib diisi.',
            'subject.max' => 'Uraian kegiatan maksimal 255 karakter.',
            'letter_date.required' => 'Tanggal surat wajib diisi.',
            'letter_date.date' => 'Tanggal surat tidak valid.',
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
            'letter_prefix' => 'nomor kode surat',
            'subject' => 'uraian kegiatan',
            'letter_date' => 'tanggal surat',
        ];
    }
}
