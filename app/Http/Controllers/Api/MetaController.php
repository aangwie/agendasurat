<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Models\IncomingLetter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class MetaController extends Controller
{
    /**
     * Pilihan isian untuk formulir aplikasi Android.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'sifat' => $this->options(IncomingLetter::SIFAT_OPTIONS),
            'jenis_pinjaman' => $this->options(Agenda::JENIS_PINJAMAN),
            'status_pinjaman' => $this->options(Agenda::STATUS_PINJAMAN),
            'ruangan' => Agenda::RUANGAN_OPTIONS,
            'kendaraan' => Agenda::KENDARAAN_OPTIONS,
            'opsi_lainnya' => Agenda::OPSI_LAINNYA,
            'tahun_surat_masuk' => IncomingLetter::availableYears(),
            'tahun_berjalan' => (int) now()->year,
        ]);
    }

    /**
     * Ubah peta nilai => label menjadi daftar {value, label}.
     *
     * @param  array<string, string>  $options
     * @return Collection<int, array{value: string, label: string}>
     */
    private function options(array $options): Collection
    {
        return collect($options)
            ->map(fn (string $label, string $value): array => [
                'value' => $value,
                'label' => $label,
            ])
            ->values();
    }
}
