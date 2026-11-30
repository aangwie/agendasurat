<?php

namespace Database\Factories;

use App\Models\JadwalKegiatan;
use App\Models\JadwalNotifikasi;
use App\Models\Pegawai;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JadwalNotifikasi>
 */
class JadwalNotifikasiFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'jadwal_kegiatan_id' => JadwalKegiatan::factory(),
            'pegawai_id' => Pegawai::factory(),
            'jenis' => JadwalNotifikasi::JENIS_LANGSUNG,
            'jadwal_kirim' => now(),
            'status' => JadwalNotifikasi::STATUS_PENDING,
            'nomor_hp' => '6281234567890',
        ];
    }
}
