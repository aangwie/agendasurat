<?php

namespace App\Models;

use Database\Factories\JadwalKegiatanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class JadwalKegiatan extends Model
{
    /** @use HasFactory<JadwalKegiatanFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'acara',
        'tanggal_kegiatan',
        'jam',
        'tempat',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_kegiatan' => 'date',
        ];
    }

    /**
     * Pengguna yang mencatat jadwal.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Pegawai yang mengikuti kegiatan.
     *
     * @return BelongsToMany<Pegawai, $this>
     */
    public function pegawais(): BelongsToMany
    {
        return $this->belongsToMany(Pegawai::class, 'jadwal_kegiatan_pegawai')
            ->withTimestamps();
    }

    /**
     * Rencana & riwayat notifikasi jadwal ini.
     *
     * @return HasMany<JadwalNotifikasi, $this>
     */
    public function notifikasis(): HasMany
    {
        return $this->hasMany(JadwalNotifikasi::class);
    }

    /**
     * Tanggal kegiatan dalam format Indonesia, mis. "28 Agustus 2026".
     */
    public function tanggalLabel(): string
    {
        return $this->tanggal_kegiatan?->locale('id')->translatedFormat('j F Y') ?? '—';
    }

    /**
     * Jam kegiatan (HH:MM) atau tanda hubung bila kosong.
     */
    public function jamLabel(): string
    {
        if (blank($this->jam)) {
            return '—';
        }

        return substr((string) $this->jam, 0, 5);
    }

    /**
     * Waktu kegiatan lengkap (tanggal + jam), dipakai pada pesan notifikasi.
     */
    public function waktuKegiatan(): Carbon
    {
        $date = $this->tanggal_kegiatan?->copy() ?? Carbon::now();

        if (blank($this->jam)) {
            return $date->startOfDay();
        }

        [$hour, $minute] = array_pad(explode(':', (string) $this->jam), 2, '0');

        return $date->setTime((int) $hour, (int) $minute);
    }

    /**
     * Cari berdasarkan acara, tempat, atau nama pegawai peserta.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(function (Builder $query) use ($like) {
            $query->where('acara', 'like', $like)
                ->orWhere('tempat', 'like', $like)
                ->orWhereHas('pegawais', fn (Builder $pegawai) => $pegawai->where('nama', 'like', $like));
        });
    }
}
