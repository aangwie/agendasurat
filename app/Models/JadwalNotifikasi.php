<?php

namespace App\Models;

use Database\Factories\JadwalNotifikasiFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rencana & riwayat pengiriman notifikasi jadwal kegiatan.
 *
 * Setiap baris menyimpan satu pesan untuk satu pegawai. Kolom `jadwal_kirim`
 * adalah waktu pesan harus dikirim; cron/scheduler hanya mengambil baris
 * berstatus `pending` yang `jadwal_kirim`-nya sudah lewat.
 */
class JadwalNotifikasi extends Model
{
    /** @use HasFactory<JadwalNotifikasiFactory> */
    use HasFactory;

    /**
     * Notifikasi langsung dikirim saat jadwal disimpan.
     */
    public const JENIS_LANGSUNG = 'langsung';

    /**
     * Pengingat yang dikirim menjelang kegiatan (bawaan: H-1).
     */
    public const JENIS_PENGINGAT = 'pengingat';

    public const STATUS_PENDING = 'pending';

    public const STATUS_TERKIRIM = 'terkirim';

    public const STATUS_GAGAL = 'gagal';

    public const STATUS_DILEWATI = 'dilewati';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'jadwal_kegiatan_id',
        'pegawai_id',
        'jenis',
        'jadwal_kirim',
        'status',
        'terkirim_pada',
        'nomor_hp',
        'keterangan',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jadwal_kirim' => 'datetime',
            'terkirim_pada' => 'datetime',
        ];
    }

    public function jadwalKegiatan(): BelongsTo
    {
        return $this->belongsTo(JadwalKegiatan::class);
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class);
    }

    /**
     * Label jenis notifikasi.
     */
    public function jenisLabel(): string
    {
        return match ($this->jenis) {
            self::JENIS_LANGSUNG => 'Notifikasi Langsung',
            self::JENIS_PENGINGAT => 'Pengingat H-1',
            default => (string) $this->jenis,
        };
    }

    /**
     * Label status notifikasi.
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_TERKIRIM => 'Terkirim',
            self::STATUS_GAGAL => 'Gagal',
            self::STATUS_DILEWATI => 'Dilewati',
            default => 'Menunggu',
        };
    }

    /**
     * Notifikasi yang siap dikirim (pending dan sudah waktunya).
     */
    public function scopeSiapKirim(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING)
            ->where('jadwal_kirim', '<=', now());
    }
}
