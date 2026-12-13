<?php

namespace Tests\Feature;

use App\Models\LetterNumberRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Balon notifikasi sidebar pada menu Surat Keluar dan Surat Tugas.
 *
 * Administrator melihat jumlah permintaan nomor yang masih menunggu, sedangkan
 * akun bidang melihat jumlah tanggapan nomor surat yang belum dibaca.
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

    public function test_the_administrator_sees_pending_requests_per_letter_type(): void
    {
        $admin = User::factory()->admin()->create();

        LetterNumberRequest::factory()->count(2)->create([
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);
        LetterNumberRequest::factory()->create([
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);

        // Permintaan yang sudah terbit tidak lagi masuk antrean admin.
        LetterNumberRequest::factory()->fulfilled()->create([
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);

        $this->assertSame(
            ['outgoing' => 2, 'task' => 1],
            LetterNumberRequest::sidebarBadges($admin),
        );

        $response = $this->actingAs($admin)->get('/dashboard');

        $response->assertOk();

        // Hanya menu Surat Keluar dan Surat Tugas yang memiliki balon notifikasi.
        $this->assertSame(2, $this->badgeCount($response->getContent()));
    }

    public function test_a_bidang_user_sees_a_badge_for_unread_number_responses(): void
    {
        $user = User::factory()->create(['kode_bidang' => '408.37.06']);

        $outgoing = LetterNumberRequest::factory()->fulfilled()->create([
            'user_id' => $user->id,
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);
        $task = LetterNumberRequest::factory()->fulfilled()->create([
            'user_id' => $user->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);

        // Permintaan milik akun lain tidak boleh ikut terhitung.
        LetterNumberRequest::factory()->fulfilled()->create([
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);

        $this->assertSame(
            ['outgoing' => 1, 'task' => 1],
            LetterNumberRequest::sidebarBadges($user),
        );

        $response = $this->actingAs($user)->get('/surat-keluar');

        $response->assertOk();
        $response->assertSee('1 tanggapan baru');
        $response->assertSee('Tanggapan baru dari administrator');

        // Tanggapan surat keluar sudah dibaca; surat tugas belum.
        $this->assertNotNull($outgoing->fresh()->response_read_at);
        $this->assertNull($task->fresh()->response_read_at);
        $this->assertSame(
            ['outgoing' => 0, 'task' => 1],
            LetterNumberRequest::sidebarBadges($user),
        );

        // Kunjungan berikutnya tidak lagi menampilkan penanda "Baru".
        $this->actingAs($user)->get('/surat-keluar')
            ->assertOk()
            ->assertDontSee('tanggapan baru');
    }

    public function test_reading_the_task_letter_page_clears_only_the_task_badge(): void
    {
        $user = User::factory()->create(['kode_bidang' => '408.37.06']);

        LetterNumberRequest::factory()->fulfilled()->create([
            'user_id' => $user->id,
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);
        $task = LetterNumberRequest::factory()->fulfilled()->create([
            'user_id' => $user->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);

        $this->actingAs($user)->get('/surat-tugas')
            ->assertOk()
            ->assertSee('1 tanggapan baru');

        $this->assertNotNull($task->fresh()->response_read_at);
        $this->assertSame(
            ['outgoing' => 1, 'task' => 0],
            LetterNumberRequest::sidebarBadges($user),
        );
    }

    public function test_the_badge_summarises_large_numbers(): void
    {
        $admin = User::factory()->admin()->create();

        LetterNumberRequest::factory()->count(101)->create([
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);

        $this->assertSame(
            ['outgoing' => 0, 'task' => 101],
            LetterNumberRequest::sidebarBadges($admin),
        );

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('99+');
    }
}
