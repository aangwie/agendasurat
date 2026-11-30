<?php

namespace Database\Factories;

use App\Models\JadwalKegiatan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JadwalKegiatan>
 */
class JadwalKegiatanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'acara' => fake()->randomElement([
                'Rapat Koordinasi Bidang',
                'Sosialisasi Kurikulum',
                'Monitoring Sekolah',
                'Verifikasi Dokumen Anggaran',
            ]),
            'tanggal_kegiatan' => fake()->dateTimeBetween('+1 day', '+1 month')->format('Y-m-d'),
            'jam' => fake()->randomElement(['08:00', '09:30', '13:00', '14:30']),
            'tempat' => fake()->randomElement([
                'Ruang Rapat Utama',
                'Aula Dinas Pendidikan',
                'Gedung Karya Dharma',
            ]),
        ];
    }
}
