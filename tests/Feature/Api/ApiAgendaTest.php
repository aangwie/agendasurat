<?php

namespace Tests\Feature\Api;

use App\Models\Agenda;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAgendaTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(User $user): string
    {
        return ApiToken::issue($user)['token'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'date' => now()->addDay()->toDateString(),
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Ki Hajar Dewantara',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
            'tujuan' => null,
            'keterangan' => null,
            'person_in_charge' => 'Budi Santoso',
            'participants' => 'Rapat koordinasi verifikasi data',
            'jumlah_peserta' => 25,
        ], $overrides);
    }

    public function test_agenda_list_returns_payload_and_filters(): void
    {
        $user = User::factory()->create();

        Agenda::factory()->create([
            'date' => now()->addDays(2)->toDateString(),
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Ki Hajar Dewantara',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
            'person_in_charge' => 'Siti Aminah',
            'participants' => 'Rapat koordinasi kurikulum',
            'jumlah_peserta' => 30,
        ]);

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/agenda')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.place', 'Ki Hajar Dewantara')
            ->assertJsonPath('data.0.jam_range', '08:00 – 10:00')
            ->assertJsonPath('data.0.jenis_label', 'Ruangan')
            ->assertJsonPath('filters.total', 1)
            ->assertJsonPath('filters.upcoming', 1);
    }

    public function test_an_agenda_can_be_created_and_deleted_by_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $token = $this->tokenFor($admin);

        $response = $this->withToken($token)
            ->postJson('/api/v1/agenda', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('data.place', 'Ki Hajar Dewantara')
            ->assertJsonPath('data.jam_mulai', '08:00')
            ->assertJsonPath('data.can_delete', true);

        $id = $response->json('data.id');
        $this->assertDatabaseHas('agendas', ['id' => $id, 'place' => 'Ki Hajar Dewantara']);

        $this->withToken($token)
            ->deleteJson("/api/v1/agenda/{$id}")
            ->assertOk();

        $this->assertDatabaseCount('agendas', 0);
    }

    public function test_a_non_admin_cannot_delete_an_agenda_over_the_api(): void
    {
        $owner = User::factory()->create();

        $response = $this->withToken($this->tokenFor($owner))
            ->postJson('/api/v1/agenda', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('data.can_delete', false);

        $id = $response->json('data.id');

        $this->withToken($this->tokenFor($owner))
            ->deleteJson("/api/v1/agenda/{$id}")
            ->assertForbidden();

        $this->assertDatabaseHas('agendas', ['id' => $id]);
    }

    public function test_overlapping_room_booking_is_rejected(): void
    {
        $user = User::factory()->create();

        Agenda::factory()->create([
            'date' => now()->addDay()->toDateString(),
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Ki Hajar Dewantara',
            'jam_mulai' => '08:00',
            'jam_selesai' => '11:00',
            'participants' => 'Rapat pimpinan',
        ]);

        $this->withToken($this->tokenFor($user))
            ->postJson('/api/v1/agenda', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['jam_mulai']);
    }

    public function test_vehicle_booking_requires_destination(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->postJson('/api/v1/agenda', $this->payload([
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Kijang Inova',
                'jam_mulai' => null,
                'jam_selesai' => null,
                'tujuan' => null,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tujuan']);
    }

    public function test_availability_lists_bookings_on_a_date(): void
    {
        $user = User::factory()->create();

        Agenda::factory()->create([
            'date' => now()->addDay()->toDateString(),
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Dewi Sartika',
            'jam_mulai' => '13:00',
            'jam_selesai' => '15:00',
            'participants' => 'Sosialisasi kurikulum',
        ]);

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/agenda/ketersediaan?tanggal='.now()->addDay()->toDateString().'&jenis=ruangan')
            ->assertOk()
            ->assertJsonPath('jenis', 'ruangan')
            ->assertJsonCount(1, 'bookings')
            ->assertJsonPath('bookings.0.place', 'Dewi Sartika')
            ->assertJsonPath('bookings.0.jam_mulai', '13:00');
    }

    public function test_a_non_admin_creation_is_pending_and_admin_can_approve_it(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $response = $this->withToken($this->tokenFor($owner))
            ->postJson('/api/v1/agenda', $this->payload([
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Pickup',
                'jam_mulai' => null,
                'jam_selesai' => null,
                'tujuan' => 'Kecamatan Sukamaju',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.approval_status', Agenda::APPROVAL_PENDING)
            ->assertJsonPath('data.can_approve', false);

        $id = $response->json('data.id');

        $this->assertDatabaseHas('agendas', [
            'id' => $id,
            'approval_status' => Agenda::APPROVAL_PENDING,
            'requested_by' => $owner->id,
            'status' => null,
        ]);

        $this->withToken($this->tokenFor($admin))
            ->postJson("/api/v1/agenda/{$id}/setujui")
            ->assertOk()
            ->assertJsonPath('data.approval_status', Agenda::APPROVAL_APPROVED)
            ->assertJsonPath('data.status', Agenda::STATUS_DIPINJAM);

        $this->assertDatabaseHas('agendas', [
            'id' => $id,
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'status' => Agenda::STATUS_DIPINJAM,
            'reviewed_by' => $admin->id,
        ]);
    }

    public function test_a_non_admin_cannot_approve_a_request_over_the_api(): void
    {
        $owner = User::factory()->create();

        $agenda = Agenda::factory()->create([
            'approval_status' => Agenda::APPROVAL_PENDING,
            'requested_by' => $owner->id,
        ]);

        $this->withToken($this->tokenFor($owner))
            ->postJson("/api/v1/agenda/{$agenda->id}/setujui")
            ->assertForbidden();

        $this->assertSame(Agenda::APPROVAL_PENDING, $agenda->fresh()->approval_status);
    }

    public function test_an_admin_can_mark_a_vehicle_returned_over_the_api(): void
    {
        $admin = User::factory()->admin()->create();

        $agenda = Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'status' => Agenda::STATUS_DIPINJAM,
        ]);

        $tanggalKembali = now()->toDateString();

        $this->withToken($this->tokenFor($admin))
            ->postJson("/api/v1/agenda/{$agenda->id}/kembali", [
                'tanggal_kembali' => $tanggalKembali,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', Agenda::STATUS_TERSEDIA)
            ->assertJsonPath('data.tanggal_kembali', $tanggalKembali);
    }

    public function test_an_admin_can_cancel_a_vehicle_return_confirmation_over_the_api(): void
    {
        $admin = User::factory()->admin()->create();

        $agenda = Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'status' => Agenda::STATUS_TERSEDIA,
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'tanggal_kembali' => now()->toDateString(),
        ]);

        $this->withToken($this->tokenFor($admin))
            ->postJson("/api/v1/agenda/{$agenda->id}/batal-kembali")
            ->assertOk()
            ->assertJsonPath('data.status', Agenda::STATUS_DIPINJAM)
            ->assertJsonPath('data.tanggal_kembali', null)
            ->assertJsonPath('data.can_cancel_return', false);
    }

    public function test_a_non_admin_cannot_cancel_a_vehicle_return_over_the_api(): void
    {
        $agenda = Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'status' => Agenda::STATUS_TERSEDIA,
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'tanggal_kembali' => now()->toDateString(),
        ]);

        $this->withToken($this->tokenFor(User::factory()->create()))
            ->postJson("/api/v1/agenda/{$agenda->id}/batal-kembali")
            ->assertForbidden();

        $this->assertSame(Agenda::STATUS_TERSEDIA, $agenda->fresh()->status);
    }

    public function test_agenda_notifications_are_listed_and_cleared_after_seen(): void
    {
        $admin = User::factory()->admin()->create();
        $token = $this->tokenFor($admin);

        Agenda::factory()->create([
            'approval_status' => Agenda::APPROVAL_PENDING,
            'requested_by' => User::factory()->create()->id,
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/agenda/notifications')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.type', 'request');

        $this->withToken($token)
            ->postJson('/api/v1/agenda/notifications/seen')
            ->assertOk()
            ->assertJsonPath('count', 0);

        $this->withToken($token)
            ->getJson('/api/v1/agenda/notifications')
            ->assertOk()
            ->assertJsonPath('count', 0);
    }

    public function test_agenda_notifications_include_requests_and_reviews_for_all_roles(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $owner = User::factory()->create();

        Agenda::factory()->create([
            'approval_status' => Agenda::APPROVAL_PENDING,
            'requested_by' => $owner->id,
        ]);

        Agenda::factory()->create([
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'requested_by' => $owner->id,
            'reviewed_by' => $otherAdmin->id,
            'reviewed_at' => now(),
        ]);

        $this->withToken($this->tokenFor($admin))
            ->getJson('/api/v1/agenda/notifications')
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonFragment(['type' => 'request'])
            ->assertJsonFragment(['type' => 'approved']);

        $this->withToken($this->tokenFor($owner))
            ->getJson('/api/v1/agenda/notifications')
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonFragment(['type' => 'submitted'])
            ->assertJsonFragment(['type' => 'approved']);

        $this->withToken($this->tokenFor(User::factory()->create()))
            ->getJson('/api/v1/agenda/notifications')
            ->assertOk()
            ->assertJsonPath('count', 0);
    }
}
