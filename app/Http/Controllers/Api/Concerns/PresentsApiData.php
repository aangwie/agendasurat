<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Agenda;
use App\Models\IncomingLetter;
use App\Models\InstitutionProfile;
use App\Models\JadwalKegiatan;
use App\Models\OutgoingLetter;
use App\Models\Pegawai;
use App\Models\SkKadisLetter;
use App\Models\TaskLetter;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Bentuk data JSON yang dipakai aplikasi Android.
 *
 * Setiap payload menyertakan label siap tampil (tanggal bahasa Indonesia,
 * label sifat/status) agar aplikasi tidak perlu menduplikasi aturan penamaan
 * yang sudah ada pada model Laravel.
 */
trait PresentsApiData
{
    /**
     * Metadata pagination agar aplikasi dapat memuat halaman berikutnya.
     *
     * @return array{current_page: int, last_page: int, per_page: int, total: int, from: ?int, to: ?int}
     */
    protected function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }

    /**
     * Data akun yang sedang masuk.
     *
     * @return array<string, mixed>
     */
    protected function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'alias' => $user->alias,
            'initials' => $user->initials,
            'email' => $user->email,
            'phone' => $user->phone,
            'kode_bidang' => $user->kode_bidang,
            'bidang_label' => $user->bidangLabel(),
            'is_admin' => $user->isAdmin(),
            'can_manage_incoming_letters' => $user->canManageIncomingLetters(),
        ];
    }

    /**
     * Profil instansi (kop aplikasi).
     *
     * @return array<string, mixed>
     */
    protected function institutionPayload(?InstitutionProfile $institution): array
    {
        $institution ??= InstitutionProfile::current();

        return [
            'name' => $institution->display_name,
            'government' => $institution->display_government,
            'address' => $institution->address,
            'website' => $institution->website,
            'email' => $institution->email,
            'logo_url' => $institution->logo_url,
        ];
    }

    /**
     * Ringkasan / rincian surat masuk.
     *
     * @return array<string, mixed>
     */
    protected function incomingLetterPayload(IncomingLetter $letter, ?User $viewer = null, bool $detailed = false): array
    {
        $payload = [
            'id' => $letter->id,
            'agenda_number' => $letter->agenda_number,
            'year' => (int) $letter->year,
            'received_date' => $letter->received_date?->format('Y-m-d'),
            'received_date_label' => $this->dateLabel($letter->received_date),
            'letter_date' => $letter->letter_date?->format('Y-m-d'),
            'letter_date_label' => $this->dateLabel($letter->letter_date),
            'letter_number' => $letter->letter_number,
            'sender' => $letter->sender,
            'subject' => $letter->subject,
            'sifat' => array_values($letter->sifat ?? []),
            'sifat_labels' => $letter->sifatLabels(),
            'has_attachment' => $letter->hasAttachment(),
            'attachment' => $this->attachmentPayload($letter),
            'can_manage' => $viewer?->canManageIncomingLetters() ?? false,
        ];

        if ($detailed) {
            $payload['dispositions'] = $letter->latestDispositions()
                ->map(fn ($disposition): array => [
                    'id' => $disposition->id,
                    'kode_bidang' => $disposition->kode_bidang,
                    'bidang_name' => $disposition->bidang_name,
                    'status' => $disposition->status,
                    'status_label' => $disposition->statusLabel(),
                    'sent_at_label' => $disposition->sent_at?->locale('id')->translatedFormat('j M Y H:i'),
                ])
                ->values()
                ->all();

            $payload['created_at_label'] = $letter->created_at?->locale('id')->translatedFormat('j F Y H:i');
            $payload['updated_at_label'] = $letter->updated_at?->locale('id')->translatedFormat('j F Y H:i');
        }

        return $payload;
    }

    /**
     * Data lampiran surat masuk (tautan unduh bertanda tangan 60 menit).
     *
     * @return array{available: bool, name: ?string, kind: string, mime: ?string, url: ?string}
     */
    protected function attachmentPayload(IncomingLetter $letter): array
    {
        $available = $letter->hasStoredAttachment();

        return [
            'available' => $available,
            'name' => $available ? $letter->attachmentLabel() : null,
            'kind' => $available ? $letter->attachmentPreviewKind() : 'other',
            'mime' => $available ? $letter->attachmentMimeType() : null,
            'url' => $available
                ? URL::temporarySignedRoute(
                    'api.surat-masuk.lampiran',
                    now()->addMinutes(60),
                    ['incomingLetter' => $letter->id],
                    absolute: false,
                )
                : null,
        ];
    }

    /**
     * Surat bernomor (keluar, tugas, SK Kadis) — strukturnya sama.
     *
     * @return array<string, mixed>
     */
    protected function numberedLetterPayload(OutgoingLetter|TaskLetter|SkKadisLetter $letter, string $module, ?User $viewer = null): array
    {
        return [
            'id' => $letter->id,
            'module' => $module,
            'letter_number' => $letter->fullCode(),
            'letter_prefix' => $letter->letter_prefix,
            'kode_bidang' => $letter->kode_bidang,
            'code' => $letter->code,
            'sub_code' => $letter->sub_code,
            'year' => (int) $letter->year,
            'month' => (int) $letter->month,
            'month_label' => $letter->monthLabel(),
            'subject' => $letter->subject,
            'bidang' => $letter->bidang,
            'letter_date' => $letter->letter_date?->format('Y-m-d'),
            'letter_date_label' => $this->dateLabel($letter->letter_date),
            'created_by' => $letter->user?->name,
            'can_manage' => $viewer !== null && $letter->canBeManagedBy($viewer),
        ];
    }

    /**
     * Agenda kegiatan / peminjaman.
     *
     * @return array<string, mixed>
     */
    protected function agendaPayload(Agenda $agenda): array
    {
        return [
            'id' => $agenda->id,
            'date' => $agenda->date?->format('Y-m-d'),
            'date_label' => $this->dateLabel($agenda->date),
            'day_label' => $agenda->date?->locale('id')->translatedFormat('l'),
            'jam_mulai' => filled($agenda->jam_mulai) ? substr((string) $agenda->jam_mulai, 0, 5) : null,
            'jam_selesai' => filled($agenda->jam_selesai) ? substr((string) $agenda->jam_selesai, 0, 5) : null,
            'jam_range' => $agenda->jamRangeLabel(),
            'place' => $agenda->place,
            'tempat_label' => $agenda->tempatLabel(),
            'jenis_pinjaman' => $agenda->jenis_pinjaman,
            'jenis_label' => $agenda->jenisPinjamanLabel(),
            'status' => $agenda->status,
            'status_label' => $agenda->status !== null ? $agenda->statusLabel() : null,
            'tujuan' => $agenda->tujuan,
            'keterangan' => $agenda->keterangan,
            'person_in_charge' => $agenda->person_in_charge,
            'participants' => $agenda->participants,
            'jumlah_peserta' => $agenda->jumlah_peserta,
            'jumlah_peserta_label' => $agenda->jumlahPesertaLabel(),
        ];
    }

    /**
     * Jadwal kegiatan beserta pegawai peserta.
     *
     * @return array<string, mixed>
     */
    protected function jadwalPayload(JadwalKegiatan $jadwal): array
    {
        $jadwal->loadMissing(['pegawais.user', 'user']);

        return [
            'id' => $jadwal->id,
            'acara' => $jadwal->acara,
            'tanggal_kegiatan' => $jadwal->tanggal_kegiatan?->format('Y-m-d'),
            'tanggal_label' => $this->dateLabel($jadwal->tanggal_kegiatan),
            'jam' => filled($jadwal->jam) ? substr((string) $jadwal->jam, 0, 5) : null,
            'jam_label' => $jadwal->jamLabel(),
            'tempat' => $jadwal->tempat,
            'pegawai_count' => $jadwal->pegawais->count(),
            'pegawai' => $jadwal->pegawais
                ->map(fn (Pegawai $pegawai): array => [
                    'id' => $pegawai->id,
                    'nama' => $pegawai->nama,
                    'nip' => $pegawai->nip,
                    'jabatan' => $pegawai->jabatan,
                    'bidang' => $pegawai->user?->bidangLabel(),
                ])
                ->values()
                ->all(),
            'created_by' => $jadwal->user?->name,
        ];
    }

    /**
     * Tanggal bahasa Indonesia, mis. "7 Desember 2026".
     */
    protected function dateLabel(?Carbon $date): ?string
    {
        return $date?->locale('id')->translatedFormat('j F Y');
    }
}
