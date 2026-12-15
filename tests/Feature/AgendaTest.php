<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgendaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'date' => now()->addDay()->format('Y-m-d'),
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

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/agenda')->assertRedirect(route('login'));
        $this->post('/agenda', $this->payload())->assertRedirect(route('login'));
    }

    public function test_the_agenda_table_is_rendered_with_actions(): void
    {
        Agenda::factory()->create([
            'date' => '2026-08-12',
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Ki Hajar Dewantara',
            'jam_mulai' => '08:00',
            'jam_selesai' => '11:30',
            'person_in_charge' => 'Siti Aminah',
            'participants' => 'Rapat koordinasi kurikulum',
            'jumlah_peserta' => 30,
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/agenda')
            ->assertOk()
            ->assertSee('Tanggal')
            ->assertSee('Tempat / Kendaraan')
            ->assertSee('Penanggung Jawab')
            ->assertSee('Kegiatan')
            ->assertSee('Jumlah Peserta')
            ->assertSee('12 Agustus 2026')
            ->assertSee('Ki Hajar Dewantara')
            ->assertSee('08:00 – 11:30')
            ->assertSee('Siti Aminah')
            ->assertSee('Rapat koordinasi kurikulum')
            ->assertSee('Ruangan')
            ->assertSee('data-table-search', escape: false)
            ->assertSee('10 data')
            ->assertSee('data-agenda-edit', escape: false)
            ->assertSee('data-confirm-delete', escape: false)
            ->assertSee('data-agenda-modal', escape: false)
            ->assertSee('name="jenis_pinjaman"', escape: false)
            ->assertSee('name="jam_mulai"', escape: false)
            ->assertSee('name="jam_selesai"', escape: false);
    }

    public function test_an_agenda_can_be_created(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload())
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('agendas', [
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Ki Hajar Dewantara',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
            'person_in_charge' => 'Budi Santoso',
            'participants' => 'Rapat koordinasi verifikasi data',
            'jumlah_peserta' => 25,
        ]);
    }

    public function test_a_custom_room_name_is_saved_when_choosing_the_lainnya_option(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'ruangan',
                'place' => 'Ruang Rapat Lama',
            ]))
            ->assertRedirect(route('agenda.index'));

        $this->assertDatabaseHas('agendas', [
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Ruang Rapat Lama',
            'keterangan' => null,
        ]);
    }

    public function test_the_jenis_pinjaman_is_required(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload(['jenis_pinjaman' => '']))
            ->assertSessionHasErrors('jenis_pinjaman');
    }

    public function test_a_room_using_the_lainnya_option_must_have_its_name_typed(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'ruangan',
                'place' => 'Lainnya',
            ]))
            ->assertSessionHasErrors('place');
    }

    public function test_a_kendaraan_requires_a_destination(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Kijang Inova',
                'tujuan' => '',
            ]))
            ->assertSessionHasErrors('tujuan');
    }

    public function test_a_kendaraan_is_saved_with_destination(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Kijang Inova',
                'tujuan' => 'Kecamatan Sukamaju',
            ]))
            ->assertRedirect(route('agenda.index'));

        $this->assertDatabaseHas('agendas', [
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Kijang Inova',
            'tujuan' => 'Kecamatan Sukamaju',
        ]);
    }

    public function test_a_kendaraan_with_the_lainnya_option_requires_its_keterangan(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Lainnya',
                'tujuan' => 'Kecamatan Sukamaju',
                'keterangan' => '',
            ]))
            ->assertSessionHasErrors('keterangan');

        $this->actingAs($user)
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Lainnya',
                'tujuan' => 'Kecamatan Sukamaju',
                'keterangan' => 'Elf 12 kursi',
            ]))
            ->assertRedirect(route('agenda.index'));

        $this->assertDatabaseHas('agendas', [
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Lainnya',
            'keterangan' => 'Elf 12 kursi',
        ]);
    }

    public function test_the_tujuan_and_keterangan_are_ignored_for_rooms(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'ruangan',
                'place' => 'Kartini',
                'tujuan' => 'Tujuan tidak relevan',
                'keterangan' => 'Keterangan tidak relevan',
            ]))
            ->assertRedirect(route('agenda.index'));

        $this->assertDatabaseHas('agendas', [
            'place' => 'Kartini',
            'tujuan' => null,
            'keterangan' => null,
        ]);
    }

    public function test_room_time_range_is_required(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'ruangan',
                'place' => 'Kartini',
                'jam_mulai' => '',
                'jam_selesai' => '',
            ]))
            ->assertSessionHasErrors(['jam_mulai', 'jam_selesai']);
    }

    public function test_the_end_time_must_be_after_the_start_time(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'jam_mulai' => '10:00',
                'jam_selesai' => '09:00',
            ]))
            ->assertSessionHasErrors('jam_selesai');
    }

    public function test_a_room_can_be_booked_again_after_the_previous_end_time(): void
    {
        // Ruangan dipakai 08:00–12:30.
        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'ruangan',
                'place' => 'Kartini',
                'jam_mulai' => '08:00',
                'jam_selesai' => '12:30',
                'participants' => 'Rapat pagi',
            ]))
            ->assertRedirect(route('agenda.index'));

        // Peminjaman berikutnya 12:50–15:00 pada tanggal yang sama diizinkan.
        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'ruangan',
                'place' => 'Kartini',
                'jam_mulai' => '12:50',
                'jam_selesai' => '15:00',
                'participants' => 'Rapat siang',
            ]))
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Agenda::query()->where('place', 'Kartini')->count());
    }

    public function test_a_room_cannot_be_booked_when_the_time_range_overlaps(): void
    {
        Agenda::factory()->create([
            'date' => now()->addDay()->format('Y-m-d'),
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Ki Hajar Dewantara',
            'jam_mulai' => '08:00',
            'jam_selesai' => '12:30',
            'participants' => 'Rapat pagi',
        ]);

        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'ruangan',
                'place' => 'Ki Hajar Dewantara',
                'jam_mulai' => '12:00',
                'jam_selesai' => '14:00',
            ]))
            ->assertSessionHasErrors('jam_mulai');

        $this->assertSame(1, Agenda::query()->where('place', 'Ki Hajar Dewantara')->count());
    }

    public function test_a_vehicle_cannot_be_booked_twice_on_the_same_date(): void
    {
        Agenda::factory()->create([
            'date' => now()->addDay()->format('Y-m-d'),
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Pickup',
            'jam_mulai' => null,
            'jam_selesai' => null,
            'status' => Agenda::STATUS_DIPINJAM,
            'tujuan' => 'Kecamatan Sukamaju',
            'participants' => 'Monitoring sekolah',
        ]);

        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Pickup',
                'jam_mulai' => null,
                'jam_selesai' => null,
                'tujuan' => 'Kecamatan Sukamaju',
            ]))
            ->assertSessionHasErrors('place');

        $this->assertSame(1, Agenda::query()->where('place', 'Pickup')->count());
    }

    public function test_a_vehicle_is_available_on_another_date(): void
    {
        Agenda::factory()->create([
            'date' => now()->addDay()->format('Y-m-d'),
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Kijang Inova',
            'jam_mulai' => null,
            'jam_selesai' => null,
            'status' => Agenda::STATUS_TERSEDIA,
            'tujuan' => 'Kecamatan Sukamaju',
        ]);

        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'date' => now()->addDays(3)->format('Y-m-d'),
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Kijang Inova',
                'jam_mulai' => null,
                'jam_selesai' => null,
                'status' => Agenda::STATUS_TERSEDIA,
                'tujuan' => 'Dinas Pendidikan Provinsi',
            ]))
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Agenda::query()->where('place', 'Kijang Inova')->count());
    }

    public function test_a_vehicle_status_is_saved(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Pickup',
                'status' => Agenda::STATUS_DIPINJAM,
                'tujuan' => 'Kecamatan Sukamaju',
            ]))
            ->assertRedirect(route('agenda.index'));

        $this->assertDatabaseHas('agendas', [
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Pickup',
            'status' => Agenda::STATUS_DIPINJAM,
        ]);
    }

    public function test_a_vehicle_marked_dipinjam_cannot_be_booked_on_another_date(): void
    {
        Agenda::factory()->create([
            'date' => now()->addDay()->format('Y-m-d'),
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Pickup',
            'jam_mulai' => null,
            'jam_selesai' => null,
            'status' => Agenda::STATUS_DIPINJAM,
            'tujuan' => 'Kecamatan Sukamaju',
        ]);

        $this->actingAs(User::factory()->create())
            ->post('/agenda', $this->payload([
                'date' => now()->addDays(5)->format('Y-m-d'),
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Pickup',
                'jam_mulai' => null,
                'jam_selesai' => null,
                'status' => Agenda::STATUS_TERSEDIA,
                'tujuan' => 'Dinas Pendidikan Provinsi',
            ]))
            ->assertSessionHasErrors('place');

        $this->assertSame(1, Agenda::query()->where('place', 'Pickup')->count());
    }

    public function test_a_vehicle_can_be_booked_again_after_its_status_is_changed_to_tersedia(): void
    {
        $agenda = Agenda::factory()->create([
            'date' => now()->addDay()->format('Y-m-d'),
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Pickup',
            'jam_mulai' => null,
            'jam_selesai' => null,
            'status' => Agenda::STATUS_DIPINJAM,
            'tujuan' => 'Kecamatan Sukamaju',
        ]);

        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->put("/agenda/{$agenda->id}", $this->payload([
                'date' => now()->addDay()->format('Y-m-d'),
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Pickup',
                'jam_mulai' => null,
                'jam_selesai' => null,
                'status' => Agenda::STATUS_TERSEDIA,
                'tanggal_kembali' => now()->addDay()->format('Y-m-d'),
                'tujuan' => 'Kecamatan Sukamaju',
            ]))
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(Agenda::STATUS_TERSEDIA, $agenda->fresh()->status);

        $this->actingAs($user)
            ->post('/agenda', $this->payload([
                'date' => now()->addDays(5)->format('Y-m-d'),
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Pickup',
                'jam_mulai' => null,
                'jam_selesai' => null,
                'tujuan' => 'Dinas Pendidikan Provinsi',
            ]))
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Agenda::query()->where('place', 'Pickup')->count());
    }

    public function test_a_vehicle_can_be_booked_again_on_the_same_date_after_it_is_marked_tersedia(): void
    {
        $date = now()->addDay()->format('Y-m-d');

        $agenda = Agenda::factory()->create([
            'date' => $date,
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Pickup',
            'jam_mulai' => null,
            'jam_selesai' => null,
            'status' => Agenda::STATUS_DIPINJAM,
            'tujuan' => 'Kecamatan Sukamaju',
        ]);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post("/agenda/{$agenda->id}/kembali", ['tanggal_kembali' => $date])
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(Agenda::STATUS_TERSEDIA, $agenda->fresh()->status);

        $this->actingAs($admin)
            ->getJson("/agenda/ketersediaan?tanggal={$date}&jenis=kendaraan")
            ->assertOk()
            ->assertJsonCount(0, 'bookings');

        $this->actingAs($admin)
            ->post('/agenda', $this->payload([
                'date' => $date,
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Pickup',
                'jam_mulai' => null,
                'jam_selesai' => null,
                'tujuan' => 'Dinas Pendidikan Provinsi',
            ]))
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Agenda::query()->where('place', 'Pickup')->count());
    }

    public function test_updating_an_agenda_does_not_conflict_with_itself(): void
    {
        $agenda = Agenda::factory()->create([
            'date' => now()->addDay()->format('Y-m-d'),
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Dewi Sartika',
            'jam_mulai' => '08:00',
            'jam_selesai' => '10:00',
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->put("/agenda/{$agenda->id}", $this->payload([
                'place' => 'Dewi Sartika',
                'jam_mulai' => '08:00',
                'jam_selesai' => '11:00',
            ]))
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('11:00', substr((string) $agenda->fresh()->jam_selesai, 0, 5));
    }

    public function test_the_availability_endpoint_lists_the_bookings(): void
    {
        Agenda::factory()->create([
            'date' => '2026-09-10',
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Kartini',
            'jam_mulai' => '08:00',
            'jam_selesai' => '12:30',
            'participants' => 'Rapat pagi',
        ]);

        $this->actingAs(User::factory()->create())
            ->getJson('/agenda/ketersediaan?tanggal=2026-09-10&jenis=ruangan')
            ->assertOk()
            ->assertJsonPath('bookings.0.place', 'Kartini')
            ->assertJsonPath('bookings.0.jam_mulai', '08:00')
            ->assertJsonPath('bookings.0.jam_selesai', '12:30');
    }

    public function test_creating_requires_all_fields(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/agenda', [])
            ->assertSessionHasErrors(['date', 'jenis_pinjaman', 'place', 'person_in_charge', 'participants'])
            ->assertSessionHas('open_form', 'create');
    }

    public function test_an_agenda_can_be_updated(): void
    {
        $agenda = Agenda::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->put("/agenda/{$agenda->id}", $this->payload([
                'place' => 'Dewi Sartika',
                'participants' => 'Panitia Kegiatan',
                'jumlah_peserta' => 12,
            ]))
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('agendas', [
            'id' => $agenda->id,
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Dewi Sartika',
            'participants' => 'Panitia Kegiatan',
            'jumlah_peserta' => 12,
        ]);
    }

    public function test_an_agenda_can_be_deleted(): void
    {
        $agenda = Agenda::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->delete("/agenda/{$agenda->id}")
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('agendas', ['id' => $agenda->id]);
    }

    public function test_search_filters_by_place_person_and_participants(): void
    {
        Agenda::factory()->create(['place' => 'Aula Dinas', 'person_in_charge' => 'Budi', 'participants' => 'Kepala Sekolah']);
        Agenda::factory()->create(['place' => 'Gedung Karya', 'person_in_charge' => 'Siti', 'participants' => 'Panitia']);

        $user = User::factory()->create();

        $this->actingAs($user)->get('/agenda?q=karya')
            ->assertOk()->assertSee('Gedung Karya')->assertDontSee('Aula Dinas');

        $this->actingAs($user)->get('/agenda?q=siti')
            ->assertOk()->assertSee('Siti')->assertDontSee('Budi');

        $this->actingAs($user)->get('/agenda?q=panitia')
            ->assertOk()->assertSee('Panitia')->assertDontSee('Kepala Sekolah');
    }

    public function test_search_filters_by_vehicle_destination(): void
    {
        Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Pickup',
            'tujuan' => 'Kecamatan Sukamaju',
        ]);

        Agenda::factory()->create([
            'jenis_pinjaman' => 'ruangan',
            'place' => 'Kartini',
            'tujuan' => null,
        ]);

        $this->actingAs(User::factory()->create())
            ->get('/agenda?q=sukamaju')
            ->assertOk()
            ->assertSee('Pickup')
            ->assertDontSee('Kartini');
    }

    public function test_pagination_slices_the_dataset(): void
    {
        Agenda::factory()->count(12)->create();

        $user = User::factory()->create();

        $first = $this->actingAs($user)->get('/agenda');
        $first->assertOk()->assertSee('1–10');
        $this->assertSame(10, substr_count($first->getContent(), 'data-row'));

        $second = $this->actingAs($user)->get('/agenda?page=2');
        $second->assertOk();
        $this->assertSame(2, substr_count($second->getContent(), 'data-row'));
    }

    public function test_ajax_requests_only_return_the_table_partial(): void
    {
        Agenda::factory()->create(['place' => 'Aula Dinas']);

        $this->actingAs(User::factory()->create())
            ->get('/agenda', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('Aula Dinas')
            ->assertDontSee('<html', escape: false)
            ->assertDontSee('Tambah Agenda');
    }

    public function test_a_non_admin_agenda_request_waits_for_approval(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/agenda', $this->payload([
                'jenis_pinjaman' => 'kendaraan',
                'place' => 'Pickup',
                'jam_mulai' => null,
                'jam_selesai' => null,
                'status' => Agenda::STATUS_TERSEDIA,
                'tujuan' => 'Kecamatan Sukamaju',
            ]))
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHas('status');

        $agenda = Agenda::query()->firstOrFail();

        $this->assertSame(Agenda::APPROVAL_PENDING, $agenda->approval_status);
        $this->assertSame($user->id, (int) $agenda->requested_by);
        $this->assertNull($agenda->status);
        $this->assertNull($agenda->tanggal_kembali);
    }

    public function test_an_admin_can_approve_a_request(): void
    {
        $owner = User::factory()->create();

        $agenda = Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Pickup',
            'status' => null,
            'approval_status' => Agenda::APPROVAL_PENDING,
            'requested_by' => $owner->id,
        ]);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post("/agenda/{$agenda->id}/setujui")
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHas('status');

        $agenda->refresh();

        $this->assertSame(Agenda::APPROVAL_APPROVED, $agenda->approval_status);
        $this->assertSame(Agenda::STATUS_DIPINJAM, $agenda->status);
        $this->assertSame($admin->id, (int) $agenda->reviewed_by);
        $this->assertNotNull($agenda->reviewed_at);
    }

    public function test_an_admin_can_reject_a_request_with_a_reason(): void
    {
        $owner = User::factory()->create();

        $agenda = Agenda::factory()->create([
            'approval_status' => Agenda::APPROVAL_PENDING,
            'requested_by' => $owner->id,
        ]);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post("/agenda/{$agenda->id}/tolak", [
                'review_note' => 'Jadwal bentrok dengan kegiatan lain.',
            ])
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHas('status');

        $agenda->refresh();

        $this->assertSame(Agenda::APPROVAL_REJECTED, $agenda->approval_status);
        $this->assertSame('Jadwal bentrok dengan kegiatan lain.', $agenda->review_note);
        $this->assertNull($agenda->status);
        $this->assertSame($admin->id, (int) $agenda->reviewed_by);
    }

    public function test_a_non_admin_cannot_approve_or_reject_requests(): void
    {
        $owner = User::factory()->create();

        $agenda = Agenda::factory()->create([
            'approval_status' => Agenda::APPROVAL_PENDING,
            'requested_by' => $owner->id,
        ]);

        $this->actingAs($owner)
            ->post("/agenda/{$agenda->id}/setujui")
            ->assertForbidden();

        $this->actingAs($owner)
            ->post("/agenda/{$agenda->id}/tolak")
            ->assertForbidden();

        $this->assertSame(Agenda::APPROVAL_PENDING, $agenda->fresh()->approval_status);
    }

    public function test_a_non_admin_only_sees_approved_agendas_and_their_own_requests(): void
    {
        $user = User::factory()->create();

        Agenda::factory()->create(['place' => 'Aula Disetujui']);
        Agenda::factory()->create([
            'place' => 'Rahasia Bidang Lain',
            'approval_status' => Agenda::APPROVAL_PENDING,
            'requested_by' => User::factory()->create()->id,
        ]);
        Agenda::factory()->create([
            'place' => 'Permintaan Sendiri',
            'approval_status' => Agenda::APPROVAL_PENDING,
            'requested_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get('/agenda')
            ->assertOk()
            ->assertSee('Aula Disetujui')
            ->assertSee('Permintaan Sendiri')
            ->assertDontSee('Rahasia Bidang Lain');
    }

    public function test_a_non_admin_cannot_edit_or_delete_an_approved_agenda(): void
    {
        $agenda = Agenda::factory()->create();

        $this->actingAs(User::factory()->create())
            ->put("/agenda/{$agenda->id}", $this->payload())
            ->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->delete("/agenda/{$agenda->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('agendas', ['id' => $agenda->id]);
    }

    public function test_a_non_admin_can_edit_but_cannot_delete_their_own_pending_request(): void
    {
        $user = User::factory()->create();

        $agenda = Agenda::factory()->create([
            'approval_status' => Agenda::APPROVAL_PENDING,
            'requested_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->put("/agenda/{$agenda->id}", $this->payload([
                'place' => 'Dewi Sartika',
                'participants' => 'Rapat pemohon',
            ]))
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('agendas', [
            'id' => $agenda->id,
            'place' => 'Dewi Sartika',
            'participants' => 'Rapat pemohon',
        ]);

        $this->actingAs($user)
            ->delete("/agenda/{$agenda->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('agendas', ['id' => $agenda->id]);
    }

    public function test_a_returned_vehicle_requires_a_return_date(): void
    {
        $agenda = Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'status' => Agenda::STATUS_DIPINJAM,
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->post("/agenda/{$agenda->id}/kembali", [])
            ->assertSessionHasErrors('tanggal_kembali');

        $this->assertSame(Agenda::STATUS_DIPINJAM, $agenda->fresh()->status);
    }

    public function test_an_admin_can_mark_a_vehicle_returned(): void
    {
        $agenda = Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'status' => Agenda::STATUS_DIPINJAM,
        ]);

        $tanggalKembali = now()->toDateString();

        $this->actingAs(User::factory()->admin()->create())
            ->post("/agenda/{$agenda->id}/kembali", [
                'tanggal_kembali' => $tanggalKembali,
            ])
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHas('status');

        $agenda->refresh();

        $this->assertSame(Agenda::STATUS_TERSEDIA, $agenda->status);
        $this->assertSame($tanggalKembali, $agenda->tanggal_kembali?->format('Y-m-d'));
    }

    public function test_a_non_admin_cannot_mark_a_vehicle_returned(): void
    {
        $agenda = Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'status' => Agenda::STATUS_DIPINJAM,
        ]);

        $this->actingAs(User::factory()->create())
            ->post("/agenda/{$agenda->id}/kembali", [
                'tanggal_kembali' => now()->toDateString(),
            ])
            ->assertForbidden();

        $this->assertSame(Agenda::STATUS_DIPINJAM, $agenda->fresh()->status);
    }

    public function test_a_returned_vehicle_shows_the_cancel_return_action(): void
    {
        $agenda = Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Pickup',
            'status' => Agenda::STATUS_TERSEDIA,
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'tanggal_kembali' => now()->toDateString(),
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/agenda')
            ->assertOk()
            ->assertSee('data-confirm-action', escape: false)
            ->assertSee('Batalkan konfirmasi kendaraan kembali', escape: false)
            ->assertSee(route('agenda.return.cancel', $agenda), escape: false);
    }

    public function test_an_admin_can_cancel_a_vehicle_return_confirmation(): void
    {
        $agenda = Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'place' => 'Pickup',
            'status' => Agenda::STATUS_TERSEDIA,
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'tanggal_kembali' => now()->toDateString(),
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->post("/agenda/{$agenda->id}/batal-kembali")
            ->assertRedirect(route('agenda.index'))
            ->assertSessionHas('status');

        $agenda->refresh();

        $this->assertSame(Agenda::STATUS_DIPINJAM, $agenda->status);
        $this->assertNull($agenda->tanggal_kembali);
    }

    public function test_a_non_admin_cannot_cancel_a_vehicle_return_confirmation(): void
    {
        $agenda = Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'status' => Agenda::STATUS_TERSEDIA,
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'tanggal_kembali' => now()->toDateString(),
        ]);

        $this->actingAs(User::factory()->create())
            ->post("/agenda/{$agenda->id}/batal-kembali")
            ->assertForbidden();

        $this->assertSame(Agenda::STATUS_TERSEDIA, $agenda->fresh()->status);
        $this->assertNotNull($agenda->fresh()->tanggal_kembali);
    }

    public function test_only_a_returned_vehicle_can_have_its_return_confirmation_cancelled(): void
    {
        $admin = User::factory()->admin()->create();

        $stillBorrowed = Agenda::factory()->create([
            'jenis_pinjaman' => 'kendaraan',
            'status' => Agenda::STATUS_DIPINJAM,
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'tanggal_kembali' => null,
        ]);

        $room = Agenda::factory()->create([
            'jenis_pinjaman' => 'ruangan',
            'status' => null,
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'tanggal_kembali' => now()->toDateString(),
        ]);

        $this->actingAs($admin)
            ->post("/agenda/{$stillBorrowed->id}/batal-kembali")
            ->assertNotFound();

        $this->actingAs($admin)
            ->post("/agenda/{$room->id}/batal-kembali")
            ->assertNotFound();
    }

    public function test_the_agenda_badge_counts_requests_and_reviews_for_every_role(): void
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

        Agenda::factory()->create([
            'approval_status' => Agenda::APPROVAL_REJECTED,
            'requested_by' => $owner->id,
            'reviewed_by' => $otherAdmin->id,
            'reviewed_at' => now(),
        ]);

        $expected = [
            'pending' => 1,
            'approved' => 1,
            'rejected' => 1,
            'reviewed' => 2,
            'total' => 3,
        ];

        // Administrator melihat permintaan baru dan tanggapan admin lain.
        $this->assertSame($expected, Agenda::sidebarBadge($admin));

        // Pemohon melihat permintaannya sendiri dan tanggapannya.
        $this->assertSame($expected, Agenda::sidebarBadge($owner));

        // Akun bidang lain tidak menerima balon untuk permintaan orang lain.
        $this->assertSame(0, Agenda::sidebarBadge(User::factory()->create())['total']);
    }

    public function test_an_admin_does_not_get_a_badge_for_their_own_review(): void
    {
        $admin = User::factory()->admin()->create();

        Agenda::factory()->create([
            'approval_status' => Agenda::APPROVAL_APPROVED,
            'requested_by' => User::factory()->create()->id,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);

        $this->assertSame(0, Agenda::sidebarBadge($admin)['total']);
    }

    public function test_the_agenda_badge_title_summarises_pending_and_reviewed_counts(): void
    {
        $this->assertSame('2 permintaan menunggu persetujuan', Agenda::sidebarBadgeTitle([
            'pending' => 2,
            'approved' => 0,
            'rejected' => 0,
            'reviewed' => 0,
            'total' => 2,
        ]));

        $this->assertSame('1 menunggu · 2 disetujui · 1 ditolak', Agenda::sidebarBadgeTitle([
            'pending' => 1,
            'approved' => 2,
            'rejected' => 1,
            'reviewed' => 3,
            'total' => 4,
        ]));

        $this->assertNull(Agenda::sidebarBadgeTitle([
            'pending' => 0,
            'approved' => 0,
            'rejected' => 0,
            'reviewed' => 0,
            'total' => 0,
        ]));
    }

    public function test_opening_the_agenda_menu_clears_the_notification_badge(): void
    {
        $admin = User::factory()->admin()->create();

        Agenda::factory()->create([
            'approval_status' => Agenda::APPROVAL_PENDING,
            'requested_by' => User::factory()->create()->id,
        ]);

        $this->assertSame(1, Agenda::sidebarBadge($admin)['total']);

        $this->actingAs($admin)->get('/agenda')->assertOk();

        $this->assertSame(0, Agenda::sidebarBadge($admin)['total']);
    }
}
