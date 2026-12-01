<?php

namespace Database\Factories;

use App\Models\Agenda;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Agenda>
 */
class AgendaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $jenis = fake()->randomElement(array_keys(Agenda::JENIS_PINJAMAN));

        return [
            'date' => fake()->dateTimeBetween('-1 month', '+1 month')->format('Y-m-d'),
            'jenis_pinjaman' => $jenis,
            'status' => $jenis === 'kendaraan' ? Agenda::STATUS_TERSEDIA : null,
            'jam_mulai' => $jenis === 'ruangan' ? '08:00' : null,
            'jam_selesai' => $jenis === 'ruangan' ? '12:00' : null,
            'place' => match ($jenis) {
                'ruangan' => fake()->randomElement(Agenda::RUANGAN_OPTIONS),
                'kendaraan' => fake()->randomElement(Agenda::KENDARAAN_OPTIONS),
                default => fake()->randomElement([
                    'Gedung Karya Dharma',
                    'Ruang Rapat Utama',
                ]),
            },
            'tujuan' => $jenis === 'kendaraan'
                ? fake()->randomElement(['Kecamatan Sukamaju', 'Dinas Pendidikan Provinsi'])
                : null,
            'keterangan' => null,
            'person_in_charge' => fake()->name(),
            'participants' => fake()->randomElement([
                'Rapat koordinasi verifikasi data',
                'Sosialisasi kurikulum merdeka',
                'Monitoring dan evaluasi sekolah',
                'Panitia kegiatan',
            ]),
            'jumlah_peserta' => fake()->numberBetween(5, 80),
        ];
    }
}
