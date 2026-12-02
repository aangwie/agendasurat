<?php

namespace Tests\Feature;

use App\Models\SkKadisLetter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkKadisLetterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'year' => 2026,
            'month' => 1,
            'code' => '01',
            'sub_code' => '00',
            'letter_prefix' => '421.2',
            'subject' => 'Keputusan Kepala Dinas',
            'letter_date' => '2026-01-12',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function bidangUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Bidang PTK',
            'kode_bidang' => '408.37.06',
        ], $attributes));
    }

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/sk-kadis')->assertRedirect(route('login'));
        $this->post('/sk-kadis', $this->payload())->assertRedirect(route('login'));
    }

    public function test_the_sk_kadis_table_is_rendered_with_datatable_controls(): void
    {
        $user = $this->bidangUser();

        SkKadisLetter::factory()->create([
            'user_id' => $user->id,
            'year' => 2026,
            'month' => 1,
            'code' => '01',
            'sub_code' => '00',
            'letter_prefix' => '421.2',
            'kode_bidang' => '408.37.06',
            'letter_number' => '421.2/0100/408.37.06/2026',
            'subject' => 'Keputusan Kepala Dinas',
            'letter_date' => '2026-08-12',
            'bidang' => 'Bidang PTK',
        ]);

        $this->actingAs($user)
            ->get('/sk-kadis')
            ->assertOk()
            ->assertSee('Nomor SK Kadis')
            ->assertSee('421.2/0100/408.37.06/2026')
            ->assertSee('Keputusan Kepala Dinas')
            ->assertSee('12 Agustus 2026')
            ->assertSee('data-sk-kadis-modal', escape: false)
            ->assertSee('data-sk-kadis-number-preview', escape: false)
            ->assertSee('data-sk-kadis-edit', escape: false)
            ->assertSee('data-confirm-delete', escape: false);
    }

    public function test_the_letter_number_uses_the_month_number_and_zero_padded_sub_code(): void
    {
        $user = $this->bidangUser(['kode_bidang' => '408.37.06']);

        $this->actingAs($user)
            ->post('/sk-kadis', $this->payload([
                'year' => 2026,
                'month' => 2,
                'code' => '02',
                'sub_code' => '05',
                'letter_prefix' => '400.3.5',
            ]))
            ->assertRedirect(route('sk-kadis.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('sk_kadis_letters', [
            'user_id' => $user->id,
            'letter_prefix' => '400.3.5',
            'code' => '02',
            'sub_code' => '05',
            'kode_bidang' => '408.37.06',
            'letter_number' => '400.3.5/0205/408.37.06/2026',
        ]);
    }

    public function test_the_sub_code_may_start_at_zero(): void
    {
        $user = $this->bidangUser();

        $this->actingAs($user)
            ->post('/sk-kadis', $this->payload(['sub_code' => '00']))
            ->assertRedirect(route('sk-kadis.index'));

        $this->assertDatabaseHas('sk_kadis_letters', [
            'code' => '01',
            'sub_code' => '00',
            'letter_number' => '421.2/0100/408.37.06/2026',
        ]);
    }

    public function test_the_code_must_match_the_selected_month(): void
    {
        $user = $this->bidangUser();

        $this->actingAs($user)
            ->post('/sk-kadis', $this->payload(['month' => 1, 'code' => '02']))
            ->assertSessionHasErrors('code');

        $this->actingAs($user)
            ->post('/sk-kadis', $this->payload(['month' => 2, 'code' => '02', 'sub_code' => '01']))
            ->assertRedirect(route('sk-kadis.index'));

        $this->assertSame(1, SkKadisLetter::query()->count());
    }

    public function test_each_month_uses_its_own_code(): void
    {
        $this->assertSame(['01'], SkKadisLetter::codesForMonth(1));
        $this->assertSame(['02'], SkKadisLetter::codesForMonth(2));
        $this->assertSame(['12'], SkKadisLetter::codesForMonth(12));

        $this->assertSame(SkKadisLetter::allCodes(), [
            '01', '02', '03', '04', '05', '06',
            '07', '08', '09', '10', '11', '12',
        ]);

        $this->assertSame(1, SkKadisLetter::monthForCode('01'));
        $this->assertSame(12, SkKadisLetter::monthForCode('12'));
        $this->assertSame(0, SkKadisLetter::monthForCode('00'));
        $this->assertSame(0, SkKadisLetter::monthForCode('99'));

        $this->assertCount(100, SkKadisLetter::allSubCodes());
        $this->assertSame('00', SkKadisLetter::allSubCodes()[0]);
        $this->assertSame('99', SkKadisLetter::allSubCodes()[99]);
    }

    public function test_a_used_code_and_sub_code_cannot_be_used_again_in_the_same_year(): void
    {
        $user = $this->bidangUser();

        SkKadisLetter::factory()->create([
            'user_id' => $user->id,
            'year' => 2026,
            'month' => 1,
            'code' => '01',
            'sub_code' => '00',
        ]);

        $this->actingAs($user)
            ->post('/sk-kadis', $this->payload())
            ->assertSessionHasErrors('sub_code');

        $this->assertSame(1, SkKadisLetter::query()->count());
    }

    public function test_a_letter_can_be_created_and_takes_the_bidang_from_the_user(): void
    {
        $user = $this->bidangUser(['name' => 'Bidang Pendidik dan Tenaga Kependidikan (PTK)']);

        $this->actingAs($user)
            ->post('/sk-kadis', $this->payload())
            ->assertRedirect(route('sk-kadis.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('sk_kadis_letters', [
            'user_id' => $user->id,
            'bidang' => 'Bidang Pendidik dan Tenaga Kependidikan (PTK)',
            'kode_bidang' => '408.37.06',
        ]);
    }

    public function test_an_administrator_can_choose_the_bidang_of_the_letter(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Administrator']);
        $bidang = $this->bidangUser(['name' => 'Bidang SMP', 'kode_bidang' => '408.37.04']);

        $this->actingAs($admin)
            ->post('/sk-kadis', $this->payload(['bidang_user_id' => $bidang->id]))
            ->assertRedirect(route('sk-kadis.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('sk_kadis_letters', [
            'user_id' => $admin->id,
            'kode_bidang' => '408.37.04',
            'bidang' => 'Bidang SMP',
            'letter_number' => '421.2/0100/408.37.04/2026',
        ]);
    }

    public function test_the_creator_can_update_and_delete_the_letter(): void
    {
        $user = $this->bidangUser();

        $letter = SkKadisLetter::factory()->create([
            'user_id' => $user->id,
            'year' => 2026,
            'month' => 1,
            'code' => '01',
            'sub_code' => '00',
            'letter_prefix' => '421.2',
            'kode_bidang' => '408.37.06',
            'letter_number' => '421.2/0100/408.37.06/2026',
            'bidang' => 'Bidang PTK',
        ]);

        $this->actingAs($user)
            ->put("/sk-kadis/{$letter->id}", [
                'letter_prefix' => '400.3.5',
                'subject' => 'Perihal Baru',
                'letter_date' => '2026-02-03',
            ])
            ->assertRedirect(route('sk-kadis.index'));

        $this->assertDatabaseHas('sk_kadis_letters', [
            'id' => $letter->id,
            'letter_prefix' => '400.3.5',
            'letter_number' => '400.3.5/0100/408.37.06/2026',
            'subject' => 'Perihal Baru',
        ]);

        $this->actingAs($user)
            ->delete("/sk-kadis/{$letter->id}")
            ->assertRedirect(route('sk-kadis.index'));

        $this->assertDatabaseMissing('sk_kadis_letters', ['id' => $letter->id]);
    }

    public function test_another_bidang_cannot_update_or_delete_the_letter(): void
    {
        $creator = User::factory()->create(['name' => 'Bidang PTK']);
        $other = User::factory()->create(['name' => 'Bidang SMP']);

        $letter = SkKadisLetter::factory()->create(['user_id' => $creator->id]);

        $this->actingAs($other)
            ->put("/sk-kadis/{$letter->id}", ['letter_prefix' => 'SK-OTHER'])
            ->assertForbidden();

        $this->actingAs($other)
            ->delete("/sk-kadis/{$letter->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('sk_kadis_letters', ['id' => $letter->id]);
    }

    public function test_ajax_requests_only_return_the_table_partial(): void
    {
        $user = $this->bidangUser();

        SkKadisLetter::factory()->create([
            'user_id' => $user->id,
            'year' => 2026,
            'month' => 1,
            'code' => '01',
            'sub_code' => '00',
            'letter_prefix' => '421.2',
            'kode_bidang' => '408.37.06',
            'letter_number' => '421.2/0100/408.37.06/2026',
        ]);

        $this->actingAs($user)
            ->get('/sk-kadis', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('421.2/0100/408.37.06/2026')
            ->assertDontSee('<html', escape: false)
            ->assertDontSee('Tambah SK Kadis');
    }
}
