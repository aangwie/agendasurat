<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\JadwalKegiatan;
use App\Models\JadwalNotifikasi;
use App\Models\Pegawai;
use App\Models\User;
use App\Services\JadwalNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JadwalKegiatanTest extends TestCase
{
    use RefreshDatabase;

    private const GATEWAY_PHONE = '6281111111111';

    protected function setUp(): void
    {
        parent::setUp();

        // Notifikasi aktif hanya untuk test ini (lihat phpunit.xml).
        config([
            'jadwal.notify_enabled' => true,
            'jadwal.notify_hour' => 8,
            'jadwal.notify_minute' => 0,
            'whatsapp-gateway.device_suffix' => '',
        ]);

        AppSetting::put('whatsapp_session_device', 'agenda-surat');
        AppSetting::put('whatsapp_session_phone', self::GATEWAY_PHONE);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $pegawaiIds, array $overrides = []): array
    {
        return array_merge([
            'acara' => 'Rapat Koordinasi Verifikasi Data',
            'tanggal_kegiatan' => now()->addDays(4)->format('Y-m-d'),
            'jam' => '09:00',
            'tempat' => 'Ruang Rapat Utama',
            'pegawai_ids' => $pegawaiIds,
        ], $overrides);
    }

    private function pegawai(): Pegawai
    {
        return Pegawai::factory()->create([
            'nama' => 'Budi Santoso',
            'nomor_hp' => '081234567890',
            'user_id' => User::factory()->create(['name' => 'Bidang PTK'])->id,
        ]);
    }

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/jadwal-kegiatan')->assertRedirect(route('login'));
    }

    public function test_the_jadwal_datatable_is_rendered_with_multiselect(): void
    {
        $pegawai = $this->pegawai();
        $jadwal = JadwalKegiatan::factory()->create(['acara' => 'Monitoring Sekolah']);
        $jadwal->pegawais()->attach($pegawai);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/jadwal-kegiatan')
            ->assertOk()
            ->assertSee('Jadwal Kegiatan')
            ->assertSee('Monitoring Sekolah')
            ->assertSee('Budi Santoso')
            ->assertSee('data-multiselect', escape: false)
            ->assertSee('data-jadwal-modal', escape: false)
            ->assertSee('data-jadwal-edit', escape: false)
            ->assertSee('data-table-search', escape: false);
    }

    public function test_inputting_a_schedule_for_tomorrow_only_sends_the_immediate_notification(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true, 'messageId' => 'MSG-1']),
        ]);

        Carbon::setTestNow('2026-08-27 10:00:00');

        $pegawai = $this->pegawai();

        $this->actingAs(User::factory()->admin()->create())
            ->post('/jadwal-kegiatan', $this->payload([$pegawai->id], [
                'tanggal_kegiatan' => '2026-08-28',
            ]))
            ->assertRedirect(route('jadwal-kegiatan.index'));

        // Notifikasi langsung terkirim saat submit.
        Http::assertSent(function (Request $request): bool {
            return str_ends_with($request->url(), '/send')
                && $request['nomor_penerima'] === '6281234567890'
                && str_contains((string) $request['pesan'], 'Jadwal Kegiatan Baru');
        });

        // Hanya satu rencana: notifikasi langsung (tanpa pengingat H-1).
        $this->assertSame(1, JadwalNotifikasi::query()->count());
        $this->assertDatabaseHas('jadwal_notifikasis', [
            'pegawai_id' => $pegawai->id,
            'jenis' => JadwalNotifikasi::JENIS_LANGSUNG,
            'status' => JadwalNotifikasi::STATUS_TERKIRIM,
        ]);

        Carbon::setTestNow();
    }

    public function test_inputting_a_schedule_four_days_ahead_schedules_a_reminder_the_day_before(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true, 'messageId' => 'MSG-2']),
        ]);

        Carbon::setTestNow('2026-08-27 10:00:00');

        $pegawai = $this->pegawai();

        $this->actingAs(User::factory()->admin()->create())
            ->post('/jadwal-kegiatan', $this->payload([$pegawai->id], [
                'tanggal_kegiatan' => '2026-08-31',
            ]))
            ->assertRedirect(route('jadwal-kegiatan.index'));

        // Notifikasi langsung dikirim hari ini (27 Agustus).
        $this->assertDatabaseHas('jadwal_notifikasis', [
            'pegawai_id' => $pegawai->id,
            'jenis' => JadwalNotifikasi::JENIS_LANGSUNG,
            'status' => JadwalNotifikasi::STATUS_TERKIRIM,
        ]);

        // Pengingat dijadwalkan 30 Agustus 2026 pukul 08.00.
        $pengingat = JadwalNotifikasi::query()
            ->where('pegawai_id', $pegawai->id)
            ->where('jenis', JadwalNotifikasi::JENIS_PENGINGAT)
            ->firstOrFail();

        $this->assertSame('2026-08-30 08:00:00', $pengingat->jadwal_kirim->format('Y-m-d H:i:s'));
        $this->assertSame(JadwalNotifikasi::STATUS_PENDING, $pengingat->status);

        Carbon::setTestNow();
    }

    public function test_a_schedule_for_today_does_not_create_notifications(): void
    {
        Http::fake();

        Carbon::setTestNow('2026-08-27 10:00:00');

        $pegawai = $this->pegawai();

        $this->actingAs(User::factory()->admin()->create())
            ->post('/jadwal-kegiatan', $this->payload([$pegawai->id], [
                'tanggal_kegiatan' => '2026-08-27',
            ]))
            ->assertRedirect(route('jadwal-kegiatan.index'));

        $this->assertSame(0, JadwalNotifikasi::query()->count());
        Http::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_the_cron_command_sends_due_reminders(): void
    {
        Http::fake([
            'gateway.billnesia.com/health' => Http::response(['status' => 'ok']),
            'gateway.billnesia.com/send' => Http::response(['success' => true]),
        ]);

        $pegawai = $this->pegawai();
        $jadwal = JadwalKegiatan::factory()->create(['tanggal_kegiatan' => now()->addDay()->format('Y-m-d')]);
        $jadwal->pegawais()->attach($pegawai);

        // Pengingat yang sudah jatuh tempo.
        $pengingat = JadwalNotifikasi::factory()->create([
            'jadwal_kegiatan_id' => $jadwal->id,
            'pegawai_id' => $pegawai->id,
            'jenis' => JadwalNotifikasi::JENIS_PENGINGAT,
            'jadwal_kirim' => now()->subMinute(),
            'status' => JadwalNotifikasi::STATUS_PENDING,
        ]);

        $this->artisan('jadwal:kirim-notifikasi')->assertSuccessful();

        $this->assertSame(JadwalNotifikasi::STATUS_TERKIRIM, $pengingat->fresh()->status);

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/send')
            && str_contains((string) $request['pesan'], 'Pengingat Jadwal Kegiatan'));
    }

    public function test_the_cron_skips_pegawai_without_a_phone_number(): void
    {
        Http::fake();

        $pegawai = Pegawai::factory()->create(['nomor_hp' => null]);
        $jadwal = JadwalKegiatan::factory()->create(['tanggal_kegiatan' => now()->addDay()->format('Y-m-d')]);
        $jadwal->pegawais()->attach($pegawai);

        $notifikasi = JadwalNotifikasi::factory()->create([
            'jadwal_kegiatan_id' => $jadwal->id,
            'pegawai_id' => $pegawai->id,
            'jenis' => JadwalNotifikasi::JENIS_PENGINGAT,
            'jadwal_kirim' => now()->subMinute(),
            'status' => JadwalNotifikasi::STATUS_PENDING,
            'nomor_hp' => null,
        ]);

        $this->artisan('jadwal:kirim-notifikasi')->assertSuccessful();

        $this->assertSame(JadwalNotifikasi::STATUS_DILEWATI, $notifikasi->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_needs_reminder_boundaries(): void
    {
        $notifier = app(JadwalNotifier::class);
        $today = Carbon::parse('2026-08-27');

        // Kegiatan besok = hari ini + 1 -> tidak perlu pengingat.
        $this->assertFalse($notifier->needsReminder(Carbon::parse('2026-08-28'), $today));

        // Kegiatan lusa = hari ini + 2 -> perlu pengingat.
        $this->assertTrue($notifier->needsReminder(Carbon::parse('2026-08-29'), $today));

        // Kegiatan 31 Agustus (contoh pada permintaan) -> perlu pengingat.
        $this->assertTrue($notifier->needsReminder(Carbon::parse('2026-08-31'), $today));

        // Pengingat dikirim 30 Agustus pukul 08.00.
        $this->assertSame(
            '2026-08-30 08:00:00',
            $notifier->reminderDate(Carbon::parse('2026-08-31'))->format('Y-m-d H:i:s'),
        );
    }

    public function test_a_schedule_can_be_updated_and_deleted(): void
    {
        $pegawai = $this->pegawai();
        $jadwal = JadwalKegiatan::factory()->create(['acara' => 'Acara Lama']);
        $jadwal->pegawais()->attach($pegawai);

        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->put("/jadwal-kegiatan/{$jadwal->id}", $this->payload([$pegawai->id], ['acara' => 'Acara Baru']))
            ->assertRedirect(route('jadwal-kegiatan.index'));

        $this->assertSame('Acara Baru', $jadwal->fresh()->acara);

        $this->actingAs($user)
            ->delete("/jadwal-kegiatan/{$jadwal->id}")
            ->assertRedirect(route('jadwal-kegiatan.index'));

        $this->assertDatabaseMissing('jadwal_kegiatans', ['id' => $jadwal->id]);
        // Rencana notifikasi ikut terhapus (cascade).
        $this->assertDatabaseMissing('jadwal_notifikasis', ['jadwal_kegiatan_id' => $jadwal->id]);
    }

    public function test_at_least_one_pegawai_is_required(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/jadwal-kegiatan', $this->payload([]))
            ->assertSessionHasErrors('pegawai_ids')
            ->assertSessionHas('open_form', 'create');
    }

    public function test_non_admin_cannot_create_update_or_delete_schedules(): void
    {
        $pegawai = $this->pegawai();
        $jadwal = JadwalKegiatan::factory()->create(['acara' => 'Acara Lama']);
        $jadwal->pegawais()->attach($pegawai);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/jadwal-kegiatan', $this->payload([$pegawai->id]))
            ->assertForbidden();

        $this->actingAs($user)
            ->put("/jadwal-kegiatan/{$jadwal->id}", $this->payload([$pegawai->id], ['acara' => 'Acara Baru']))
            ->assertForbidden();

        $this->actingAs($user)
            ->delete("/jadwal-kegiatan/{$jadwal->id}")
            ->assertForbidden();

        $this->assertSame('Acara Lama', $jadwal->fresh()->acara);
        $this->assertDatabaseHas('jadwal_kegiatans', ['id' => $jadwal->id]);
        $this->assertSame(0, JadwalNotifikasi::query()->count());
    }

    public function test_the_datatable_hides_management_controls_for_non_admin(): void
    {
        $pegawai = $this->pegawai();
        $jadwal = JadwalKegiatan::factory()->create(['acara' => 'Monitoring Sekolah']);
        $jadwal->pegawais()->attach($pegawai);

        $this->actingAs(User::factory()->create())
            ->get('/jadwal-kegiatan')
            ->assertOk()
            ->assertSee('Monitoring Sekolah')
            ->assertDontSee('data-jadwal-modal', escape: false)
            ->assertDontSee('data-jadwal-edit', escape: false)
            ->assertDontSee('Tambah Jadwal');
    }
}
