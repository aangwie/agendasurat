<?php

namespace App\Http\Requests;

use App\Models\LetterNumberRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        $data = [
            'letter_prefix' => trim((string) $this->input('letter_prefix')),
            'subject' => trim((string) $this->input('subject')),
        ];

        if ($this->has('remove_attachment')) {
            $data['remove_attachment'] = $this->boolean('remove_attachment');
        }

        // Jenis surat hanya ditentukan saat membuat permintaan; saat mengubah,
        // jenis surat yang sudah tersimpan tidak ikut berubah.
        if (! $this->route('letterNumberRequest') instanceof LetterNumberRequest) {
            $data['letter_type'] = $this->input('letter_type', LetterNumberRequest::TYPE_OUTGOING);
        }

        $this->merge($data);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'letter_prefix' => [
                'required',
                'string',
                'max:50',
                // Sama seperti kode depan surat keluar: huruf/angka, titik, tanda hubung.
                'regex:/^[A-Za-z0-9][A-Za-z0-9.\-]*$/',
            ],
            'subject' => ['required', 'string', 'max:255'],
            'letter_date' => ['required', 'date'],
            // Lampiran surat opsional: gambar (foto kamera) atau PDF.
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'remove_attachment' => ['nullable', 'boolean'],
        ];

        if (! $this->route('letterNumberRequest') instanceof LetterNumberRequest) {
            $rules['letter_type'] = ['required', 'string', Rule::in(LetterNumberRequest::TYPES)];
        }

        return $rules;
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
            'attachment.file' => 'Lampiran gagal diunggah. Silakan pilih ulang berkas.',
            'attachment.mimes' => 'Lampiran harus berupa PDF atau gambar (JPG, PNG, WEBP).',
            'attachment.max' => 'Ukuran lampiran maksimal 10 MB.',
            'attachment.uploaded' => 'Lampiran gagal diunggah. Batas ukuran berkas pada server hosting '
                .'kemungkinan lebih kecil dari ukuran berkas ini.',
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
            'attachment' => 'lampiran surat',
        ];
    }
}
