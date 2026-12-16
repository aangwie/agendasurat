<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\JadwalKegiatan;
use App\Models\JadwalNotifikasi;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiJadwalKegiatanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['jadwal.notify_enabled' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $pegawaiId, array $overrides = []): array
    {
        return array_merge([
            'acara' => 'Rapat Koordinasi',
            'tanggal_kegiatan' => now()->addDays(3)->format('Y-m-d'),
            'jam' => '09:00',
            'tempat' => 'Ruang Rapat',
            'pegawai_ids' => [$pegawaiId],
        ], $overrides);
    }

    private function bearer(User $user): string
    {
        return 'Bearer '.ApiToken::issue($user)['token'];
    }

    public function test_non_admin_cannot_manage_schedules(): void
    {
        $user = User::factory()->create();
        $pegawai = Pegawai::factory()->create();
        $jadwal = JadwalKegiatan::factory()->create(['acara' => 'Acara Lama']);
        $jadwal->pegawais()->attach($pegawai);

        $headers = ['Authorization' => $this->bearer($user)];

        $this->withHeaders($headers)
            ->getJson('/api/v1/jadwal-kegiatan/meta')
            ->assertForbidden();

        $this->withHeaders($headers)
            ->postJson('/api/v1/jadwal-kegiatan', $this->payload($pegawai->id))
            ->assertForbidden();

        $this->withHeaders($headers)
            ->putJson("/api/v1/jadwal-kegiatan/{$jadwal->id}", $this->payload($pegawai->id, ['acara' => 'Acara Baru']))
            ->assertForbidden();

        $this->withHeaders($headers)
            ->deleteJson("/api/v1/jadwal-kegiatan/{$jadwal->id}")
            ->assertForbidden();

        $this->assertSame('Acara Lama', $jadwal->fresh()->acara);
        $this->assertDatabaseHas('jadwal_kegiatans', ['id' => $jadwal->id]);
        $this->assertSame(0, JadwalNotifikasi::query()->count());
    }

    public function test_admin_can_manage_schedules(): void
    {
        $admin = User::factory()->admin()->create();
        $pegawai = Pegawai::factory()->create();

        $headers = ['Authorization' => $this->bearer($admin)];

        $this->withHeaders($headers)
            ->getJson('/api/v1/jadwal-kegiatan/meta')
            ->assertOk()
            ->assertJsonPath('pegawais.0.id', $pegawai->id);

        $created = $this->withHeaders($headers)
            ->postJson('/api/v1/jadwal-kegiatan', $this->payload($pegawai->id))
            ->assertCreated()
            ->assertJsonPath('data.acara', 'Rapat Koordinasi');

        $id = (int) $created->json('data.id');

        $this->withHeaders($headers)
            ->putJson("/api/v1/jadwal-kegiatan/{$id}", $this->payload($pegawai->id, ['acara' => 'Acara Baru']))
            ->assertOk()
            ->assertJsonPath('data.acara', 'Acara Baru');

        $this->withHeaders($headers)
            ->deleteJson("/api/v1/jadwal-kegiatan/{$id}")
            ->assertOk();

        $this->assertDatabaseMissing('jadwal_kegiatans', ['id' => $id]);
    }

    public function test_meta_permission_is_only_true_for_admin(): void
    {
        $bidang = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->withHeaders(['Authorization' => $this->bearer($bidang)])
            ->getJson('/api/v1/meta')
            ->assertOk()
            ->assertJsonPath('permissions.can_manage_jadwal', false);

        $this->withHeaders(['Authorization' => $this->bearer($admin)])
            ->getJson('/api/v1/meta')
            ->assertOk()
            ->assertJsonPath('permissions.can_manage_jadwal', true);
    }
}
