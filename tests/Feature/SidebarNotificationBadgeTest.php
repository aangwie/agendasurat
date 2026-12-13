<?php

namespace Tests\Feature;

use App\Models\LetterNumberRequest;
use App\Models\LetterNumberRequestView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Balon notifikasi sidebar pada menu Surat Keluar dan Surat Tugas.
 *
 * Angka pada balon adalah jumlah permintaan nomor yang belum dilihat (masih
 * menunggu) ditambah nomor yang baru terbit. Balon hilang setelah menunya dibuka.
 */
class SidebarNotificationBadgeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Jumlah balon notifikasi (bukan titik penanda) pada halaman.
     */
    private function badgeCount(string $html): int
    {
        return preg_match_all('/data-sidebar-badge[\s>]/', $html);
    }

    public function test_the_administrator_sees_unseen_requested_and_approved_totals(): void
    {
        $admin = User::factory()->admin()->create();

        $this->travelTo(now()->subMinutes(10));

        LetterNumberRequest::factory()->count(2)->create([
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);
        LetterNumberRequest::factory()->fulfilled()->count(3)->create([
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);
        LetterNumberRequest::factory()->create([
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);
        LetterNumberRequest::factory()->fulfilled()->create([
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);

        // Permintaan yang ditolak tidak dihitung.
        LetterNumberRequest::factory()->create([
            'letter_type' => LetterNumberRequest::TYPE_TASK,
            'status' => LetterNumberRequest::STATUS_REJECTED,
        ]);

        $this->travelBack();

        $this->assertSame(
            [
                'outgoing' => ['pending' => 2, 'fulfilled' => 3, 'total' => 5],
                'task' => ['pending' => 1, 'fulfilled' => 1, 'total' => 2],
            ],
            LetterNumberRequest::sidebarBadges($admin),
        );

        $response = $this->actingAs($admin)->get('/dashboard');

        $response->assertOk();

        // Hanya menu Surat Keluar dan Surat Tugas yang memiliki balon notifikasi.
        $this->assertSame(2, $this->badgeCount($response->getContent()));
        $response->assertSee('2 menunggu · 3 nomor terbit');
        $response->assertSee('1 menunggu · 1 nomor terbit');
    }

    public function test_the_administrator_badge_disappears_after_opening_the_menu(): void
    {
        $admin = User::factory()->admin()->create();

        $this->travelTo(now()->subMinutes(10));

        LetterNumberRequest::factory()->create([
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);
        LetterNumberRequest::factory()->create([
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);

        $this->travelBack();

        // Sebelum dibuka: kedua menu memiliki balon.
        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('1 menunggu · 0 nomor terbit');

        // Membuka Surat Keluar hanya menghapus balon menu itu.
        $this->actingAs($admin)->get('/surat-keluar')->assertOk();

        $this->assertSame(
            [
                'outgoing' => ['pending' => 0, 'fulfilled' => 0, 'total' => 0],
                'task' => ['pending' => 1, 'fulfilled' => 0, 'total' => 1],
            ],
            LetterNumberRequest::sidebarBadges($admin),
        );

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('1 menunggu · 0 nomor terbit');

        // Permintaan baru sesudahnya memunculkan balon lagi.
        $this->travel(5)->minutes();
        LetterNumberRequest::factory()->create([
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);
        $this->travelBack();

        $this->assertSame(1, LetterNumberRequest::sidebarBadges($admin)['outgoing']['total']);

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('1 menunggu · 0 nomor terbit');
    }

    public function test_a_bidang_user_badge_hides_after_reading_and_returns_on_new_approval(): void
    {
        $user = User::factory()->create(['kode_bidang' => '408.37.06']);

        $this->travelTo(now()->subMinutes(10));

        LetterNumberRequest::factory()->fulfilled()->create([
            'user_id' => $user->id,
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);
        LetterNumberRequest::factory()->create([
            'user_id' => $user->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);

        // Permintaan milik akun lain tidak boleh ikut terhitung.
        LetterNumberRequest::factory()->fulfilled()->create([
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);

        $this->travelBack();

        $this->assertSame(
            [
                'outgoing' => ['pending' => 0, 'fulfilled' => 1, 'total' => 1],
                'task' => ['pending' => 1, 'fulfilled' => 0, 'total' => 1],
            ],
            LetterNumberRequest::sidebarBadges($user),
        );

        $response = $this->actingAs($user)->get('/surat-keluar');

        $response->assertOk();
        $response->assertSee('1 tanggapan baru');
        $response->assertSee('Tanggapan baru dari administrator');

        // Menu surat keluar sudah dilihat; surat tugas belum.
        $this->assertSame(
            [
                'outgoing' => ['pending' => 0, 'fulfilled' => 0, 'total' => 0],
                'task' => ['pending' => 1, 'fulfilled' => 0, 'total' => 1],
            ],
            LetterNumberRequest::sidebarBadges($user),
        );

        // Kunjungan berikutnya tidak lagi menampilkan penanda "Baru".
        $this->actingAs($user)->get('/surat-keluar')
            ->assertOk()
            ->assertDontSee('tanggapan baru');

        // Nomor surat tugas terbit setelah kunjungan terakhir: balon muncul lagi.
        $this->travel(5)->minutes();
        LetterNumberRequest::query()
            ->where('user_id', $user->id)
            ->where('letter_type', LetterNumberRequest::TYPE_TASK)
            ->update([
                'status' => LetterNumberRequest::STATUS_FULFILLED,
                'fulfilled_at' => now(),
            ]);
        $this->travelBack();

        $this->assertSame(
            ['pending' => 0, 'fulfilled' => 1, 'total' => 1],
            LetterNumberRequest::sidebarBadges($user)['task'],
        );

        $this->actingAs($user)->get('/surat-tugas')
            ->assertOk()
            ->assertSee('1 tanggapan baru');
    }

    public function test_a_request_sent_by_the_requester_does_not_badge_their_own_sidebar(): void
    {
        $user = User::factory()->create(['kode_bidang' => '408.37.06']);

        $this->actingAs($user)->get('/surat-keluar')->assertOk();

        $this->travel(5)->minutes();

        $this->actingAs($user)
            ->postJson('/surat-keluar/permintaan-nomor', [
                'letter_prefix' => '400.3.5',
                'subject' => 'Undangan Rapat Koordinasi',
                'letter_date' => '2026-01-12',
            ])
            ->assertCreated();

        $this->travelBack();

        $this->assertSame(0, LetterNumberRequest::sidebarBadges($user)['outgoing']['total']);
        $this->assertNotNull(LetterNumberRequestView::seenAt($user, LetterNumberRequest::TYPE_OUTGOING));
    }

    public function test_the_badge_summarises_large_numbers(): void
    {
        $admin = User::factory()->admin()->create();

        LetterNumberRequest::factory()->count(60)->create([
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);
        LetterNumberRequest::factory()->fulfilled()->count(41)->create([
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);

        $this->assertSame(
            ['pending' => 60, 'fulfilled' => 41, 'total' => 101],
            LetterNumberRequest::sidebarBadges($admin)['task'],
        );

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('99+')
            ->assertSee('60 menunggu · 41 nomor terbit');
    }
}
