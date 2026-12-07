<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\LetterClassification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(User $user): string
    {
        return ApiToken::issue($user)['token'];
    }

    public function test_classification_search_keeps_the_parent_row(): void
    {
        $user = User::factory()->create();

        $parent = LetterClassification::create([
            'scope' => LetterClassification::SCOPE_PEMDA,
            'code' => '000',
            'name' => 'URUSAN UMUM',
            'parent_id' => null,
            'level' => 1,
            'sort_order' => 1,
        ]);

        LetterClassification::create([
            'scope' => LetterClassification::SCOPE_PEMDA,
            'code' => '010',
            'name' => 'Pemerintahan Daerah',
            'parent_id' => $parent->id,
            'level' => 2,
            'sort_order' => 2,
        ]);

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/klasifikasi?scope=pemda&q=Pemerintahan')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', '000')
            ->assertJsonPath('data.0.matched', false)
            ->assertJsonPath('data.1.code', '010')
            ->assertJsonPath('data.1.matched', true)
            ->assertJsonPath('data.1.level_label', 'Sub Kategori')
            ->assertJsonPath('filters.scope_label', 'Pemerintah Daerah');
    }

    public function test_meta_endpoint_returns_form_options(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/meta')
            ->assertOk()
            ->assertJsonPath('sifat.0.value', 'segera')
            ->assertJsonPath('jenis_pinjaman.0.value', 'ruangan')
            ->assertJsonPath('opsi_lainnya', 'Lainnya')
            ->assertJsonPath('tahun_berjalan', (int) now()->year)
            ->assertJsonStructure(['ruangan', 'kendaraan', 'status_pinjaman', 'tahun_surat_masuk']);
    }
}
