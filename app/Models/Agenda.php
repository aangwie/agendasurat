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
        'Toyota Avanza',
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
     * Permintaan peminjaman masih menunggu persetujuan administrator.
     */
    public const APPROVAL_PENDING = 'pending';

    /**
     * Permintaan peminjaman sudah disetujui administrator.
     */
    public const APPROVAL_APPROVED = 'approved';

    /**
     * Permintaan peminjaman ditolak administrator.
     */
    public const APPROVAL_REJECTED = 'rejected';

    /**
     * Pilihan status persetujuan peminjaman.
     *
     * @var array<string, string>
     */
    public const APPROVAL_STATUSES = [
        self::APPROVAL_PENDING => 'Menunggu persetujuan',
        self::APPROVAL_APPROVED => 'Disetujui',
        self::APPROVAL_REJECTED => 'Ditolak',
    ];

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
        'approval_status',
        'requested_by',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'tanggal_kembali',
        'tujuan',
        'keterangan',
        'person_in_charge',
        'participants',
        'jumlah_peserta',
    ];

    /**
     * Nilai awal atribut model.
     *
     * Agenda lama (tanpa data persetujuan) dianggap sudah disetujui.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'approval_status' => self::APPROVAL_APPROVED,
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
            'tanggal_kembali' => 'date',
            'reviewed_at' => 'datetime',
            'jumlah_peserta' => 'integer',
        ];
    }

    /**
     * Akun bidang yang mengajukan peminjaman.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this>
     */
    public function requester(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Administrator yang menyetujui/menolak permintaan.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this>
     */
    public function reviewer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Label status persetujuan, mis. "Menunggu persetujuan".
     */
    public function approvalLabel(): string
    {
        return self::APPROVAL_STATUSES[(string) $this->approval_status] ?? 'Disetujui';
    }

    /**
     * Apakah permintaan masih menunggu persetujuan administrator?
     */
    public function isPending(): bool
    {
        return $this->approval_status === self::APPROVAL_PENDING;
    }

    /**
     * Apakah permintaan sudah disetujui administrator?
     */
    public function isApproved(): bool
    {
        return $this->approval_status === self::APPROVAL_APPROVED;
    }

    /**
     * Apakah permintaan ditolak administrator?
     */
    public function isRejected(): bool
    {
        return $this->approval_status === self::APPROVAL_REJECTED;
    }

    /**
     * Tanggal kembali kendaraan dalam format Indonesia.
     */
    public function tanggalKembaliLabel(): ?string
    {
        return $this->tanggal_kembali?->locale('id')->translatedFormat('j F Y');
    }

    /**
     * Apakah agenda ini milik pengguna (permintaan yang diajukan sendiri)?
     */
    public function isOwnedBy(User $user): bool
    {
        return $this->requested_by !== null && (int) $this->requested_by === (int) $user->id;
    }

    /**
     * Administrator boleh menyetujui permintaan yang masih menunggu.
     */
    public function canBeApprovedBy(User $user): bool
    {
        return $user->isAdmin() && $this->isPending();
    }

    /**
     * Administrator boleh menandai kendaraan sudah kembali (dipinjam -> tersedia).
     */
    public function canBeReturnedBy(User $user): bool
    {
        return $user->isAdmin()
            && $this->jenis_pinjaman === 'kendaraan'
            && $this->isApproved()
            && $this->status === self::STATUS_DIPINJAM;
    }

    /**
     * Administrator boleh membatalkan konfirmasi kendaraan kembali
     * (tersedia -> dipinjam) bila salah menandai pengembalian.
     */
    public function canBeReturnCancelledBy(User $user): bool
    {
        return $user->isAdmin()
            && $this->jenis_pinjaman === 'kendaraan'
            && $this->isApproved()
            && $this->status === self::STATUS_TERSEDIA
            && $this->tanggal_kembali !== null;
    }

    /**
     * Administrator boleh mengubah seluruh agenda; akun bidang hanya boleh
     * mengubah permintaannya sendiri yang masih menunggu persetujuan.
     */
    public function canBeEditedBy(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->isOwnedBy($user) && $this->isPending();
    }

    /**
     * Hanya administrator yang boleh menghapus agenda. Akun bidang tidak
     * diizinkan menghapus agenda apa pun, termasuk pengajuannya sendiri.
     */
    public function canBeDeletedBy(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Batasi kueri pada agenda yang boleh dilihat pengguna.
     *
     * Administrator melihat semua agenda. Akun bidang melihat agenda yang sudah
     * disetujui ditambah permintaannya sendiri (termasuk yang ditolak).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user === null || $user->isAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where('approval_status', self::APPROVAL_APPROVED)
                ->orWhere('requested_by', $user->id);
        });
    }

    /**
     * Batasi kueri pada permintaan yang masih menunggu persetujuan.
     *
     * @param  Builder<self>  $query
     */
    public function scopePendingApproval(Builder $query): void
    {
        $query->where('approval_status', self::APPROVAL_PENDING);
    }

    /**
     * Rincian balon notifikasi menu Agenda untuk semua peran.
     *
     * Balon menghitung permintaan peminjaman yang belum dilihat sekaligus
     * tanggapan (disetujui/ditolak) yang belum dilihat:
     * - Administrator melihat seluruh permintaan dan tanggapan, kecuali
     *   tanggapan yang ia proses sendiri.
     * - Akun bidang melihat permintaan serta tanggapan atas permintaannya.
     *
     * @return array{pending: int, approved: int, rejected: int, reviewed: int, total: int}
     */
    public static function sidebarBadge(?User $user): array
    {
        $badge = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'reviewed' => 0, 'total' => 0];

        if ($user === null) {
            return $badge;
        }

        $seenAt = AgendaView::seenAt($user);

        $pending = self::query()->visibleTo($user)->pendingApproval();
        $reviewed = self::query()->visibleTo($user)->whereNotNull('reviewed_at');

        if ($seenAt !== null) {
            $pending->where('created_at', '>', $seenAt);
            $reviewed->where('reviewed_at', '>', $seenAt);
        }

        if ($user->isAdmin()) {
            // Persetujuan/penolakan yang dilakukan sendiri bukan notifikasi baru.
            $reviewed->where(function (Builder $query) use ($user): void {
                $query->whereNull('reviewed_by')
                    ->orWhere('reviewed_by', '<>', $user->id);
            });
        } else {
            // Akun bidang hanya melihat permintaan dan tanggapannya sendiri.
            $pending->where('requested_by', $user->id);
            $reviewed->where('requested_by', $user->id);
        }

        $badge['pending'] = $pending->count();
        $badge['approved'] = (clone $reviewed)->where('approval_status', self::APPROVAL_APPROVED)->count();
        $badge['rejected'] = (clone $reviewed)->where('approval_status', self::APPROVAL_REJECTED)->count();
        $badge['reviewed'] = $badge['approved'] + $badge['rejected'];
        $badge['total'] = $badge['pending'] + $badge['reviewed'];

        return $badge;
    }

    /**
     * Keterangan balon notifikasi, mis. "2 menunggu · 1 disetujui · 1 ditolak".
     *
     * @param  array{pending: int, approved: int, rejected: int, reviewed: int, total: int}  $badge
     */
    public static function sidebarBadgeTitle(array $badge): ?string
    {
        if (($badge['total'] ?? 0) <= 0) {
            return null;
        }

        $pending = (int) ($badge['pending'] ?? 0);
        $approved = (int) ($badge['approved'] ?? 0);
        $rejected = (int) ($badge['rejected'] ?? 0);

        // Tanpa tanggapan: pertahankan keterangan lama yang lebih jelas.
        if ($approved === 0 && $rejected === 0) {
            return $pending.' permintaan menunggu persetujuan';
        }

        $parts = [];

        if ($pending > 0) {
            $parts[] = $pending.' menunggu';
        }

        if ($approved > 0) {
            $parts[] = $approved.' disetujui';
        }

        if ($rejected > 0) {
            $parts[] = $rejected.' ditolak';
        }

        return implode(' · ', $parts);
    }

    /**
     * Agenda yang belum dilihat pengguna (untuk notifikasi aplikasi Android).
     *
     * Isinya sama dengan angka balon: permintaan baru dan tanggapan baru
     * (disetujui/ditolak) yang relevan bagi setiap peran.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function unseenFor(?User $user, int $limit = 20): \Illuminate\Support\Collection
    {
        if ($user === null) {
            return collect();
        }

        $seenAt = AgendaView::seenAt($user);

        $pending = self::query()
            ->visibleTo($user)
            ->pendingApproval()
            ->with(['requester', 'reviewer']);

        $reviewed = self::query()
            ->visibleTo($user)
            ->whereNotNull('reviewed_at')
            ->with(['requester', 'reviewer']);

        if ($seenAt !== null) {
            $pending->where('created_at', '>', $seenAt);
            $reviewed->where('reviewed_at', '>', $seenAt);
        }

        if ($user->isAdmin()) {
            // Tanggapan yang diproses sendiri tidak perlu muncul lagi.
            $reviewed->where(function (Builder $query) use ($user): void {
                $query->whereNull('reviewed_by')
                    ->orWhere('reviewed_by', '<>', $user->id);
            });
        } else {
            $pending->where('requested_by', $user->id);
            $reviewed->where('requested_by', $user->id);
        }

        return $pending->get()
            ->concat($reviewed->get())
            ->sortByDesc(fn (self $agenda): int => ($agenda->reviewed_at ?? $agenda->created_at)?->getTimestamp() ?? 0)
            ->take($limit)
            ->values();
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
     * - Kendaraan: tidak boleh dipakai lagi pada tanggal yang sama selama
     *   peminjaman sebelumnya belum ditandai "tersedia". Kendaraan yang masih
     *   berstatus "dipinjam" juga terkunci pada tanggal mana pun sampai
     *   statusnya diubah menjadi "tersedia" (selesai).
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
            ->where('place', $tempat)
            // Permintaan yang ditolak tidak mengunci tempat/kendaraan.
            ->where('approval_status', '<>', self::APPROVAL_REJECTED);

        if ($kecualiId !== null) {
            $query->whereKeyNot($kecualiId);
        }

        // Kendaraan: terkunci pada tanggal mana pun selama statusnya masih
        // "dipinjam", atau pada tanggal yang sama bila belum ditandai tersedia.
        if ($jenis !== 'ruangan') {
            return $query
                ->where(function (Builder $query) use ($tanggal) {
                    $query->where('status', self::STATUS_DIPINJAM)
                        ->orWhere(function (Builder $query) use ($tanggal) {
                            $query->whereDate('date', $tanggal)
                                ->where(function (Builder $query) {
                                    $query->whereNull('status')
                                        ->orWhere('status', '<>', self::STATUS_TERSEDIA);
                                });
                        });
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
     * statusnya diubah menjadi "tersedia". Peminjaman pada tanggal yang sama
     * yang sudah berstatus "tersedia" tidak lagi dianggap sebagai pemakaian.
     *
     * @return \Illuminate\Support\Collection<int, array{id: int, date: ?string, place: string, jam_mulai: ?string, jam_selesai: ?string, status: ?string, approval_status: ?string, acara: string}>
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
            ->select(['id', 'date', 'place', 'jam_mulai', 'jam_selesai', 'status', 'participants', 'approval_status'])
            ->where('jenis_pinjaman', $jenis)
            ->where('approval_status', '<>', self::APPROVAL_REJECTED)
            ->when(
                $jenis === 'kendaraan',
                fn (Builder $query) => $query->where(function (Builder $query) use ($tanggal) {
                    $query->where('status', self::STATUS_DIPINJAM)
                        ->orWhere(function (Builder $query) use ($tanggal) {
                            $query->whereDate('date', $tanggal)
                                ->where(function (Builder $query) {
                                    $query->whereNull('status')
                                        ->orWhere('status', '<>', self::STATUS_TERSEDIA);
                                });
                        });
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
                'approval_status' => $agenda->approval_status,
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
