<?php

namespace App\Models;

use Database\Factories\AgendaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Agenda extends Model
{
    /** @use HasFactory<AgendaFactory> */
    use HasFactory;

    /**
     * Pilihan jenis pinjaman.
     *
     * @var array<string, string>
     */
    public const JENIS_PINJAMAN = [
        'ruangan' => 'Ruangan',
        'kendaraan' => 'Kendaraan',
        'lainnya' => 'Lainnya',
    ];

    /**
     * Pilihan ruangan yang tersedia (selain opsi "Lainnya").
     *
     * @var list<string>
     */
    public const RUANGAN_OPTIONS = [
        'Ki Hajar Dewantara',
        'Dewi Sartika',
        'Kartini',
    ];

    /**
     * Pilihan kendaraan yang tersedia (selain opsi "Lainnya").
     *
     * @var list<string>
     */
    public const KENDARAAN_OPTIONS = [
        'Kijang Inova',
        'Kijang LGX',
        'Kijang Avanza',
        'Pickup',
    ];

    /**
     * Nilai opsi "Lainnya" pada dropdown tempat/kendaraan.
     */
    public const OPSI_LAINNYA = 'Lainnya';

    /**
     * Status peminjaman kendaraan.
     *
     * @var array<string, string>
     */
    public const STATUS_PINJAMAN = [
        'dipinjam' => 'Dipinjam',
        'tersedia' => 'Tersedia',
    ];

    /**
     * Status kendaraan yang menandakan masih dipinjam (belum selesai).
     */
    public const STATUS_DIPINJAM = 'dipinjam';

    /**
     * Status kendaraan yang menandakan sudah selesai / bisa dipinjam lagi.
     */
    public const STATUS_TERSEDIA = 'tersedia';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'date',
        'jam_mulai',
        'jam_selesai',
        'place',
        'jenis_pinjaman',
        'status',
        'tujuan',
        'keterangan',
        'person_in_charge',
        'participants',
        'jumlah_peserta',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'jumlah_peserta' => 'integer',
        ];
    }

    /**
     * Label jenis pinjaman, mis. "Ruangan".
     */
    public function jenisPinjamanLabel(): string
    {
        return self::JENIS_PINJAMAN[(string) $this->jenis_pinjaman] ?? '—';
    }

    /**
     * Label status peminjaman kendaraan, mis. "Dipinjam".
     */
    public function statusLabel(): string
    {
        return self::STATUS_PINJAMAN[(string) $this->status] ?? '—';
    }

    /**
     * Teks tempat yang ditampilkan: nama tempat ditambah keterangan bila ada.
     */
    public function tempatLabel(): string
    {
        $place = (string) ($this->place ?? '');

        if (filled($this->keterangan)) {
            return $place !== ''
                ? $place.' ('.$this->keterangan.')'
                : (string) $this->keterangan;
        }

        return $place !== '' ? $place : '—';
    }

    /**
     * Jumlah peserta terformat, atau tanda hubung bila belum diisi.
     */
    public function jumlahPesertaLabel(): string
    {
        return $this->jumlah_peserta !== null
            ? number_format((int) $this->jumlah_peserta, 0, ',', '.')
            : '—';
    }

    /**
     * Jam mulai dalam format HH:MM, atau tanda hubung bila kosong.
     */
    public function jamMulaiLabel(): string
    {
        return filled($this->jam_mulai) ? substr((string) $this->jam_mulai, 0, 5) : '—';
    }

    /**
     * Jam selesai dalam format HH:MM, atau tanda hubung bila kosong.
     */
    public function jamSelesaiLabel(): string
    {
        return filled($this->jam_selesai) ? substr((string) $this->jam_selesai, 0, 5) : '—';
    }

    /**
     * Rentang jam pemakaian, mis. "08:00 – 12:30".
     */
    public function jamRangeLabel(): string
    {
        if (blank($this->jam_mulai) && blank($this->jam_selesai)) {
            return '—';
        }

        return $this->jamMulaiLabel().' – '.$this->jamSelesaiLabel();
    }

    /**
     * Cek bentrok pemakaian tempat/kendaraan.
     *
     * - Kendaraan: tidak boleh dipakai lagi pada tanggal yang sama. Selain itu,
     *   kendaraan yang masih berstatus "dipinjam" terkunci pada tanggal mana pun
     *   sampai statusnya diubah menjadi "tersedia" (selesai).
     * - Ruangan: bentrok hanya bila rentang jam saling beririsan. Ruangan boleh
     *   dipinjam lagi pada tanggal yang sama setelah jam selesai sebelumnya.
     *
     * Data lama yang belum memiliki jam dianggap memakai ruangan sepanjang hari.
     */
    public static function bentrok(
        string $tanggal,
        ?string $jenis,
        string $tempat,
        ?string $jamMulai = null,
        ?string $jamSelesai = null,
        ?int $kecualiId = null,
    ): ?self {
        if ($tanggal === '' || $tempat === '' || ! in_array($jenis, ['ruangan', 'kendaraan'], true)) {
            return null;
        }

        $query = static::query()
            ->where('jenis_pinjaman', $jenis)
            ->where('place', $tempat);

        if ($kecualiId !== null) {
            $query->whereKeyNot($kecualiId);
        }

        // Kendaraan: sekali pakai per tanggal (sepanjang hari), dan tetap
        // terkunci pada tanggal mana pun selama statusnya masih "dipinjam".
        if ($jenis !== 'ruangan') {
            return $query
                ->where(function (Builder $query) use ($tanggal) {
                    $query->whereDate('date', $tanggal)
                        ->orWhere('status', self::STATUS_DIPINJAM);
                })
                ->first();
        }

        $query->whereDate('date', $tanggal);

        // Ruangan tanpa jam dianggap memakai seluruh hari.
        if (blank($jamMulai) || blank($jamSelesai)) {
            return $query->first();
        }

        return $query
            ->where(function (Builder $query) use ($jamMulai, $jamSelesai) {
                $query->whereNull('jam_mulai')
                    ->orWhereNull('jam_selesai')
                    ->orWhere(function (Builder $query) use ($jamMulai, $jamSelesai) {
                        // Beririsan bila mulai lama < selesai baru DAN selesai lama > mulai baru.
                        $query->where('jam_mulai', '<', $jamSelesai)
                            ->where('jam_selesai', '>', $jamMulai);
                    });
            })
            ->first();
    }

    /**
     * Daftar pemakaian tempat pada tanggal tertentu (untuk ketersediaan jadwal).
     *
     * Untuk kendaraan, data yang masih berstatus "dipinjam" ikut disertakan
     * meskipun tanggalnya berbeda karena kendaraan tersebut terkunci sampai
     * statusnya diubah menjadi "tersedia".
     *
     * @return \Illuminate\Support\Collection<int, array{id: int, date: ?string, place: string, jam_mulai: ?string, jam_selesai: ?string, status: ?string, acara: string}>
     */
    public static function pemakaian(
        string $tanggal,
        ?string $jenis,
        ?int $kecualiId = null,
    ): \Illuminate\Support\Collection {
        if ($tanggal === '' || ! in_array($jenis, ['ruangan', 'kendaraan'], true)) {
            return collect();
        }

        return static::query()
            ->select(['id', 'date', 'place', 'jam_mulai', 'jam_selesai', 'status', 'participants'])
            ->where('jenis_pinjaman', $jenis)
            ->when(
                $jenis === 'kendaraan',
                fn (Builder $query) => $query->where(function (Builder $query) use ($tanggal) {
                    $query->whereDate('date', $tanggal)
                        ->orWhere('status', self::STATUS_DIPINJAM);
                }),
                fn (Builder $query) => $query->whereDate('date', $tanggal),
            )
            ->when($kecualiId !== null, fn (Builder $query) => $query->whereKeyNot($kecualiId))
            ->orderBy('date')
            ->orderBy('jam_mulai')
            ->get()
            ->map(fn (self $agenda): array => [
                'id' => (int) $agenda->id,
                'date' => $agenda->date?->format('Y-m-d'),
                'place' => (string) $agenda->place,
                'jam_mulai' => filled($agenda->jam_mulai) ? substr((string) $agenda->jam_mulai, 0, 5) : null,
                'jam_selesai' => filled($agenda->jam_selesai) ? substr((string) $agenda->jam_selesai, 0, 5) : null,
                'status' => $agenda->status,
                'acara' => (string) $agenda->participants,
            ]);
    }

    /**
     * Cari berdasarkan tempat, jenis pinjaman, tujuan, keterangan,
     * penanggung jawab, atau peserta/kegiatan.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(function (Builder $query) use ($like) {
            $query->where('place', 'like', $like)
                ->orWhere('jenis_pinjaman', 'like', $like)
                ->orWhere('tujuan', 'like', $like)
                ->orWhere('keterangan', 'like', $like)
                ->orWhere('person_in_charge', 'like', $like)
                ->orWhere('participants', 'like', $like);
        });
    }
}
