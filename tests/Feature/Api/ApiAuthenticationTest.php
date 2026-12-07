<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Login mengembalikan Bearer token dan data akun.
     */
    public function test_a_user_can_login_and_receive_a_token(): void
    {
        $user = User::factory()->admin()->create([
            'email' => 'admin@agendasurat.test',
            'name' => 'Administrator',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@agendasurat.test',
            'password' => 'password',
            'device_name' => 'Pixel 8',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'token',
                'token_type',
                'expires_at',
                'user' => ['id', 'name', 'email', 'is_admin', 'can_manage_incoming_letters', 'initials'],
                'institution' => ['name', 'government'],
            ])
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('user.is_admin', true)
            ->assertJsonPath('token_type', 'Bearer');

        $this->assertDatabaseCount('api_tokens', 1);

        // Token disimpan sebagai hash, bukan nilai asli.
        $stored = DB::table('api_tokens')->value('token');
        $this->assertNotSame($response->json('token'), $stored);
        $this->assertSame(ApiToken::hashToken((string) $response->json('token')), $stored);
    }

    /**
     * Kata sandi salah ditolak tanpa membuat token.
     */
    public function test_login_fails_with_wrong_credentials(): void
    {
        User::factory()->create(['email' => 'bidang@agendasurat.test']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'bidang@agendasurat.test',
            'password' => 'salah',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Email atau kata sandi tidak sesuai.');

        $this->assertDatabaseCount('api_tokens', 0);
    }

    /**
     * Endpoint data menolak permintaan tanpa token.
     */
    public function test_protected_endpoints_require_a_token(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
        $this->getJson('/api/v1/surat-masuk')->assertUnauthorized();
        $this->getJson('/api/v1/agenda')->assertUnauthorized();
    }

    /**
     * Token yang kedaluwarsa dianggap tidak sah.
     */
    public function test_expired_tokens_are_rejected(): void
    {
        $user = User::factory()->create();

        $issued = ApiToken::issue($user);
        $user->apiTokens()->update(['expires_at' => now()->subDay()]);

        $this->withToken($issued['token'])
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    /**
     * Profil akun dapat diambil dengan token yang sah.
     */
    public function test_me_returns_the_authenticated_user(): void
    {
        $user = User::factory()->create(['name' => 'Siti Aminah']);

        $issued = ApiToken::issue($user);

        $this->withToken($issued['token'])
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.name', 'Siti Aminah')
            ->assertJsonPath('user.initials', 'SA');
    }

    /**
     * Logout menghapus token sehingga tidak dapat dipakai lagi.
     */
    public function test_logout_revokes_the_current_token(): void
    {
        $user = User::factory()->create();
        $issued = ApiToken::issue($user);

        $this->withToken($issued['token'])
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('api_tokens', 0);

        $this->withToken($issued['token'])
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }
}
