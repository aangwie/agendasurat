<?php

namespace Database\Factories;

use App\Models\LetterNumberRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LetterNumberRequest>
 */
class LetterNumberRequestFactory extends Factory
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
            'kode_bidang' => '408.37.06',
            'bidang_name' => 'Bidang Pendidik dan Tenaga Kependidikan (PTK)',
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => now()->toDateString(),
            'status' => LetterNumberRequest::STATUS_PENDING,
        ];
    }

    /**
     * Permintaan yang sudah diterbitkan nomornya.
     */
    public function fulfilled(): static
    {
        return $this->state(fn (): array => [
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'fulfilled_at' => now(),
        ]);
    }
}
