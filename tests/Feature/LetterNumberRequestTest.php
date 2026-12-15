<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\LetterNumberRequest;
use App\Models\OutgoingLetter;
use App\Models\TaskLetter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LetterNumberRequestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Nomor WhatsApp gateway yang "terhubung" pada sesi tersimpan.
     */
    private const GATEWAY_PHONE = '6281111111111';

    protected function setUp(): void
    {
        parent::setUp();

        // Notifikasi dimatikan pada phpunit.xml; aktifkan khusus untuk test ini.
        config(['whatsapp-gateway.notify_letters' => true]);
        config(['whatsapp-gateway.device_suffix' => '']);

        AppSetting::put('whatsapp_session_device', 'agenda-surat');
        AppSetting::put('whatsapp_session_phone', self::GATEWAY_PHONE);
    }

    /**
     * Akun bidang pemohon (non-administrator).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function bidangUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Bidang Pendidik dan Tenaga Kependidikan (PTK)',
            'kode_bidang' => '408.37.06',
            'phone' => '628123456789',
        ], $attributes));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ], $overrides);
    }

    /**
     * Administrator penerima notifikasi permintaan.
     */
    private function adminRecipient(): User
    {
        return User::factory()->admin()->create([
            'name' => 'Administrator',
            'phone' => '6281222222222',
        ]);
    }

    public function test_guests_cannot_request_a_letter_number(): void
    {
        $this->postJson('/surat-keluar/permintaan-nomor', $this->payload())
            ->assertUnauthorized();
    }

    public function test_a_bidang_user_can_request_a_letter_number(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true, 'messageId' => 'MSG-1']),
        ]);

        $user = $this->bidangUser();
        $this->adminRecipient();

        $this->actingAs($user)
            ->postJson('/surat-keluar/permintaan-nomor', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.letter_prefix', '400.3.5')
            ->assertJsonPath('data.subject', 'Undangan Rapat Koordinasi')
            ->assertJsonPath('data.kode_bidang', '408.37.06')
            ->assertJsonPath('data.status', LetterNumberRequest::STATUS_PENDING)
            ->assertJsonPath('pending_count', 1);

        // Kode bidang otomatis diambil dari akun pemohon.
        $this->assertDatabaseHas('letter_number_requests', [
            'user_id' => $user->id,
            'kode_bidang' => '408.37.06',
            'bidang_name' => 'Bidang Pendidik dan Tenaga Kependidikan (PTK)',
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'status' => LetterNumberRequest::STATUS_PENDING,
            'notify_status' => 'sent',
        ]);
    }

    public function test_an_administrator_cannot_request_a_letter_number(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->postJson('/surat-keluar/permintaan-nomor', $this->payload())
            ->assertForbidden();

        $this->assertSame(0, LetterNumberRequest::query()->count());
    }

    public function test_the_request_requires_a_prefix_subject_and_date(): void
    {
        $this->actingAs($this->bidangUser())
            ->postJson('/surat-keluar/permintaan-nomor', [
                'letter_prefix' => '',
                'subject' => '',
                'letter_date' => '',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['letter_prefix', 'subject', 'letter_date']);

        $this->assertSame(0, LetterNumberRequest::query()->count());
    }

    public function test_the_prefix_rejects_slashes_and_spaces(): void
    {
        $user = $this->bidangUser();

        $this->actingAs($user)
            ->postJson('/surat-keluar/permintaan-nomor', $this->payload(['letter_prefix' => '400/3']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('letter_prefix');

        $this->actingAs($user)
            ->postJson('/surat-keluar/permintaan-nomor', $this->payload(['letter_prefix' => '400 3']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('letter_prefix');
    }

    public function test_requesting_a_number_notifies_administrators_on_whatsapp(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true, 'messageId' => 'MSG-1']),
        ]);

        $this->adminRecipient();

        $this->actingAs($this->bidangUser())
            ->postJson('/surat-keluar/permintaan-nomor', $this->payload())
            ->assertCreated();

        Http::assertSent(function (Request $request): bool {
            $message = (string) ($request['pesan'] ?? '');

            return str_ends_with($request->url(), '/send')
                && $request['nomor_penerima'] === '6281222222222'
                && str_contains($message, 'Permintaan Nomor Surat Baru')
                && str_contains($message, '400.3.5')
                && str_contains($message, 'Undangan Rapat Koordinasi')
                && str_contains($message, '408.37.06');
        });
    }

    public function test_the_request_is_saved_even_when_the_gateway_is_unreachable(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'error'], 500),
        ]);

        $this->adminRecipient();

        $this->actingAs($this->bidangUser())
            ->postJson('/surat-keluar/permintaan-nomor', $this->payload())
            ->assertCreated();

        $this->assertSame(1, LetterNumberRequest::query()->count());
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/send'));

        $request = LetterNumberRequest::query()->firstOrFail();
        $this->assertSame('skipped', $request->notify_status);
    }

    public function test_administrators_see_pending_requests_on_the_outgoing_page(): void
    {
        $bidang = $this->bidangUser();

        LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'kode_bidang' => '408.37.06',
            'letter_prefix' => '800.1.11.1',
            'subject' => 'Rapat Evaluasi Program',
            'letter_date' => '2026-02-03',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/surat-keluar')
            ->assertOk()
            ->assertSee('data-request-panel', escape: false)
            ->assertSee('800.1.11.1')
            ->assertSee('Rapat Evaluasi Program')
            ->assertSee('408.37.06')
            ->assertSee('data-request-row', escape: false);
    }

    public function test_non_administrators_see_the_request_button_and_their_history(): void
    {
        $bidang = $this->bidangUser();

        LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
        ]);

        $this->actingAs($bidang)
            ->get('/surat-keluar')
            ->assertOk()
            ->assertSee('data-request-number-open', escape: false)
            ->assertSee('Request Nomor Surat')
            ->assertSee('data-request-number-modal', escape: false)
            ->assertSee('400.3.5')
            ->assertSee('Menunggu nomor')
            ->assertDontSee('data-request-panel', escape: false);
    }

    public function test_issuing_the_letter_number_fulfils_the_matching_request_and_notifies_the_bidang(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true, 'messageId' => 'MSG-2']),
        ]);

        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'kode_bidang' => '408.37.06',
            'bidang_name' => $bidang->name,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ]);

        $this->actingAs(User::factory()->admin()->create(['phone' => '6281222222222']))
            ->post('/surat-keluar', [
                'year' => 2026,
                'month' => 1,
                'code' => '00',
                'sub_code' => '01',
                'letter_prefix' => '400.3.5',
                'subject' => 'Undangan Rapat Koordinasi',
                'letter_date' => '2026-01-12',
                'bidang_user_id' => $bidang->id,
            ])
            ->assertRedirect(route('surat-keluar.index'))
            ->assertSessionHasNoErrors();

        $letter = OutgoingLetter::query()->firstOrFail();

        $this->assertDatabaseHas('letter_number_requests', [
            'id' => $letterRequest->id,
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'outgoing_letter_id' => $letter->id,
            'fulfilled_notify_status' => 'sent',
        ]);

        $this->assertNotNull($letterRequest->fresh()->fulfilled_at);

        // Bidang pemohon menerima nomor lengkapnya lewat WhatsApp.
        Http::assertSent(function (Request $request) use ($letter): bool {
            $message = (string) ($request['pesan'] ?? '');

            return str_ends_with($request->url(), '/send')
                && $request['nomor_penerima'] === '628123456789'
                && str_contains($message, 'Nomor Surat Keluar Anda Sudah Terbit')
                && str_contains($message, $letter->fullCode());
        });

        // Administrator yang menanggapi tidak menerima notifikasi surat baru.
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/send')
            && $request['nomor_penerima'] === '6281222222222');
    }

    public function test_a_letter_without_a_matching_request_leaves_requests_pending(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true]),
        ]);

        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'kode_bidang' => '408.37.06',
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ]);

        // Uraian kegiatan berbeda sehingga tidak dianggap permintaan yang sama.
        $this->actingAs(User::factory()->admin()->create())
            ->post('/surat-keluar', [
                'year' => 2026,
                'month' => 1,
                'code' => '00',
                'sub_code' => '01',
                'letter_prefix' => '400.3.5',
                'subject' => 'Perihal Lain Sekali',
                'letter_date' => '2026-01-12',
                'bidang_user_id' => $bidang->id,
            ])
            ->assertRedirect(route('surat-keluar.index'));

        $this->assertDatabaseHas('letter_number_requests', [
            'id' => $letterRequest->id,
            'status' => LetterNumberRequest::STATUS_PENDING,
            'outgoing_letter_id' => null,
        ]);
    }

    public function test_only_the_oldest_matching_request_is_fulfilled(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true]),
        ]);

        $bidang = $this->bidangUser();

        $first = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'kode_bidang' => '408.37.06',
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ]);

        $second = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'kode_bidang' => '408.37.06',
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->post('/surat-keluar', [
                'year' => 2026,
                'month' => 1,
                'code' => '00',
                'sub_code' => '01',
                'letter_prefix' => '400.3.5',
                'subject' => 'Undangan Rapat Koordinasi',
                'letter_date' => '2026-01-12',
                'bidang_user_id' => $bidang->id,
            ])
            ->assertRedirect(route('surat-keluar.index'));

        $this->assertSame(LetterNumberRequest::STATUS_FULFILLED, $first->fresh()->status);
        $this->assertSame(LetterNumberRequest::STATUS_PENDING, $second->fresh()->status);
    }

    public function test_the_pending_count_endpoint_lists_the_users_own_requests(): void
    {
        $bidang = $this->bidangUser();

        LetterNumberRequest::factory()->create(['user_id' => $bidang->id]);
        LetterNumberRequest::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($bidang)
            ->getJson('/surat-keluar/permintaan-nomor')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('pending_count', 1);
    }

    public function test_a_bidang_user_can_update_their_pending_request(): void
    {
        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ]);

        $this->actingAs($bidang)
            ->putJson("/surat-keluar/permintaan-nomor/{$letterRequest->id}", [
                'letter_prefix' => '800.1.2',
                'subject' => 'Uraian Kegiatan Baru',
                'letter_date' => '2026-03-04',
            ])
            ->assertOk()
            ->assertJsonPath('data.letter_prefix', '800.1.2')
            ->assertJsonPath('data.subject', 'Uraian Kegiatan Baru');

        $this->assertDatabaseHas('letter_number_requests', [
            'id' => $letterRequest->id,
            'letter_prefix' => '800.1.2',
            'subject' => 'Uraian Kegiatan Baru',
            'status' => LetterNumberRequest::STATUS_PENDING,
        ]);
    }

    public function test_a_bidang_user_cannot_update_or_delete_another_users_request(): void
    {
        $owner = $this->bidangUser();
        $other = $this->bidangUser(['phone' => '628999999999']);

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $owner->id,
            'letter_prefix' => '400.3.5',
        ]);

        $this->actingAs($other)
            ->putJson("/surat-keluar/permintaan-nomor/{$letterRequest->id}", $this->payload())
            ->assertForbidden();

        $this->actingAs($other)
            ->delete("/surat-keluar/permintaan-nomor/{$letterRequest->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('letter_number_requests', [
            'id' => $letterRequest->id,
            'letter_prefix' => '400.3.5',
        ]);
    }

    public function test_a_fulfilled_request_cannot_be_edited_or_deleted(): void
    {
        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->fulfilled()->create([
            'user_id' => $bidang->id,
        ]);

        $this->actingAs($bidang)
            ->putJson("/surat-keluar/permintaan-nomor/{$letterRequest->id}", $this->payload())
            ->assertForbidden();

        $this->actingAs($bidang)
            ->delete("/surat-keluar/permintaan-nomor/{$letterRequest->id}")
            ->assertForbidden();
    }

    public function test_a_bidang_user_can_delete_their_request(): void
    {
        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
        ]);

        $this->actingAs($bidang)
            ->delete("/surat-keluar/permintaan-nomor/{$letterRequest->id}")
            ->assertRedirect(route('surat-keluar.index'));

        $this->assertDatabaseMissing('letter_number_requests', [
            'id' => $letterRequest->id,
        ]);
    }

    public function test_an_administrator_can_cancel_a_pending_request(): void
    {
        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->delete("/surat-keluar/permintaan-nomor/{$letterRequest->id}")
            ->assertRedirect(route('surat-keluar.index'));

        // Permintaan yang dibatalkan admin ikut terhapus dari sisi pemohon.
        $this->assertDatabaseMissing('letter_number_requests', [
            'id' => $letterRequest->id,
        ]);
    }

    public function test_the_respond_link_opens_the_create_form_with_prefilled_values(): void
    {
        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'kode_bidang' => '408.37.06',
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/surat-keluar?request_id='.$letterRequest->id)
            ->assertOk()
            ->assertSee('data-open-form="create"', escape: false)
            ->assertSee('data-response-request', escape: false)
            ->assertSee('&quot;letter_prefix&quot;:&quot;400.3.5&quot;', escape: false)
            ->assertSee('&quot;subject&quot;:&quot;Undangan Rapat Koordinasi&quot;', escape: false)
            ->assertSee('&quot;bidang_user_id&quot;:'.$bidang->id, escape: false);
    }

    public function test_responding_to_a_specific_request_fulfils_it_and_notifies_even_if_the_subject_changes(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true, 'messageId' => 'MSG-3']),
        ]);

        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'kode_bidang' => '408.37.06',
            'bidang_name' => $bidang->name,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->post('/surat-keluar', [
                'year' => 2026,
                'month' => 1,
                'code' => '00',
                'sub_code' => '01',
                'letter_prefix' => '400.3.5',
                'subject' => 'Perihal Diperbarui Administrator',
                'letter_date' => '2026-01-12',
                'bidang_user_id' => $bidang->id,
                'request_id' => $letterRequest->id,
            ])
            ->assertRedirect(route('surat-keluar.index'))
            ->assertSessionHasNoErrors();

        $letter = OutgoingLetter::query()->firstOrFail();

        $this->assertDatabaseHas('letter_number_requests', [
            'id' => $letterRequest->id,
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'outgoing_letter_id' => $letter->id,
            'fulfilled_notify_status' => 'sent',
        ]);

        Http::assertSent(function (Request $request) use ($letter): bool {
            $message = (string) ($request['pesan'] ?? '');

            return str_ends_with($request->url(), '/send')
                && $request['nomor_penerima'] === '628123456789'
                && str_contains($message, 'Nomor Surat Keluar Anda Sudah Terbit')
                && str_contains($message, $letter->fullCode());
        });
    }

    public function test_deleting_the_outgoing_letter_removes_the_fulfilled_request_log(): void
    {
        $bidang = $this->bidangUser();
        $admin = User::factory()->admin()->create();

        $letter = OutgoingLetter::factory()->create([
            'user_id' => $bidang->id,
            'kode_bidang' => '408.37.06',
            'bidang' => $bidang->name,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
        ]);

        $otherLetter = OutgoingLetter::factory()->create([
            'user_id' => $bidang->id,
            'kode_bidang' => '408.37.06',
            'bidang' => $bidang->name,
            'letter_prefix' => '400.3.6',
            'subject' => 'Rapat Lain',
        ]);

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'outgoing_letter_id' => $letter->id,
            'fulfilled_at' => now(),
        ]);

        $otherRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_prefix' => '400.3.6',
            'subject' => 'Rapat Lain',
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'outgoing_letter_id' => $otherLetter->id,
            'fulfilled_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete("/surat-keluar/{$letter->id}")
            ->assertRedirect(route('surat-keluar.index'))
            ->assertSessionHas('status');

        // Surat keluar dan log permintaan pemohonnya ikut terhapus.
        $this->assertDatabaseMissing('outgoing_letters', ['id' => $letter->id]);
        $this->assertDatabaseMissing('letter_number_requests', ['id' => $letterRequest->id]);

        // Log milik surat lain tetap ada.
        $this->assertDatabaseHas('letter_number_requests', ['id' => $otherRequest->id]);

        $this->actingAs($bidang)
            ->get('/surat-keluar')
            ->assertOk()
            ->assertDontSee('Undangan Rapat Koordinasi')
            ->assertSee('Rapat Lain');
    }

    public function test_a_bidang_user_can_request_a_task_letter_number(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true, 'messageId' => 'MSG-T1']),
        ]);

        $user = $this->bidangUser();
        $this->adminRecipient();

        $this->actingAs($user)
            ->postJson('/surat-keluar/permintaan-nomor', $this->payload(['letter_type' => 'task']))
            ->assertCreated()
            ->assertJsonPath('data.letter_type', LetterNumberRequest::TYPE_TASK)
            ->assertJsonPath('data.status', LetterNumberRequest::STATUS_PENDING);

        $this->assertDatabaseHas('letter_number_requests', [
            'user_id' => $user->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'letter_prefix' => '400.3.5',
            'status' => LetterNumberRequest::STATUS_PENDING,
        ]);

        // Administrator diberi tahu bahwa permintaan berasal dari menu Surat Tugas.
        Http::assertSent(function (Request $request): bool {
            $message = (string) ($request['pesan'] ?? '');

            return str_ends_with($request->url(), '/send')
                && str_contains($message, 'Permintaan Nomor Surat Tugas Baru')
                && str_contains($message, 'Tambah Surat Tugas');
        });
    }

    public function test_task_and_outgoing_requests_are_shown_on_their_own_pages(): void
    {
        $bidang = $this->bidangUser();

        LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
            'letter_prefix' => '777.1.1',
            'subject' => 'Rapat Surat Keluar',
        ]);

        LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'letter_prefix' => '888.2.2',
            'subject' => 'Kegiatan Surat Tugas',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/surat-tugas')
            ->assertOk()
            ->assertSee('888.2.2')
            ->assertSee('Kegiatan Surat Tugas')
            ->assertDontSee('777.1.1');

        $this->actingAs(User::factory()->admin()->create())
            ->get('/surat-keluar')
            ->assertOk()
            ->assertSee('777.1.1')
            ->assertDontSee('888.2.2');
    }

    public function test_the_task_respond_link_opens_the_task_create_form_with_prefilled_values(): void
    {
        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'kode_bidang' => '408.37.06',
            'letter_prefix' => '800.1.11.1',
            'subject' => 'Kegiatan Bimtek Guru',
            'letter_date' => '2026-02-03',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/surat-tugas?request_id='.$letterRequest->id)
            ->assertOk()
            ->assertSee('data-open-form="create"', escape: false)
            ->assertSee('data-response-request', escape: false)
            ->assertSee('data-task-request-id', escape: false)
            ->assertSee('&quot;letter_prefix&quot;:&quot;800.1.11.1&quot;', escape: false)
            ->assertSee('&quot;subject&quot;:&quot;Kegiatan Bimtek Guru&quot;', escape: false)
            ->assertSee('&quot;bidang_user_id&quot;:'.$bidang->id, escape: false);
    }

    public function test_issuing_the_task_letter_number_fulfils_the_request_and_notifies_the_bidang(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true, 'messageId' => 'MSG-T2']),
        ]);

        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'kode_bidang' => '408.37.06',
            'bidang_name' => $bidang->name,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ]);

        $this->actingAs(User::factory()->admin()->create(['phone' => '6281222222222']))
            ->post('/surat-tugas', [
                'year' => 2026,
                'month' => 1,
                'code' => '00',
                'sub_code' => '01',
                'letter_prefix' => '400.3.5',
                'subject' => 'Undangan Rapat Koordinasi',
                'letter_date' => '2026-01-12',
                'bidang_user_id' => $bidang->id,
                'request_id' => $letterRequest->id,
            ])
            ->assertRedirect(route('surat-tugas.index'))
            ->assertSessionHasNoErrors();

        $letter = TaskLetter::query()->firstOrFail();

        $this->assertDatabaseHas('letter_number_requests', [
            'id' => $letterRequest->id,
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'task_letter_id' => $letter->id,
            'fulfilled_notify_status' => 'sent',
        ]);

        $this->assertNotNull($letterRequest->fresh()->fulfilled_at);

        // Bidang pemohon menerima nomor surat tugas lengkap lewat WhatsApp.
        Http::assertSent(function (Request $request) use ($letter): bool {
            $message = (string) ($request['pesan'] ?? '');

            return str_ends_with($request->url(), '/send')
                && $request['nomor_penerima'] === '628123456789'
                && str_contains($message, 'Nomor Surat Tugas Anda Sudah Terbit')
                && str_contains($message, $letter->fullCode());
        });

        // Administrator yang menanggapi tidak menerima notifikasi surat baru.
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/send')
            && $request['nomor_penerima'] === '6281222222222');
    }

    public function test_an_outgoing_letter_does_not_fulfil_a_task_letter_request(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true]),
        ]);

        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'kode_bidang' => '408.37.06',
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->post('/surat-keluar', [
                'year' => 2026,
                'month' => 1,
                'code' => '00',
                'sub_code' => '01',
                'letter_prefix' => '400.3.5',
                'subject' => 'Undangan Rapat Koordinasi',
                'letter_date' => '2026-01-12',
                'bidang_user_id' => $bidang->id,
            ])
            ->assertRedirect(route('surat-keluar.index'));

        $this->assertDatabaseHas('letter_number_requests', [
            'id' => $letterRequest->id,
            'status' => LetterNumberRequest::STATUS_PENDING,
            'outgoing_letter_id' => null,
            'task_letter_id' => null,
        ]);
    }

    public function test_deleting_the_task_letter_removes_the_fulfilled_request_log(): void
    {
        $bidang = $this->bidangUser();
        $admin = User::factory()->admin()->create();

        $letter = TaskLetter::factory()->create([
            'user_id' => $bidang->id,
            'kode_bidang' => '408.37.06',
            'bidang' => $bidang->name,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
        ]);

        $otherLetter = TaskLetter::factory()->create([
            'user_id' => $bidang->id,
            'kode_bidang' => '408.37.06',
            'bidang' => $bidang->name,
            'letter_prefix' => '400.3.6',
            'subject' => 'Rapat Lain',
        ]);

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'task_letter_id' => $letter->id,
            'fulfilled_at' => now(),
        ]);

        $otherRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'letter_prefix' => '400.3.6',
            'subject' => 'Rapat Lain',
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'task_letter_id' => $otherLetter->id,
            'fulfilled_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete("/surat-tugas/{$letter->id}")
            ->assertRedirect(route('surat-tugas.index'))
            ->assertSessionHas('status');

        // Surat tugas dan log permintaan pemohonnya ikut terhapus.
        $this->assertDatabaseMissing('task_letters', ['id' => $letter->id]);
        $this->assertDatabaseMissing('letter_number_requests', ['id' => $letterRequest->id]);

        // Log milik surat lain tetap ada.
        $this->assertDatabaseHas('letter_number_requests', ['id' => $otherRequest->id]);

        $this->actingAs($bidang)
            ->get('/surat-tugas')
            ->assertOk()
            ->assertDontSee('Undangan Rapat Koordinasi')
            ->assertSee('Rapat Lain');
    }

    public function test_an_administrator_can_cancel_a_pending_task_request_and_it_disappears_from_the_bidang_page(): void
    {
        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'letter_prefix' => '800.1.11.1',
            'subject' => 'Kegiatan Bimtek Guru',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->delete("/surat-keluar/permintaan-nomor/{$letterRequest->id}")
            ->assertRedirect(route('surat-tugas.index'));

        $this->assertDatabaseMissing('letter_number_requests', [
            'id' => $letterRequest->id,
        ]);

        // Permintaan yang dibatalkan admin tidak tampil lagi pada halaman bidang.
        $this->actingAs($bidang)
            ->get('/surat-tugas')
            ->assertOk()
            ->assertDontSee('Kegiatan Bimtek Guru');
    }

    public function test_legacy_rejected_requests_are_hidden_from_the_bidang_history(): void
    {
        $bidang = $this->bidangUser();

        $outgoing = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
            'subject' => 'Permintaan Surat Keluar Lama',
            'status' => LetterNumberRequest::STATUS_REJECTED,
        ]);

        $task = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'subject' => 'Permintaan Surat Tugas Lama',
            'status' => LetterNumberRequest::STATUS_REJECTED,
        ]);

        $this->actingAs($bidang)
            ->get('/surat-keluar')
            ->assertOk()
            ->assertDontSee('Permintaan Surat Keluar Lama');

        $this->actingAs($bidang)
            ->get('/surat-tugas')
            ->assertOk()
            ->assertDontSee('Permintaan Surat Tugas Lama');

        $this->actingAs($bidang)
            ->getJson('/surat-keluar/permintaan-nomor')
            ->assertOk()
            ->assertJsonMissing(['id' => $outgoing->id])
            ->assertJsonMissing(['id' => $task->id]);
    }

    public function test_a_bidang_user_can_attach_a_letter_image_when_requesting_a_number(): void
    {
        Storage::fake(LetterNumberRequest::ATTACHMENT_DISK);

        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true, 'messageId' => 'MSG-ATT-1']),
        ]);

        $bidang = $this->bidangUser();
        $this->adminRecipient();

        $this->actingAs($bidang)
            ->post('/surat-keluar/permintaan-nomor', $this->payload([
                'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
                'attachment' => UploadedFile::fake()->image('surat-keluar.jpg', 800, 600),
            ]))
            ->assertCreated()
            ->assertJsonPath('data.attachment_name', 'surat-keluar.jpg')
            ->assertJsonPath('data.attachment_kind', 'image');

        $letterRequest = LetterNumberRequest::query()->firstOrFail();

        $this->assertNotNull($letterRequest->attachment_path);
        Storage::disk(LetterNumberRequest::ATTACHMENT_DISK)->assertExists($letterRequest->attachment_path);

        // Administrator dapat membuka lampiran dari panel permintaan.
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('surat-keluar.permintaan.lampiran', $letterRequest))
            ->assertOk();

        // Pemohon sendiri juga dapat membukanya.
        $this->actingAs($bidang)
            ->get(route('surat-keluar.permintaan.lampiran', $letterRequest))
            ->assertOk();

        // Bidang lain tidak boleh membuka lampiran.
        $this->actingAs($this->bidangUser(['phone' => '628999999999']))
            ->get(route('surat-keluar.permintaan.lampiran', $letterRequest))
            ->assertForbidden();
    }

    public function test_letter_tables_show_the_attachment_of_the_fulfilled_request(): void
    {
        Storage::fake(LetterNumberRequest::ATTACHMENT_DISK);

        $admin = User::factory()->admin()->create();
        $bidang = $this->bidangUser();

        $outgoingPath = UploadedFile::fake()
            ->image('lampiran-keluar.jpg')
            ->store('letter-number-requests', LetterNumberRequest::ATTACHMENT_DISK);
        $taskPath = UploadedFile::fake()
            ->create('lampiran-tugas.pdf', 120, 'application/pdf')
            ->store('letter-number-requests', LetterNumberRequest::ATTACHMENT_DISK);

        $outgoing = OutgoingLetter::factory()->create(['user_id' => $admin->id]);
        $outgoingRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'outgoing_letter_id' => $outgoing->id,
            'attachment_path' => $outgoingPath,
            'attachment_name' => 'lampiran-keluar.jpg',
            'fulfilled_at' => now(),
        ]);

        $task = TaskLetter::factory()->create(['user_id' => $admin->id]);
        $taskRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'task_letter_id' => $task->id,
            'attachment_path' => $taskPath,
            'attachment_name' => 'lampiran-tugas.pdf',
            'fulfilled_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/surat-keluar')
            ->assertOk()
            ->assertSee('lampiran-keluar.jpg')
            ->assertSee(route('surat-keluar.permintaan.lampiran', $outgoingRequest), escape: false);

        $this->actingAs($admin)
            ->get('/surat-tugas')
            ->assertOk()
            ->assertSee('lampiran-tugas.pdf')
            ->assertSee(route('surat-keluar.permintaan.lampiran', $taskRequest), escape: false);
    }

    public function test_a_bidang_user_can_replace_and_remove_a_request_attachment(): void
    {
        Storage::fake(LetterNumberRequest::ATTACHMENT_DISK);

        $bidang = $this->bidangUser();

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'attachment_path' => UploadedFile::fake()->image('lama.jpg')->store('letter-number-requests', LetterNumberRequest::ATTACHMENT_DISK),
            'attachment_name' => 'lama.jpg',
        ]);

        $this->actingAs($bidang)
            ->post('/surat-keluar/permintaan-nomor/'.$letterRequest->id, [
                '_method' => 'PUT',
                'letter_prefix' => '400.3.5',
                'subject' => 'Uraian Baru',
                'letter_date' => '2026-01-12',
                'attachment' => UploadedFile::fake()->create('pengganti.pdf', 120, 'application/pdf'),
            ])
            ->assertOk()
            ->assertJsonPath('data.attachment_name', 'pengganti.pdf')
            ->assertJsonPath('data.attachment_kind', 'pdf');

        $letterRequest->refresh();
        Storage::disk(LetterNumberRequest::ATTACHMENT_DISK)->assertExists($letterRequest->attachment_path);

        $this->actingAs($bidang)
            ->post('/surat-keluar/permintaan-nomor/'.$letterRequest->id, [
                '_method' => 'PUT',
                'letter_prefix' => '400.3.5',
                'subject' => 'Uraian Baru',
                'letter_date' => '2026-01-12',
                'remove_attachment' => '1',
            ])
            ->assertOk()
            ->assertJsonPath('data.attachment_name', null);

        $this->assertNull($letterRequest->fresh()->attachment_path);
    }

    public function test_deleting_a_request_also_removes_its_attachment(): void
    {
        Storage::fake(LetterNumberRequest::ATTACHMENT_DISK);

        $bidang = $this->bidangUser();
        $path = UploadedFile::fake()->image('surat.jpg')->store('letter-number-requests', LetterNumberRequest::ATTACHMENT_DISK);

        $letterRequest = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'attachment_path' => $path,
            'attachment_name' => 'surat.jpg',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->delete("/surat-keluar/permintaan-nomor/{$letterRequest->id}")
            ->assertRedirect(route('surat-keluar.index'));

        Storage::disk(LetterNumberRequest::ATTACHMENT_DISK)->assertMissing($path);
    }

    public function test_an_oversized_or_unsupported_attachment_is_rejected(): void
    {
        Storage::fake(LetterNumberRequest::ATTACHMENT_DISK);

        $bidang = $this->bidangUser();

        $this->actingAs($bidang)
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/surat-keluar/permintaan-nomor', $this->payload([
                'attachment' => UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream'),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachment');

        $this->actingAs($bidang)
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/surat-keluar/permintaan-nomor', $this->payload([
                'attachment' => UploadedFile::fake()->create('besar.pdf', 11000, 'application/pdf'),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachment');
    }
}
