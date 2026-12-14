<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AndroidReleaseTest extends TestCase
{
    use RefreshDatabase;
    public function test_the_app_version_endpoint_returns_latest_version_and_downloads(): void
    {
        $this->getJson('/api/v1/app-version')
            ->assertOk()
            ->assertJsonPath('data.version', config('android.version'))
            ->assertJsonPath('data.version_code', (int) config('android.version_code'))
            ->assertJsonPath('data.min_version_code', (int) config('android.min_version_code'))
            ->assertJsonPath('data.mandatory', true)
            ->assertJsonCount(2, 'data.downloads')
            ->assertJsonPath('data.downloads.0.abi', 'armeabi-v7a')
            ->assertJsonPath('data.downloads.1.abi', 'arm64-v8a');
    }

    public function test_unknown_android_abi_download_returns_not_found(): void
    {
        $this->get('/unduh/android/unknown')->assertNotFound();
    }

    public function test_dashboard_shows_android_download_links(): void
    {
        $user = \App\Models\User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Aplikasi Android')
            ->assertSee('Android 7', false)
            ->assertSee('Android 8', false)
            ->assertSee(route('android.download', ['abi' => 'armeabi-v7a']), false)
            ->assertSee(route('android.download', ['abi' => 'arm64-v8a']), false)
            // Tombol Android 7 berwarna hijau dan Android 8+ berwarna pink.
            ->assertSee('text-emerald-700', false)
            ->assertSee('text-pink-700', false);
    }
}
