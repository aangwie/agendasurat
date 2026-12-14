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
            'institution_name' => $institution->institution_name,
            'government_name' => $institution->government_name,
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
            'print_url' => URL::temporarySignedRoute(
                'api.surat-masuk.cetak',
                now()->addMinutes(60),
                ['incomingLetter' => $letter->id],
                absolute: false,
            ),
            'can_manage' => $viewer?->canManageIncomingLetters() ?? false,
            'disposition_targets' => $letter->latestDispositions()
                ->map(fn ($disposition): array => $this->dispositionSummaryPayload($disposition))
                ->values()
                ->all(),
        ];

        if ($detailed) {
            $payload['dispositions'] = $letter->latestDispositions()
                ->map(fn ($disposition): array => array_merge(
                    $this->dispositionSummaryPayload($disposition),
                    [
                        'id' => $disposition->id,
                        'status' => $disposition->status,
                        'status_label' => $disposition->statusLabel(),
                        'sent_at_label' => $disposition->sent_at?->locale('id')->translatedFormat('j M Y H:i'),
                    ],
                ))
                ->values()
                ->all();

            $payload['created_at_label'] = $letter->created_at?->locale('id')->translatedFormat('j F Y H:i');
            $payload['updated_at_label'] = $letter->updated_at?->locale('id')->translatedFormat('j F Y H:i');
        }

        return $payload;
    }

    /**
     * Ringkasan tujuan disposisi surat masuk (label alias bidang penerima).
     *
     * @return array<string, mixed>
     */
    protected function dispositionSummaryPayload(\App\Models\LetterDisposition $disposition): array
    {
        $user = $disposition->user;
        $alias = trim((string) ($user?->alias ?? ''));

        return [
            'id' => $disposition->id,
            'kode_bidang' => $disposition->kode_bidang,
            'bidang_name' => $disposition->bidang_name,
            'alias' => $alias !== '' ? $alias : null,
            'label' => $user?->bidangLabel() ?: (string) $disposition->bidang_name,
            'status' => $disposition->status,
            'status_label' => $disposition->statusLabel(),
            'sent_at_label' => $disposition->sent_at?->locale('id')->translatedFormat('j M Y H:i'),
        ];
    }

    /**
     * Data lampiran surat masuk (tautan unduh bertanda tangan 60 menit).
     *
     * @return array{available: bool, name: ?string, kind: string, mime: ?string, url: ?string}
     */
    protected function attachmentPayload(IncomingLetter $letter): array
    {
        $available = $letter->hasStoredAttachment();
        $size = null;

        if ($available) {
            $size = \Illuminate\Support\Facades\Storage::disk(IncomingLetter::ATTACHMENT_DISK)
                ->size((string) $letter->attachment_path);
            $size = $size === false ? null : (int) $size;
        }

        return [
            'available' => $available,
            'name' => $available ? $letter->attachmentLabel() : null,
            'kind' => $available ? $letter->attachmentPreviewKind() : 'other',
            'mime' => $available ? $letter->attachmentMimeType() : null,
            'size_kb' => $size !== null ? max(1, (int) ceil($size / 1024)) : null,
            'max_kb' => 10240,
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
    protected function agendaPayload(Agenda $agenda, ?User $viewer = null): array
    {
        $agenda->loadMissing(['requester', 'reviewer']);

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
            'tanggal_kembali' => $agenda->tanggal_kembali?->format('Y-m-d'),
            'tanggal_kembali_label' => $agenda->tanggalKembaliLabel(),
            'approval_status' => $agenda->approval_status,
            'approval_label' => $agenda->approvalLabel(),
            'requested_by' => $agenda->requested_by,
            'requester_name' => $agenda->requester?->name,
            'requester_bidang' => $agenda->requester?->bidangLabel(),
            'reviewed_at_label' => $agenda->reviewed_at?->locale('id')->translatedFormat('j F Y, H:i'),
            'reviewer_name' => $agenda->reviewer?->name,
            'review_note' => $agenda->review_note,
            'can_edit' => $viewer !== null && $agenda->canBeEditedBy($viewer),
            'can_delete' => $viewer !== null && $agenda->canBeDeletedBy($viewer),
            'can_approve' => $viewer !== null && $agenda->canBeApprovedBy($viewer),
            'can_mark_returned' => $viewer !== null && $agenda->canBeReturnedBy($viewer),
            'can_cancel_return' => $viewer !== null && $agenda->canBeReturnCancelledBy($viewer),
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
            'pegawai_ids' => $jadwal->pegawais->pluck('id')->values()->all(),
            'pegawai' => $jadwal->pegawais
                ->map(fn (Pegawai $pegawai): array => $this->pegawaiPayload($pegawai))
                ->values()
                ->all(),
            'created_by' => $jadwal->user?->name,
        ];
    }

    /**
     * Data pegawai (dipakai pada daftar pegawai & pilihan peserta jadwal).
     *
     * @return array<string, mixed>
     */
    protected function pegawaiPayload(Pegawai $pegawai): array
    {
        $pegawai->loadMissing('user');

        return [
            'id' => $pegawai->id,
            'user_id' => $pegawai->user_id,
            'nama' => $pegawai->nama,
            'nip' => $pegawai->nip,
            'jabatan' => $pegawai->jabatan,
            'nomor_hp' => $pegawai->nomor_hp,
            'bidang' => $pegawai->user?->name,
            'bidang_label' => $pegawai->user?->bidangLabel(),
            'kode_bidang' => $pegawai->user?->kode_bidang,
            'label' => $pegawai->pickerLabel(),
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
