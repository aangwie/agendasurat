<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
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

class ApiLetterNumberRequestTest extends TestCase
{
    use RefreshDatabase;

    private const GATEWAY_PHONE = '6281111111111';

    /**
     * Terbitkan token untuk pengguna tertentu.
     */
    private function tokenFor(User $user): string
    {
        return ApiToken::issue($user)['token'];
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
    private function requestPayload(array $overrides = []): array
    {
        return array_merge([
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function letterPayload(string $prefix = '400.3.5', array $overrides = []): array
    {
        return array_merge([
            'year' => 2026,
            'month' => 1,
            'code' => '00',
            'sub_code' => '01',
            'letter_prefix' => $prefix,
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ], $overrides);
    }

    public function test_a_bidang_user_can_request_a_task_letter_number_via_the_api(): void
    {
        $user = $this->bidangUser();

        $this->withToken($this->tokenFor($user))
            ->postJson('/api/v1/permintaan-nomor', $this->requestPayload([
                'letter_type' => LetterNumberRequest::TYPE_TASK,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.letter_type', LetterNumberRequest::TYPE_TASK)
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.kode_bidang', '408.37.06')
            ->assertJsonPath('data.status', LetterNumberRequest::STATUS_PENDING)
            ->assertJsonPath('pending_count', 1);

        $this->assertDatabaseHas('letter_number_requests', [
            'user_id' => $user->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'letter_prefix' => '400.3.5',
            'status' => LetterNumberRequest::STATUS_PENDING,
        ]);
    }

    public function test_an_administrator_cannot_request_a_letter_number_via_the_api(): void
    {
        $admin = User::factory()->admin()->create();

        $this->withToken($this->tokenFor($admin))
            ->postJson('/api/v1/permintaan-nomor', $this->requestPayload())
            ->assertForbidden();

        $this->assertDatabaseCount('letter_number_requests', 0);
    }

    public function test_the_request_queue_is_separated_by_letter_type(): void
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

        $admin = User::factory()->admin()->create();
        $token = $this->tokenFor($admin);

        $this->withToken($token)
            ->getJson('/api/v1/permintaan-nomor?letter_type=task')
            ->assertOk()
            ->assertJsonPath('is_admin', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.letter_prefix', '888.2.2')
            ->assertJsonPath('pending_count', 1);

        $this->withToken($token)
            ->getJson('/api/v1/permintaan-nomor?letter_type=outgoing')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.letter_prefix', '777.1.1');
    }

    public function test_a_bidang_user_only_sees_and_manages_their_own_requests(): void
    {
        $bidang = $this->bidangUser();
        $other = $this->bidangUser(['name' => 'Bidang Lain', 'kode_bidang' => '408.37.07']);

        $mine = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
        ]);

        LetterNumberRequest::factory()->create([
            'user_id' => $other->id,
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
            'letter_prefix' => '400.3.6',
            'subject' => 'Rapat Lain',
        ]);

        $token = $this->tokenFor($bidang);

        $this->withToken($token)
            ->getJson('/api/v1/permintaan-nomor?letter_type=outgoing')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);

        $this->withToken($token)
            ->putJson("/api/v1/permintaan-nomor/{$mine->id}", $this->requestPayload([
                'subject' => 'Undangan Rapat Koordinasi Revisi',
            ]))
            ->assertOk()
            ->assertJsonPath('data.subject', 'Undangan Rapat Koordinasi Revisi');

        $this->withToken($token)
            ->deleteJson("/api/v1/permintaan-nomor/{$mine->id}")
            ->assertOk();

        $this->assertDatabaseMissing('letter_number_requests', ['id' => $mine->id]);
    }

    public function test_a_bidang_user_cannot_update_or_delete_another_users_request(): void
    {
        $bidang = $this->bidangUser();
        $other = $this->bidangUser(['name' => 'Bidang Lain', 'kode_bidang' => '408.37.07']);

        $request = LetterNumberRequest::factory()->create([
            'user_id' => $other->id,
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);

        $token = $this->tokenFor($bidang);

        $this->withToken($token)
            ->putJson("/api/v1/permintaan-nomor/{$request->id}", $this->requestPayload())
            ->assertForbidden();

        $this->withToken($token)
            ->deleteJson("/api/v1/permintaan-nomor/{$request->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('letter_number_requests', ['id' => $request->id]);
    }

    public function test_an_administrator_can_cancel_a_pending_request(): void
    {
        $bidang = $this->bidangUser();
        $admin = User::factory()->admin()->create();

        $request = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);

        $this->withToken($this->tokenFor($admin))
            ->deleteJson("/api/v1/permintaan-nomor/{$request->id}")
            ->assertOk()
            ->assertJsonPath('data', null);

        // Permintaan yang dibatalkan admin ikut terhapus dari sisi pemohon.
        $this->assertDatabaseMissing('letter_number_requests', [
            'id' => $request->id,
        ]);

        $this->withToken($this->tokenFor($bidang))
            ->getJson('/api/v1/permintaan-nomor?letter_type=task')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_legacy_rejected_requests_are_hidden_from_the_bidang_history(): void
    {
        $bidang = $this->bidangUser();

        LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
            'subject' => 'Permintaan Surat Keluar Lama',
            'status' => LetterNumberRequest::STATUS_REJECTED,
        ]);

        LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'subject' => 'Permintaan Surat Tugas Lama',
            'status' => LetterNumberRequest::STATUS_REJECTED,
        ]);

        $token = $this->tokenFor($bidang);

        $this->withToken($token)
            ->getJson('/api/v1/permintaan-nomor?letter_type=outgoing')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withToken($token)
            ->getJson('/api/v1/permintaan-nomor?letter_type=task')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_a_bidang_user_can_upload_and_open_a_request_attachment_from_the_api(): void
    {
        Storage::fake(LetterNumberRequest::ATTACHMENT_DISK);

        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true, 'messageId' => 'MSG-API-ATT']),
        ]);

        $bidang = $this->bidangUser();
        User::factory()->admin()->create(['phone' => '6281222222222']);

        $this->withToken($this->tokenFor($bidang))
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/api/v1/permintaan-nomor', $this->requestPayload([
                'letter_type' => LetterNumberRequest::TYPE_TASK,
                'attachment' => UploadedFile::fake()->image('surat-tugas.png', 640, 480),
            ]))
            ->assertCreated()
            ->assertJsonPath('data.attachment_name', 'surat-tugas.png')
            ->assertJsonPath('data.attachment_kind', 'image')
            ->assertJsonStructure(['data' => ['attachment_url']]);

        $request = LetterNumberRequest::query()->firstOrFail();

        Storage::disk(LetterNumberRequest::ATTACHMENT_DISK)->assertExists($request->attachment_path);

        // Tautan bertanda tangan pada respons API dapat dibuka tanpa token.
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'api.permintaan-nomor.lampiran',
            now()->addMinutes(10),
            ['letterNumberRequest' => $request->id],
            absolute: false,
        );

        $this->get($url)->assertOk();
    }

    public function test_the_api_rejects_unsupported_request_attachments(): void
    {
        Storage::fake(LetterNumberRequest::ATTACHMENT_DISK);

        $bidang = $this->bidangUser();

        $this->withToken($this->tokenFor($bidang))
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/api/v1/permintaan-nomor', $this->requestPayload([
                'attachment' => UploadedFile::fake()->create('dokumen.docx', 20, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachment');
    }

    public function test_creating_a_task_letter_with_a_request_id_fulfils_the_request_and_notifies_the_bidang(): void
    {
        config(['whatsapp-gateway.notify_letters' => true]);
        config(['whatsapp-gateway.device_suffix' => '']);
        AppSetting::put('whatsapp_session_device', 'agenda-surat');
        AppSetting::put('whatsapp_session_phone', self::GATEWAY_PHONE);

        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true, 'messageId' => 'MSG-API-1']),
        ]);

        $bidang = $this->bidangUser();
        $admin = User::factory()->admin()->create(['phone' => '6281222222222']);

        $request = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'kode_bidang' => '408.37.06',
            'bidang_name' => $bidang->name,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ]);

        $this->withToken($this->tokenFor($admin))
            ->postJson('/api/v1/surat-tugas', $this->letterPayload('400.3.5', [
                'bidang_user_id' => $bidang->id,
                'request_id' => $request->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.module', 'surat-tugas');

        $letter = TaskLetter::query()->firstOrFail();

        $this->assertDatabaseHas('letter_number_requests', [
            'id' => $request->id,
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'task_letter_id' => $letter->id,
            'fulfilled_notify_status' => 'sent',
        ]);

        Http::assertSent(function (Request $sent) use ($letter): bool {
            $message = (string) ($sent['pesan'] ?? '');

            return str_ends_with($sent->url(), '/send')
                && str_contains($message, 'Nomor Surat Tugas Anda Sudah Terbit')
                && str_contains($message, $letter->fullCode());
        });

        // Administrator yang menanggapi tidak menerima notifikasi surat baru.
        Http::assertNotSent(fn (Request $sent): bool => str_ends_with($sent->url(), '/send')
            && $sent['nomor_penerima'] === '6281222222222');
    }

    public function test_an_outgoing_letter_does_not_fulfil_a_task_request_via_the_api(): void
    {
        $bidang = $this->bidangUser();
        $admin = User::factory()->admin()->create();

        $request = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'kode_bidang' => '408.37.06',
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'letter_date' => '2026-01-12',
        ]);

        $this->withToken($this->tokenFor($admin))
            ->postJson('/api/v1/surat-keluar', $this->letterPayload('400.3.5', [
                'bidang_user_id' => $bidang->id,
            ]))
            ->assertCreated();

        $this->assertDatabaseHas('letter_number_requests', [
            'id' => $request->id,
            'status' => LetterNumberRequest::STATUS_PENDING,
            'outgoing_letter_id' => null,
            'task_letter_id' => null,
        ]);
    }

    public function test_deleting_a_letter_via_the_api_removes_its_fulfilled_request_log(): void
    {
        $bidang = $this->bidangUser();
        $admin = User::factory()->admin()->create();

        $letter = OutgoingLetter::factory()->create([
            'user_id' => $admin->id,
            'kode_bidang' => '408.37.06',
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
        ]);

        $request = LetterNumberRequest::factory()->create([
            'user_id' => $bidang->id,
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
            'letter_prefix' => '400.3.5',
            'subject' => 'Undangan Rapat Koordinasi',
            'status' => LetterNumberRequest::STATUS_FULFILLED,
            'outgoing_letter_id' => $letter->id,
            'fulfilled_at' => now(),
        ]);

        $this->withToken($this->tokenFor($admin))
            ->deleteJson("/api/v1/surat-keluar/{$letter->id}")
            ->assertOk();

        $this->assertDatabaseMissing('outgoing_letters', ['id' => $letter->id]);
        $this->assertDatabaseMissing('letter_number_requests', ['id' => $request->id]);
    }
}
