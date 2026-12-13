<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Waktu terakhir seorang pengguna membuka menu surat keluar atau surat tugas.
 *
 * Dipakai balon notifikasi sidebar: angka pada balon hanya menghitung permintaan
 * nomor yang belum pernah dilihat (dibuat atau diterbitkan setelah kunjungan
 * terakhir), dan balon hilang begitu menunya dibuka.
 */
class LetterNumberRequestView extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'letter_type',
        'seen_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seen_at' => 'datetime',
        ];
    }

    /**
     * Pengguna pemilik catatan kunjungan.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Waktu kunjungan terakhir pengguna pada satu jenis surat (null = belum pernah).
     */
    public static function seenAt(?User $user, string $letterType): ?CarbonInterface
    {
        if ($user === null) {
            return null;
        }

        return self::query()
            ->where('user_id', $user->id)
            ->where('letter_type', $letterType)
            ->value('seen_at');
    }

    /**
     * Waktu kunjungan terakhir untuk seluruh jenis surat.
     *
     * @return array<string, CarbonInterface|null>
     */
    public static function seenAtMany(?User $user): array
    {
        $seen = array_fill_keys(LetterNumberRequest::TYPES, null);

        if ($user === null) {
            return $seen;
        }

        $rows = self::query()
            ->where('user_id', $user->id)
            ->pluck('seen_at', 'letter_type');

        foreach ($rows as $type => $seenAt) {
            if (array_key_exists($type, $seen)) {
                $seen[$type] = $seenAt;
            }
        }

        return $seen;
    }

    /**
     * Tandai menu jenis surat sudah dilihat pengguna saat ini.
     */
    public static function markSeen(?User $user, string $letterType): void
    {
        if ($user === null) {
            return;
        }

        self::query()->updateOrCreate(
            ['user_id' => $user->id, 'letter_type' => $letterType],
            ['seen_at' => Carbon::now()],
        );
    }
}
