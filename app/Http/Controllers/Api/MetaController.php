<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Models\IncomingLetter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class MetaController extends Controller
{
    /**
     * Pilihan isian untuk formulir aplikasi Android.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'sifat' => $this->options(IncomingLetter::SIFAT_OPTIONS),
            'jenis_pinjaman' => $this->options(Agenda::JENIS_PINJAMAN),
            'status_pinjaman' => $this->options(Agenda::STATUS_PINJAMAN),
            'ruangan' => Agenda::RUANGAN_OPTIONS,
            'kendaraan' => Agenda::KENDARAAN_OPTIONS,
            'opsi_lainnya' => Agenda::OPSI_LAINNYA,
            'tahun_surat_masuk' => IncomingLetter::availableYears(),
            'tahun_berjalan' => (int) now()->year,
            'permissions' => [
                'is_admin' => (bool) $user?->isAdmin(),
                'can_manage_incoming_letters' => (bool) $user?->canManageIncomingLetters(),
                'can_manage_numbered_letters' => (bool) $user?->canManageNumberedLetters(),
                'can_manage_jadwal' => (bool) $user?->isAdmin(),
            ],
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
