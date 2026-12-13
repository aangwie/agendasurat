<?php

namespace App\Models;

use Database\Factories\LetterNumberRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
}
