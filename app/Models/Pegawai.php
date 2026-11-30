<?php

namespace App\Models;

use Database\Factories\PegawaiFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Pegawai extends Model
{
    /** @use HasFactory<PegawaiFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'nama',
        'nip',
        'jabatan',
        'nomor_hp',
    ];

    /**
     * Akun pengguna (bidang) tempat pegawai bernaung.
     *
     * Kolom on tabel `users` menyimpan nama bidang, sehingga bidang pegawai
     * selalu mengikuti data pengguna dan tidak diinput ulang.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Jadwal kegiatan yang diikuti pegawai ini.
     *
     * @return BelongsToMany<JadwalKegiatan, $this>
     */
    public function jadwalKegiatans(): BelongsToMany
    {
        return $this->belongsToMany(JadwalKegiatan::class, 'jadwal_kegiatan_pegawai')
            ->withTimestamps();
    }

    /**
     * Nama bidang pegawai (dari data pengguna).
     */
    public function bidangLabel(): string
    {
        if ($this->user === null) {
            return '—';
        }

        return $this->user->bidangLabel();
    }

    /**
     * Label lengkap untuk dropdown: nama — jabatan (bidang).
     */
    public function pickerLabel(): string
    {
        $parts = array_filter([
            $this->nama,
            filled($this->jabatan) ? '('.$this->jabatan.')' : null,
            $this->user !== null ? '· '.$this->bidangLabel() : null,
        ], static fn (?string $part): bool => filled($part));

        return implode(' ', $parts);
    }

    /**
     * Cari berdasarkan nama, NIP, jabatan, atau bidang.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(function (Builder $query) use ($like) {
            $query->where('nama', 'like', $like)
                ->orWhere('nip', 'like', $like)
                ->orWhere('jabatan', 'like', $like)
                ->orWhere('nomor_hp', 'like', $like)
                ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', $like)
                    ->orWhere('alias', 'like', $like)
                    ->orWhere('kode_bidang', 'like', $like));
        });
    }
}
