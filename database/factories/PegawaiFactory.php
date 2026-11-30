<?php

namespace Database\Factories;

use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pegawai>
 */
class PegawaiFactory extends Factory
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
            'nama' => fake()->name(),
            'nip' => fake()->unique()->numerify('19##############'),
            'jabatan' => fake()->randomElement([
                'Kepala Bidang',
                'Analis Kepegawaian',
                'Staf Tata Usaha',
                'Pengelola Arsip',
            ]),
            'nomor_hp' => fake()->numerify('08##########'),
        ];
    }
}
