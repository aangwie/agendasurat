<?php

namespace Tests\Feature;

use App\Models\LetterNumberRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Balon notifikasi sidebar pada menu Surat Keluar dan Surat Tugas.
 *
 * Angka pada balon adalah jumlah permintaan nomor yang diajukan (masih menunggu)
 * ditambah yang sudah disetujui (nomor terbit), dipisah per jenis surat.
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

    public function test_the_administrator_sees_requested_and_approved_totals(): void
    {
        $admin = User::factory()->admin()->create();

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

    public function test_a_bidang_user_sees_their_requested_and_approved_totals(): void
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
        LetterNumberRequest::factory()->create([
            'user_id' => $user->id,
            'letter_type' => LetterNumberRequest::TYPE_TASK,
        ]);

        // Permintaan milik akun lain tidak boleh ikut terhitung.
        LetterNumberRequest::factory()->fulfilled()->create([
            'letter_type' => LetterNumberRequest::TYPE_OUTGOING,
        ]);

        $this->assertSame(
            [
                'outgoing' => ['pending' => 0, 'fulfilled' => 1, 'total' => 1],
                'task' => ['pending' => 1, 'fulfilled' => 1, 'total' => 2],
            ],
            LetterNumberRequest::sidebarBadges($user),
        );

        $response = $this->actingAs($user)->get('/surat-keluar');

        $response->assertOk();
        $response->assertSee('0 menunggu · 1 nomor terbit');
        $response->assertSee('1 tanggapan baru');
        $response->assertSee('Tanggapan baru dari administrator');

        // Tanggapan surat keluar sudah dibaca; surat tugas belum.
        $this->assertNotNull($outgoing->fresh()->response_read_at);
        $this->assertNull($task->fresh()->response_read_at);

        // Kunjungan berikutnya tidak lagi menampilkan penanda "Baru",
        // tetapi angka balon tetap menghitung permintaan & nomor yang terbit.
        $this->actingAs($user)->get('/surat-keluar')
            ->assertOk()
            ->assertDontSee('tanggapan baru');
    }

    public function test_reading_the_task_letter_page_clears_the_new_response_marker(): void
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
