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
     * - Kendaraan (dan jenis lain): satu tempat hanya boleh dipakai sekali per
     *   tanggal, sehingga seluruh hari dianggap terpakai.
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
            ->whereDate('date', $tanggal)
            ->where('jenis_pinjaman', $jenis)
            ->where('place', $tempat);

        if ($kecualiId !== null) {
            $query->whereKeyNot($kecualiId);
        }

        // Kendaraan: sekali pakai per tanggal (sepanjang hari).
        if ($jenis !== 'ruangan') {
            return $query->first();
        }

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
     * @return \Illuminate\Support\Collection<int, array{id: int, place: string, jam_mulai: ?string, jam_selesai: ?string, acara: string}>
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
            ->select(['id', 'place', 'jam_mulai', 'jam_selesai', 'participants'])
            ->whereDate('date', $tanggal)
            ->where('jenis_pinjaman', $jenis)
            ->when($kecualiId !== null, fn (Builder $query) => $query->whereKeyNot($kecualiId))
            ->orderBy('jam_mulai')
            ->get()
            ->map(fn (self $agenda): array => [
                'id' => (int) $agenda->id,
                'place' => (string) $agenda->place,
                'jam_mulai' => filled($agenda->jam_mulai) ? substr((string) $agenda->jam_mulai, 0, 5) : null,
                'jam_selesai' => filled($agenda->jam_selesai) ? substr((string) $agenda->jam_selesai, 0, 5) : null,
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
