<?php

namespace App\Models;

use Database\Factories\IncomingLetterFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class IncomingLetter extends Model
{
    /** @use HasFactory<IncomingLetterFactory> */
    use HasFactory;

    /**
     * Pilihan sifat surat (checkbox).
     *
     * @var array<string, string>
     */
    public const SIFAT_OPTIONS = [
        'segera' => 'Segera/Penting',
        'terbuka' => 'Terbuka',
        'rahasia' => 'Rahasia',
    ];

    /**
     * Kode bidang Subbagian Umum dan Kepegawaian.
     *
     * Sejak pembatasan akses, akun ini sama seperti bidang lain: hanya dapat
     * membaca dan mencetak surat masuk; pencatatan khusus administrator.
     * Konstanta dipertahankan sebagai penanda bidang pada data/seed.
     */
    public const MANAGER_KODE_BIDANG = '408.37.01';

    /**
     * Disk penyimpanan lampiran surat (privat, diunduh lewat controller).
     */
    public const ATTACHMENT_DISK = 'local';

    /**
     * Jumlah tahun ke belakang yang selalu tersedia pada filter tahun.
     *
     * Pilihan filter berisi tahun berjalan ditambah tahun-tahun sebelumnya
     * sebanyak angka ini (5 tahun ke belakang + tahun sekarang).
     */
    public const YEAR_FILTER_YEARS_BACK = 5;

    /**
     * The attributes that are mass assignable.
     *
     * Kolom `year` tidak termasuk: nilainya selalu diturunkan dari
     * `received_date` lewat event `saving`.
     *
     * @var list<string>
     */
    protected $fillable = [
        'agenda_number',
        'received_date',
        'letter_date',
        'letter_number',
        'sender',
        'subject',
        'sifat',
        'attachment_path',
        'attachment_name',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'received_date' => 'date',
            'letter_date' => 'date',
            'sifat' => 'array',
        ];
    }

    /**
     * Tahun agenda selalu mengikuti tanggal diterima surat.
     *
     * Nomor agenda dimulai lagi dari 1 setiap tahun baru, sehingga tahun
     * disimpan bersama surat agar daftar dapat difilter per tahun dan
     * keunikan nomor agenda hanya berlaku dalam tahun yang sama.
     */
    protected static function booted(): void
    {
        static::saving(function (self $letter): void {
            $letter->year = (int) ($letter->received_date?->year ?? now()->year);
        });
    }

    /**
     * Get the human readable labels for the selected sifat.
     *
     * @return list<string>
     */
    public function sifatLabels(): array
    {
        return collect($this->sifat ?? [])
            ->map(fn (string $value): ?string => self::SIFAT_OPTIONS[$value] ?? null)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Riwayat disposisi surat ini.
     *
     * @return HasMany<LetterDisposition, $this>
     */
    public function dispositions(): HasMany
    {
        return $this->hasMany(LetterDisposition::class);
    }

    /**
     * Disposisi terakhir yang masih aktif untuk setiap bidang.
     *
     * Baris berstatus "cancelled" diabaikan sehingga badge pada tabel surat
     * masuk ikut hilang setelah disposisi dibatalkan.
     *
     * @return Collection<int, LetterDisposition>
     */
    public function latestDispositions(): Collection
    {
        return $this->dispositions
            ->sortByDesc('id')
            ->unique('kode_bidang')
            ->reject(fn (LetterDisposition $disposition): bool => $disposition->status === LetterDisposition::STATUS_CANCELLED)
            ->sortBy('kode_bidang')
            ->values();
    }

    /**
     * Apakah surat memiliki lampiran berkas.
     */
    public function hasAttachment(): bool
    {
        return filled($this->attachment_path);
    }

    /**
     * Apakah lampiran tersimpan DAN berkasnya benar-benar ada di disk.
     *
     * Dipakai sebelum membuat tautan publik pada notifikasi WhatsApp: tautan
     * hanya dibuat bila berkasnya dapat dikirim, sehingga penerima tidak
     * menerima tautan yang berakhir 404 (mis. berkas hilang setelah deploy).
     */
    public function hasStoredAttachment(): bool
    {
        if (! $this->hasAttachment()) {
            return false;
        }

        return Storage::disk(self::ATTACHMENT_DISK)->exists((string) $this->attachment_path);
    }

    /**
     * Nama berkas lampiran yang ditampilkan ke pengguna.
     */
    public function attachmentLabel(): string
    {
        return (string) ($this->attachment_name ?: basename((string) $this->attachment_path));
    }

    /**
     * MIME type berkas lampiran (null bila berkas tidak tersedia).
     */
    public function attachmentMimeType(): ?string
    {
        if (! $this->hasAttachment()) {
            return null;
        }

        $disk = Storage::disk(self::ATTACHMENT_DISK);
        $path = (string) $this->attachment_path;

        return $disk->exists($path) ? $disk->mimeType($path) : null;
    }

    /**
     * Jenis pratinjau lampiran: "image" (tampil sebagai gambar), "pdf"
     * (tampil lewat iframe), atau "other" (hanya tautan unduh).
     */
    public function attachmentPreviewKind(): string
    {
        $mime = (string) $this->attachmentMimeType();
        $extension = strtolower(pathinfo($this->attachmentLabel(), PATHINFO_EXTENSION));

        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            $mime === 'application/pdf' => 'pdf',
            in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) => 'image',
            $extension === 'pdf' => 'pdf',
            default => 'other',
        };
    }

    /**
     * Hapus berkas lampiran dari disk (dipanggil sebelum menimpa/menghapus surat).
     */
    public function deleteAttachment(): void
    {
        if (! $this->hasAttachment()) {
            return;
        }

        Storage::disk(self::ATTACHMENT_DISK)->delete((string) $this->attachment_path);
    }

    /**
     * Search the agenda number, letter number, sender, and subject.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(function (Builder $query) use ($like) {
            $query->where('agenda_number', 'like', $like)
                ->orWhere('letter_number', 'like', $like)
                ->orWhere('sender', 'like', $like)
                ->orWhere('subject', 'like', $like);
        });
    }

    /**
     * Batasi daftar surat pada tahun agenda tertentu.
     */
    public function scopeForYear(Builder $query, int $year): Builder
    {
        return $query->where('year', $year);
    }

    /**
     * Daftar tahun untuk filter surat masuk (terbaru lebih dulu).
     *
     * Pilihan selalu berisi tahun berjalan dan 5 tahun ke belakang, sehingga
     * tahun baru langsung dapat dipilih walaupun belum ada surat tercatat
     * (nomor agenda tahun tersebut otomatis dimulai lagi dari 1).
     *
     * Tahun lain yang masih memiliki surat ikut disertakan agar data lama
     * tetap dapat dibuka lewat filter.
     *
     * @return Collection<int, int>
     */
    public static function availableYears(): Collection
    {
        $currentYear = (int) now()->year;

        $years = collect(range($currentYear, $currentYear - self::YEAR_FILTER_YEARS_BACK));

        return $years
            ->merge(
                static::query()
                    ->whereNotNull('year')
                    ->distinct()
                    ->pluck('year'),
            )
            ->map(fn (int|string $year): int => (int) $year)
            ->unique()
            ->sortDesc()
            ->values();
    }

    /**
     * Nomor agenda terbesar pada satu tahun (0 bila belum ada).
     *
     * Nomor agenda disimpan sebagai string digit. Penambahan `+ 0` membuat
     * perbandingan berjalan numerik pada MySQL maupun SQLite, dan data lama
     * berformat lain (mis. "SM/2026/001") otomatis dihitung 0 sehingga diabaikan.
     *
     * Nomor agenda dimulai lagi dari 0 setiap tahun baru, jadi perhitungan
     * dibatasi pada tahun surat (`$year`, default tahun berjalan).
     */
    public static function maxAgendaNumber(?int $year = null): int
    {
        return (int) static::query()
            ->forYear($year ?? (int) now()->year)
            ->max(DB::raw('agenda_number + 0'));
    }

    /**
     * Nomor agenda berikutnya pada satu tahun.
     *
     * Tahun yang belum memiliki surat dimulai dari 0 (bukan 1), sedangkan
     * surat berikutnya memakai nomor agenda terakhir + 1 (mis. 0 => 1,
     * 1699 => 1700).
     */
    public static function suggestAgendaNumber(?int $year = null): string
    {
        $year ??= (int) now()->year;

        // Awal tahun: belum ada surat sama sekali pada tahun tersebut.
        if (! static::query()->forYear($year)->exists()) {
            return '0';
        }

        return (string) (static::maxAgendaNumber($year) + 1);
    }
}
