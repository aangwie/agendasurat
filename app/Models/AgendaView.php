<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Waktu terakhir seorang pengguna membuka menu Agenda.
 *
 * Dipakai balon notifikasi menu Agenda: administrator melihat jumlah permintaan
 * peminjaman yang belum disetujui, sedangkan akun bidang melihat jumlah
 * tanggapan (disetujui/ditolak) yang belum dibaca. Balon hilang begitu menu
 * Agenda dibuka.
 */
class AgendaView extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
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
     * Waktu kunjungan terakhir pengguna pada menu Agenda (null = belum pernah).
     */
    public static function seenAt(?User $user): ?CarbonInterface
    {
        if ($user === null) {
            return null;
        }

        return self::query()
            ->where('user_id', $user->id)
            ->value('seen_at');
    }

    /**
     * Tandai menu Agenda sudah dilihat pengguna saat ini.
     */
    public static function markSeen(?User $user): void
    {
        if ($user === null) {
            return;
        }

        self::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['seen_at' => Carbon::now()],
        );
    }
}
