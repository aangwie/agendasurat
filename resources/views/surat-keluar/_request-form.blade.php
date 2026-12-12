{{--
    Pemicu popup SweetAlert2 "Request Nomor Surat".
    Formulir diisi di dalam popup (lihat resources/js/surat-keluar-permintaan.js).
--}}
<div data-request-number-modal class="hidden"
    data-store-url="{{ route('surat-keluar.permintaan.store') }}"
    data-update-template="{{ route('surat-keluar.permintaan.update', ['letterNumberRequest' => '__ID__']) }}"
    data-letter-type="outgoing"
    data-bidang-name="{{ auth()->user()->bidangLabel() }}"
    data-kode-bidang="{{ auth()->user()->kode_bidang ?: '' }}"
    data-default-date="{{ now()->format('Y-m-d') }}">
</div>
