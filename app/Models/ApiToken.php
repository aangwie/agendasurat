<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Token akses Bearer untuk aplikasi Android.
 *
 * Aplikasi web memakai sesi + CSRF, sedangkan aplikasi mobile memakai token
 * yang disimpan pada perangkat. Token disimpan dalam bentuk hash sehingga
 * nilai aslinya tidak pernah dapat dibaca kembali dari database.
 */
class ApiToken extends Model
{
    /**
     * Masa berlaku token (hari) bila pengguna tidak memilih lain.
     */
    public const DEFAULT_LIFETIME_DAYS = 90;

    /**
     * Jeda minimum pembaruan kolom `last_used_at` (detik).
     *
     * Menghindari satu query tambahan pada setiap permintaan aplikasi.
     */
    public const LAST_USED_THROTTLE_SECONDS = 300;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'name',
        'token',
        'last_used_at',
        'expires_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Pemilik token.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Buat token baru untuk pengguna.
     *
     * @return array{token: string, expires_at: Carbon}
     */
    public static function issue(User $user, ?string $name = null, int $lifetimeDays = self::DEFAULT_LIFETIME_DAYS): array
    {
        $plain = Str::random(64);
        $expiresAt = now()->addDays($lifetimeDays);

        $user->apiTokens()->create([
            'name' => filled($name) ? mb_substr((string) $name, 0, 100) : 'Aplikasi Android',
            'token' => static::hashToken($plain),
            'expires_at' => $expiresAt,
        ]);

        return ['token' => $plain, 'expires_at' => $expiresAt];
    }

    /**
     * Cari token aktif berdasarkan nilai aslinya.
     */
    public static function findValid(string $plain): ?self
    {
        $token = static::query()
            ->with('user')
            ->where('token', static::hashToken($plain))
            ->first();

        if ($token === null || $token->user === null) {
            return null;
        }

        if ($token->expires_at !== null && $token->expires_at->isPast()) {
            return null;
        }

        return $token;
    }

    /**
     * Catat waktu pemakaian terakhir (dibatasi agar tidak menulis terlalu sering).
     */
    public function touchLastUsed(): void
    {
        if ($this->last_used_at !== null
            && $this->last_used_at->diffInSeconds(now()) < self::LAST_USED_THROTTLE_SECONDS) {
            return;
        }

        $this->forceFill(['last_used_at' => now()])->saveQuietly();
    }

    /**
     * Hash nilai token yang disimpan pada database.
     */
    public static function hashToken(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
