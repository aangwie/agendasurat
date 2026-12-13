<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\LetterNumberRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Permintaan nomor surat keluar dari bidang non-administrator.
 *
 * Akun bidang mengirim permintaan (kode depan nomor, uraian kegiatan, dan
 * tanggal surat). Administrator menerima notifikasi WhatsApp, lalu menerbitkan
 * nomor surat lewat menu Surat Keluar. Setelah nomor terbit, bidang pemohon
 * menerima notifikasi WhatsApp berisi nomor lengkapnya.
 */
class LetterNumberRequest extends Model
{
    /** @use HasFactory<LetterNumberRequestFactory> */
    use HasFactory;

    /**
     * Menunggu nomor surat diterbitkan administrator.
     */
    public const STATUS_PENDING = 'pending';

    /**
     * Nomor surat sudah diterbitkan (surat keluar tercatat).
     */
    public const STATUS_FULFILLED = 'fulfilled';

    /**
     * Permintaan ditolak administrator (mis. duplikat).
     */
    public const STATUS_REJECTED = 'rejected';

    /**
     * Permintaan nomor untuk surat keluar.
     */
    public const TYPE_OUTGOING = 'outgoing';

    /**
     * Permintaan nomor untuk surat tugas.
     */
    public const TYPE_TASK = 'task';

    /**
     * Daftar jenis surat yang dapat diminta nomornya.
     *
     * @var list<string>
     */
    public const TYPES = [self::TYPE_OUTGOING, self::TYPE_TASK];

    /**
     * Disk penyimpanan lampiran permintaan (privat, diunduh lewat controller).
     */
    public const ATTACHMENT_DISK = 'local';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'kode_bidang',
        'bidang_name',
        'letter_type',
        'letter_prefix',
        'subject',
        'letter_date',
        'attachment_path',
        'attachment_name',
        'status',
        'notify_status',
        'notify_message',
        'outgoing_letter_id',
        'task_letter_id',
        'fulfilled_notify_status',
        'fulfilled_notify_message',
        'fulfilled_at',
        'fulfilled_by',
    ];

    /**
     * Nilai awal atribut model (permintaan baru selalu menunggu nomor).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'letter_type' => self::TYPE_OUTGOING,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'letter_date' => 'date',
            'fulfilled_at' => 'datetime',
        ];
    }

    /**
     * Akun bidang pemohon.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Surat keluar yang menerbitkan nomor untuk permintaan ini.
     *
     * @return BelongsTo<OutgoingLetter, $this>
     */
    public function outgoingLetter(): BelongsTo
    {
        return $this->belongsTo(OutgoingLetter::class);
    }

    /**
     * Surat tugas yang menerbitkan nomor untuk permintaan ini.
     *
     * @return BelongsTo<TaskLetter, $this>
     */
    public function taskLetter(): BelongsTo
    {
        return $this->belongsTo(TaskLetter::class);
    }

    /**
     * Surat bernomor yang menerbitkan nomor untuk permintaan ini (bila ada).
     */
    public function fulfilledLetter(): OutgoingLetter|TaskLetter|null
    {
        return $this->outgoingLetter ?? $this->taskLetter;
    }

    /**
     * Administrator yang menerbitkan nomor surat.
     *
     * @return BelongsTo<User, $this>
     */
    public function fulfilledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fulfilled_by');
    }

    /**
     * Batasi kueri pada permintaan yang masih menunggu nomor surat.
     *
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Batasi kueri pada permintaan yang masih relevan bagi pemohon.
     *
     * Permintaan yang dibatalkan administrator kini langsung dihapus, tetapi
     * baris lama berstatus "Ditolak" tetap disembunyikan dari riwayat pemohon.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleToOwner(Builder $query): void
    {
        $query->where('status', '<>', self::STATUS_REJECTED);
    }

    /**
     * Rincian notifikasi sidebar per jenis surat.
     *
     * Balon sidebar menghitung permintaan nomor yang belum dilihat pengguna:
     * permintaan baru (masih menunggu nomor) dan nomor yang baru diterbitkan.
     * Setelah menunya dibuka, angka kembali nol dan balonnya hilang.
     *
     * Administrator melihat seluruh permintaan, sedangkan akun bidang hanya
     * melihat permintaannya sendiri.
     *
     * @return array<string, array{pending: int, fulfilled: int, total: int}>
     */
    public static function sidebarBadges(?User $user): array
    {
        $badges = [];

        foreach (self::TYPES as $type) {
            $badges[$type] = ['pending' => 0, 'fulfilled' => 0, 'total' => 0];
        }

        if ($user === null) {
            return $badges;
        }

        $isAdmin = $user->isAdmin();
        $seenByType = LetterNumberRequestView::seenAtMany($user);

        foreach ($seenByType as $type => $seenAt) {
            $query = self::query()
                ->where('letter_type', $type)
                ->whereIn('status', [self::STATUS_PENDING, self::STATUS_FULFILLED]);

            if (! $isAdmin) {
                $query->where('user_id', $user->id);
            }

            // Hanya permintaan yang masuk (atau nomornya terbit) setelah
            // kunjungan terakhir yang masih dianggap belum dilihat.
            if ($seenAt !== null) {
                $query->where(function (Builder $query) use ($seenAt, $isAdmin): void {
                    $query->where('created_at', '>', $seenAt);

                    if (! $isAdmin) {
                        $query->orWhere('fulfilled_at', '>', $seenAt);
                    }
                });
            }

            $counts = $query
                ->selectRaw('status, count(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status');

            foreach ($counts as $status => $aggregate) {
                if (! array_key_exists($status, $badges[$type])) {
                    continue;
                }

                $badges[$type][$status] = (int) $aggregate;
                $badges[$type]['total'] += (int) $aggregate;
            }
        }

        return $badges;
    }

    /**
     * Keterangan balon notifikasi, mis. "2 menunggu · 5 nomor terbit".
     *
     * @param  array{pending: int, fulfilled: int, total: int}  $badge
     */
    public static function sidebarBadgeTitle(array $badge): ?string
    {
        if (($badge['total'] ?? 0) <= 0) {
            return null;
        }

        return ($badge['pending'] ?? 0).' menunggu · '.($badge['fulfilled'] ?? 0).' nomor terbit';
    }

    /**
     * Permintaan pemohon yang nomornya baru terbit sejak kunjungan terakhir.
     *
     * Dipakai penanda "Baru" pada daftar permintaan milik pemohon.
     *
     * @return list<int> ID permintaan yang nomornya baru terbit.
     */
    public static function newlyFulfilledIds(User $user, string $letterType, ?CarbonInterface $seenAt): array
    {
        return self::query()
            ->where('user_id', $user->id)
            ->where('letter_type', $letterType)
            ->where('status', self::STATUS_FULFILLED)
            ->when($seenAt !== null, fn (Builder $query) => $query->where('fulfilled_at', '>', $seenAt))
            ->orderByDesc('fulfilled_at')
            ->pluck('id')
            ->all();
    }

    /**
     * Apakah permintaan ini masih menunggu nomor surat?
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Pemohon boleh mengubah permintaannya selama masih menunggu nomor.
     */
    public function canBeEditedBy(User $user): bool
    {
        return ! $user->isAdmin()
            && $this->user_id === $user->id
            && $this->isPending();
    }

    /**
     * Pemohon boleh menghapus permintaannya selama masih menunggu nomor;
     * administrator boleh membatalkan permintaan yang masih menunggu nomor.
     */
    public function canBeDeletedBy(User $user): bool
    {
        if (! $this->isPending()) {
            return false;
        }

        return $user->isAdmin() || $this->user_id === $user->id;
    }

    /**
     * Label status untuk ditampilkan pada halaman.
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Menunggu nomor',
            self::STATUS_FULFILLED => 'Nomor terbit',
            self::STATUS_REJECTED => 'Ditolak',
            default => 'Tidak diketahui',
        };
    }

    /**
     * Tanggal surat dalam format Indonesia, mis. "12 Januari 2026".
     */
    public function letterDateLabel(): string
    {
        return $this->letter_date?->locale('id')->translatedFormat('j F Y') ?? '—';
    }

    /**
     * Waktu permintaan dikirim dalam format Indonesia.
     */
    public function requestedAtLabel(): string
    {
        return $this->created_at?->locale('id')->translatedFormat('j F Y, H:i') ?? '—';
    }

    /**
     * Apakah permintaan memiliki lampiran berkas.
     */
    public function hasAttachment(): bool
    {
        return filled($this->attachment_path);
    }

    /**
     * Apakah lampiran tersimpan DAN berkasnya benar-benar ada di disk.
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
     * Jenis lampiran: "image", "pdf", atau "other".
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
     * Hapus berkas lampiran dari disk (sebelum mengganti/menghapus permintaan).
     */
    public function deleteAttachment(): void
    {
        if (! $this->hasAttachment()) {
            return;
        }

        Storage::disk(self::ATTACHMENT_DISK)->delete((string) $this->attachment_path);
    }
}
