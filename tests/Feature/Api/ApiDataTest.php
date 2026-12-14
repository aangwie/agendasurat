<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\IncomingLetter;
use App\Models\JadwalKegiatan;
use App\Models\OutgoingLetter;
use App\Models\Pegawai;
use App\Models\TaskLetter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApiDataTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Terbitkan token untuk pengguna tertentu.
     */
    private function tokenFor(User $user): string
    {
        return ApiToken::issue($user)['token'];
    }

    public function test_dashboard_returns_stats_and_upcoming_items(): void
    {
        $user = User::factory()->admin()->create();

        IncomingLetter::factory()->count(2)->create([
            'received_date' => now()->subDays(2)->toDateString(),
        ]);
        OutgoingLetter::factory()->create();
        TaskLetter::factory()->create();
        JadwalKegiatan::factory()->create(['tanggal_kegiatan' => now()->addDays(3)->toDateString()]);

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.0.key', 'incoming')
            ->assertJsonPath('stats.0.value', 2)
            ->assertJsonPath('stats.3.value', 4)
            ->assertJsonCount(2, 'recent_letters')
            ->assertJsonCount(1, 'upcoming_jadwals')
            ->assertJsonPath('user.is_admin', true)
            ->assertJsonStructure(['greeting', 'today', 'upcoming_agendas']);
    }

    public function test_incoming_letters_can_be_filtered_by_year_and_search(): void
    {
        $user = User::factory()->admin()->create();
        $year = (int) now()->year;

        IncomingLetter::factory()->create([
            'agenda_number' => '10',
            'received_date' => now()->subDays(2)->toDateString(),
            'letter_date' => now()->subDays(3)->toDateString(),
            'sender' => 'Inspektorat Daerah',
            'subject' => 'Permohonan Data Rekapitulasi',
            'sifat' => ['segera'],
        ]);

        IncomingLetter::factory()->create([
            'agenda_number' => '11',
            'received_date' => now()->subDays(4)->toDateString(),
            'letter_date' => now()->subDays(5)->toDateString(),
            'sender' => 'Dinas Pendidikan Provinsi',
            'subject' => 'Undangan Rapat Koordinasi',
            'sifat' => [],
        ]);

        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->getJson("/api/v1/surat-masuk?tahun={$year}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('filters.can_manage', true)
            ->assertJsonPath('filters.tahun', $year);

        $this->withToken($token)
            ->getJson("/api/v1/surat-masuk?tahun={$year}&q=Inspektorat")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sender', 'Inspektorat Daerah')
            ->assertJsonPath('data.0.sifat_labels.0', 'Segera/Penting');
    }

    public function test_incoming_letter_list_includes_disposition_target_alias(): void
    {
        $viewer = User::factory()->admin()->create();
        $bidang = User::factory()->create([
            'name' => 'Bidang Pembinaan Sekolah Dasar (SD)',
            'alias' => 'SD',
            'kode_bidang' => '408.37.03',
        ]);

        $letter = IncomingLetter::factory()->create([
            'received_date' => now()->toDateString(),
            'letter_date' => now()->toDateString(),
        ]);

        $letter->dispositions()->create([
            'kode_bidang' => '408.37.03',
            'bidang_name' => $bidang->name,
            'user_id' => $bidang->id,
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $this->withToken($this->tokenFor($viewer))
            ->getJson('/api/v1/surat-masuk?tahun='.now()->year)
            ->assertOk()
            ->assertJsonPath('data.0.disposition_targets.0.alias', 'SD')
            ->assertJsonPath('data.0.disposition_targets.0.label', 'SD')
            ->assertJsonPath('data.0.disposition_targets.0.kode_bidang', '408.37.03');
    }

    public function test_incoming_letter_detail_includes_dispositions(): void
    {
        $user = User::factory()->admin()->create();

        $letter = IncomingLetter::factory()->create([
            'received_date' => now()->toDateString(),
            'letter_date' => now()->toDateString(),
        ]);

        $this->withToken($this->tokenFor($user))
            ->getJson("/api/v1/surat-masuk/{$letter->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $letter->id)
            ->assertJsonStructure(['data' => ['dispositions', 'attachment', 'created_at_label']]);
    }

    public function test_an_administrator_can_create_an_incoming_letter(): void
    {
        $manager = User::factory()->admin()->create(['kode_bidang' => IncomingLetter::MANAGER_KODE_BIDANG]);

        $response = $this->withToken($this->tokenFor($manager))
            ->postJson('/api/v1/surat-masuk', [
                'agenda_number' => '0',
                'received_date' => now()->toDateString(),
                'letter_date' => now()->subDay()->toDateString(),
                'letter_number' => '005/123/DISDIK/'.now()->year,
                'sender' => 'Dinas Pendidikan Provinsi',
                'subject' => 'Undangan Rapat Koordinasi Tata Usaha',
                'sifat' => ['terbuka'],
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.sender', 'Dinas Pendidikan Provinsi')
            ->assertJsonPath('data.sifat_labels.0', 'Terbuka');

        $this->assertDatabaseCount('incoming_letters', 1);
    }

    public function test_a_read_only_user_cannot_create_an_incoming_letter(): void
    {
        $viewer = User::factory()->create(['kode_bidang' => '408.37.06']);

        $this->withToken($this->tokenFor($viewer))
            ->postJson('/api/v1/surat-masuk', [
                'agenda_number' => '0',
                'received_date' => now()->toDateString(),
                'letter_date' => now()->toDateString(),
                'letter_number' => '005/123/TEST/'.now()->year,
                'sender' => 'Inspektorat Daerah',
                'subject' => 'Permohonan Data',
                'sifat' => [],
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('incoming_letters', 0);
    }

    public function test_validation_errors_are_returned_as_json(): void
    {
        $manager = User::factory()->admin()->create();

        $this->withToken($this->tokenFor($manager))
            ->postJson('/api/v1/surat-masuk', [
                'agenda_number' => '0',
                'received_date' => now()->toDateString(),
                'letter_date' => now()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['letter_number', 'sender', 'subject']);
    }

    public function test_attachment_uses_a_short_lived_signed_url(): void
    {
        Storage::fake(IncomingLetter::ATTACHMENT_DISK);
        Storage::disk(IncomingLetter::ATTACHMENT_DISK)->put('surat-masuk/contoh.pdf', 'isi lampiran');

        $user = User::factory()->admin()->create();
        $letter = IncomingLetter::factory()->create([
            'received_date' => now()->toDateString(),
            'letter_date' => now()->toDateString(),
            'attachment_path' => 'surat-masuk/contoh.pdf',
            'attachment_name' => 'contoh.pdf',
        ]);

        $url = $this->withToken($this->tokenFor($user))
            ->getJson("/api/v1/surat-masuk/{$letter->id}")
            ->assertOk()
            ->json('data.attachment.url');

        $this->assertNotNull($url);
        $this->assertStringContainsString('signature=', $url);

        // Tautan bertanda tangan dapat dibuka tanpa header Authorization.
        $this->get($url)->assertOk();
    }

    public function test_numbered_letter_archives_are_listed(): void
    {
        $user = User::factory()->create();
        OutgoingLetter::factory()->create(['subject' => 'Undangan Sosialisasi']);
        TaskLetter::factory()->create();

        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->getJson('/api/v1/surat-keluar')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.module', 'surat-keluar')
            ->assertJsonPath('data.0.subject', 'Undangan Sosialisasi');

        $this->withToken($token)
            ->getJson('/api/v1/surat-tugas')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.module', 'surat-tugas');
    }

    public function test_jadwal_kegiatan_includes_pegawai(): void
    {
        $user = User::factory()->create();
        $jadwal = JadwalKegiatan::factory()->create([
            'tanggal_kegiatan' => now()->addDays(2)->toDateString(),
            'acara' => 'Rapat Koordinasi Bidang',
        ]);

        $pegawai = Pegawai::factory()->create(['nama' => 'Budi Santoso']);
        $jadwal->pegawais()->attach($pegawai->id);

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/jadwal-kegiatan')
            ->assertOk()
            ->assertJsonPath('data.0.acara', 'Rapat Koordinasi Bidang')
            ->assertJsonPath('data.0.pegawai_count', 1)
            ->assertJsonPath('data.0.pegawai.0.nama', 'Budi Santoso');
    }
}
