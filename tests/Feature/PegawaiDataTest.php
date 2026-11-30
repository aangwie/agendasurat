<?php

namespace Tests\Feature;

use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PegawaiDataTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function payload(User $bidang, array $overrides = []): array
    {
        return array_merge([
            'nama' => 'Budi Santoso, S.Pd.',
            'nip' => '198501012010011001',
            'jabatan' => 'Analis Kepegawaian',
            'user_id' => $bidang->id,
            'nomor_hp' => '081234567890',
        ], $overrides);
    }

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/pegawai')->assertRedirect(route('login'));
        $this->post('/pegawai', [])->assertRedirect(route('login'));
    }

    public function test_the_menu_is_restricted_to_administrators(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/pegawai')
            ->assertForbidden();
    }

    public function test_the_pegawai_datatable_is_rendered_with_actions(): void
    {
        $bidang = User::factory()->create(['name' => 'Bidang PTK', 'kode_bidang' => '408.37.06']);
        Pegawai::factory()->create([
            'user_id' => $bidang->id,
            'nama' => 'Siti Aminah',
            'nip' => '199002022015032002',
            'jabatan' => 'Kepala Bidang',
            'nomor_hp' => '081222222222',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/pegawai')
            ->assertOk()
            ->assertSee('Data Pegawai')
            ->assertSee('Nama Pegawai')
            ->assertSee('NIP')
            ->assertSee('Jabatan')
            ->assertSee('Bidang')
            ->assertSee('No HP')
            ->assertSee('Siti Aminah')
            ->assertSee('199002022015032002')
            ->assertSee('Bidang PTK')
            ->assertSee('data-table-search', escape: false)
            ->assertSee('data-pegawai-edit', escape: false)
            ->assertSee('data-confirm-delete', escape: false)
            ->assertSee('data-pegawai-modal', escape: false);
    }

    public function test_a_pegawai_can_be_created_with_bidang_from_users(): void
    {
        $bidang = User::factory()->create(['name' => 'Bidang PTK']);

        $this->actingAs(User::factory()->admin()->create())
            ->post('/pegawai', $this->payload($bidang))
            ->assertRedirect(route('pegawai.index'))
            ->assertSessionHas('status');

        $pegawai = Pegawai::query()->where('nip', '198501012010011001')->firstOrFail();

        $this->assertSame('Budi Santoso, S.Pd.', $pegawai->nama);
        $this->assertSame('Analis Kepegawaian', $pegawai->jabatan);
        $this->assertSame('081234567890', $pegawai->nomor_hp);
        $this->assertSame($bidang->id, $pegawai->user_id);
        $this->assertSame('Bidang PTK', $pegawai->bidangLabel());
    }

    public function test_the_bidang_field_is_required_and_must_exist(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/pegawai', $this->payload(User::factory()->create(), ['user_id' => 99999]))
            ->assertSessionHasErrors('user_id');
    }

    public function test_the_nip_must_be_numeric_and_unique(): void
    {
        $admin = User::factory()->admin()->create();
        $bidang = User::factory()->create();

        $this->actingAs($admin)
            ->post('/pegawai', $this->payload($bidang, ['nip' => 'bukan-angka']))
            ->assertSessionHasErrors('nip');

        Pegawai::factory()->create(['nip' => '198501012010011001', 'user_id' => $bidang->id]);

        $this->actingAs($admin)
            ->post('/pegawai', $this->payload($bidang))
            ->assertSessionHasErrors('nip');
    }

    public function test_a_pegawai_can_be_updated(): void
    {
        $pegawai = Pegawai::factory()->create(['nip' => '111111111111111111']);
        $bidang = User::factory()->create(['name' => 'Bidang SMP']);

        $this->actingAs(User::factory()->admin()->create())
            ->put("/pegawai/{$pegawai->id}", [
                'nama' => 'Nama Baru',
                'nip' => '111111111111111111',
                'jabatan' => 'Staf',
                'user_id' => $bidang->id,
                'nomor_hp' => '081333333333',
            ])
            ->assertRedirect(route('pegawai.index'));

        $pegawai->refresh();

        $this->assertSame('Nama Baru', $pegawai->nama);
        $this->assertSame('Bidang SMP', $pegawai->bidangLabel());
        $this->assertSame('081333333333', $pegawai->nomor_hp);
    }

    public function test_a_pegawai_can_be_deleted(): void
    {
        $pegawai = Pegawai::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->delete("/pegawai/{$pegawai->id}")
            ->assertRedirect(route('pegawai.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('pegawais', ['id' => $pegawai->id]);
    }

    public function test_search_filters_by_name_nip_and_bidang(): void
    {
        $umum = User::factory()->create(['name' => 'Bidang Umum']);
        $sosial = User::factory()->create(['name' => 'Bidang Sosial']);

        Pegawai::factory()->create(['user_id' => $umum->id, 'nama' => 'Pegawai Alfa', 'nip' => '111111111111111111']);
        Pegawai::factory()->create(['user_id' => $sosial->id, 'nama' => 'Pegawai Beta', 'nip' => '222222222222222222']);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/pegawai?q=alfa')
            ->assertOk()->assertSee('Pegawai Alfa')->assertDontSee('Pegawai Beta');

        $this->actingAs($admin)->get('/pegawai?q=222222222222222222')
            ->assertOk()->assertSee('Pegawai Beta')->assertDontSee('Pegawai Alfa');

        $this->actingAs($admin)->get('/pegawai?q=sosial')
            ->assertOk()->assertSee('Pegawai Beta')->assertDontSee('Pegawai Alfa');
    }

    public function test_ajax_requests_only_return_the_table_partial(): void
    {
        Pegawai::factory()->create(['nama' => 'Pegawai Gamma']);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/pegawai', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('Pegawai Gamma')
            ->assertDontSee('<html', escape: false);
    }
}
