<?php

namespace Tests\Feature;

use App\Models\KodeWilayah;
use App\Models\User;
use Database\Seeders\KodeWilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KodeWilayahTest extends TestCase
{
    use RefreshDatabase;

    private function seedTree(): void
    {
        $root = KodeWilayah::create([
            'code' => '408', 'name' => 'Pemerintah Kabupaten Pacitan', 'level' => 1, 'sort_order' => 1,
        ]);

        $group = KodeWilayah::create([
            'code' => 'D', 'name' => 'Kelompok Kecamatan/Kelurahan/Desa',
            'parent_id' => $root->id, 'level' => 2, 'sort_order' => 2,
        ]);

        $kecamatan = KodeWilayah::create([
            'code' => '408.61', 'name' => 'Kecamatan Donorojo',
            'parent_id' => $group->id, 'level' => 3, 'sort_order' => 3,
        ]);

        KodeWilayah::create([
            'code' => '408.61.01', 'name' => 'Desa Belah',
            'parent_id' => $kecamatan->id, 'level' => 4, 'sort_order' => 4,
        ]);
    }

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/kode-wilayah')->assertRedirect(route('login'));
    }

    public function test_the_page_is_rendered_with_datatable_controls(): void
    {
        $this->seedTree();

        $this->actingAs(User::factory()->create())
            ->get('/kode-wilayah')
            ->assertOk()
            ->assertSee('Kode Wilayah Kearsipan')
            ->assertSee('Peraturan Bupati Nomor 87 Tahun 2016')
            ->assertSee('Desa Belah')
            ->assertSee('data-table-search', escape: false)
            ->assertSee('data-table-per-page', escape: false)
            ->assertSee('10 data');
    }

    public function test_search_filters_rows_and_keeps_their_ancestors(): void
    {
        $this->seedTree();

        $this->actingAs(User::factory()->create())
            ->get('/kode-wilayah?q=belah')
            ->assertOk()
            ->assertSee('Belah')
            ->assertSee('408.61')
            ->assertSee('Kecamatan Donorojo')
            ->assertSee('pencarian');
    }

    public function test_search_can_match_a_code(): void
    {
        $this->seedTree();

        $this->actingAs(User::factory()->create())
            ->get('/kode-wilayah?q=408.61.01')
            ->assertOk()
            ->assertSee('Desa Belah')
            ->assertSee('Kecamatan Donorojo');
    }

    public function test_ajax_requests_only_return_the_table_partial(): void
    {
        $this->seedTree();

        $this->actingAs(User::factory()->create())
            ->get('/kode-wilayah', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('Desa Belah')
            ->assertDontSee('Kode Wilayah Kearsipan')
            ->assertDontSee('<html', escape: false);
    }

    public function test_the_seeder_imports_the_perbup_dataset(): void
    {
        $this->seed(KodeWilayahSeeder::class);

        $this->assertSame(234, KodeWilayah::query()->count());

        $root = KodeWilayah::query()->where('code', '408')->first();
        $this->assertNotNull($root);
        $this->assertSame('Pemerintah Kabupaten Pacitan', $root->name);
        $this->assertSame(1, $root->level);

        $village = KodeWilayah::query()->where('code', '408.61.01')->first();
        $this->assertNotNull($village);
        $this->assertSame('Desa Belah', $village->name);
        $this->assertSame('408.61', $village->parent?->code);
        $this->assertSame('D', $village->parent?->parent?->code);
        $this->assertSame('408', $village->parent?->parent?->parent?->code);

        // Non-destruktif: menjalankan seeder ulang tidak menghapus/menggandakan data.
        $this->seed(KodeWilayahSeeder::class);

        $this->assertSame(234, KodeWilayah::query()->count());
    }
}
