<?php

use App\Http\Controllers\AndroidReleaseController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IncomingLetterController;
use App\Http\Controllers\InstitutionProfileController;
use App\Http\Controllers\JadwalKegiatanController;
use App\Http\Controllers\KodeWilayahController;
use App\Http\Controllers\LetterClassificationController;
use App\Http\Controllers\LetterNumberRequestController;
use App\Http\Controllers\OutgoingLetterController;
use App\Http\Controllers\PegawaiController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SkKadisLetterController;
use App\Http\Controllers\TaskLetterController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WhatsappGatewayController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

// Token CSRF segar + memperpanjang masa aktif sesi selama tab masih terbuka.
// Dipakai oleh resources/js/csrf.js agar halaman tidak "419 Page Expired".
Route::get('csrf-token', function (Request $request) {
    return response()
        ->json(['token' => csrf_token()])
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
})->name('csrf-token');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

// Tautan lampiran untuk penerima disposisi WhatsApp: dapat dibuka tanpa login.
// Tanda tangan URL (signed:relative) membuat tautan hanya sah bila dibuat aplikasi,
// dan tetap berlaku walau domain publik berbeda dari APP_URL.
Route::get('surat-masuk/{incomingLetter}/lampiran-umum', [IncomingLetterController::class, 'publicAttachment'])
    ->middleware('signed:relative')
    ->name('surat-masuk.lampiran.umum');

// Tautan cadangan bila surat belum memiliki lampiran: lembar disposisi publik.
Route::get('surat-masuk/{incomingLetter}/cetak-umum', [IncomingLetterController::class, 'publicPrint'])
    ->middleware('signed:relative')
    ->name('surat-masuk.cetak.umum');

// Unduhan APK Android terbaru (Android 7 ARMv7 & Android 8+ ARM64).
// Dapat dibuka tanpa login agar layar paksa update di aplikasi tetap berfungsi.
Route::get('unduh/android/{abi}', [AndroidReleaseController::class, 'download'])
    ->whereIn('abi', ['armeabi-v7a', 'arm64-v8a'])
    ->name('android.download');

// Logout otomatis karena tidak ada aktivitas (lihat config/session.php).
// Berada di luar middleware `auth` agar tetap berfungsi ketika sesi sudah
// tidak valid; rute ini hanya mengakhiri sesi lalu kembali ke halaman masuk.
Route::get('keluar-idle', [AuthenticatedSessionController::class, 'idleLogout'])->name('logout.idle');

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Sinyal aktivitas pengguna dari hitungan mundur di browser.
    Route::get('sesi/aktif', [AuthenticatedSessionController::class, 'keepAlive'])->name('sesi.aktif');

    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('profil', [ProfileController::class, 'show'])->name('profil.show');

    Route::middleware('admin')->group(function () {
        Route::get('profil-instansi', [InstitutionProfileController::class, 'edit'])->name('profil-instansi.edit');
        Route::put('profil-instansi', [InstitutionProfileController::class, 'update'])->name('profil-instansi.update');

        // Data pegawai (admin) — bidang diambil dari data pengguna.
        Route::get('pegawai', [PegawaiController::class, 'index'])->name('pegawai.index');
        Route::post('pegawai', [PegawaiController::class, 'store'])->name('pegawai.store');
        Route::put('pegawai/{pegawai}', [PegawaiController::class, 'update'])->name('pegawai.update');
        Route::delete('pegawai/{pegawai}', [PegawaiController::class, 'destroy'])->name('pegawai.destroy');

        Route::get('pengguna', [UserController::class, 'index'])->name('pengguna.index');
        Route::post('pengguna', [UserController::class, 'store'])->name('pengguna.store');
        Route::put('pengguna/{pengguna}', [UserController::class, 'update'])->name('pengguna.update');
        Route::delete('pengguna/{pengguna}', [UserController::class, 'destroy'])->name('pengguna.destroy');

        // Whatsapp Gateway (Baileys) — koneksi QR, simpan sesi, dan uji pesan.
        Route::get('whatsapp-gateway', [WhatsappGatewayController::class, 'index'])->name('whatsapp.index');
        Route::put('whatsapp-gateway', [WhatsappGatewayController::class, 'update'])->name('whatsapp.update');
        Route::get('whatsapp-gateway/qr', [WhatsappGatewayController::class, 'qr'])->name('whatsapp.qr');
        Route::get('whatsapp-gateway/status', [WhatsappGatewayController::class, 'status'])->name('whatsapp.status');
        Route::post('whatsapp-gateway/sesi', [WhatsappGatewayController::class, 'saveSession'])->name('whatsapp.session.save');
        Route::post('whatsapp-gateway/disconnect', [WhatsappGatewayController::class, 'disconnect'])->name('whatsapp.disconnect');
        Route::get('whatsapp-gateway/uji-pesan', [WhatsappGatewayController::class, 'test'])->name('whatsapp.test');
        Route::post('whatsapp-gateway/uji-pesan', [WhatsappGatewayController::class, 'sendTest'])->name('whatsapp.test.send');

        Route::get('pengaturan', [SettingsController::class, 'index'])->name('pengaturan.index');
        Route::put('pengaturan', [SettingsController::class, 'update'])->name('pengaturan.update');
        Route::post('pengaturan/aksi', [SettingsController::class, 'action'])->name('pengaturan.action');
        Route::get('pengaturan/log', [SettingsController::class, 'log'])->name('pengaturan.log');
        Route::delete('pengaturan/log', [SettingsController::class, 'clearLog'])->name('pengaturan.log.clear');
        Route::post('pengaturan/backup', [SettingsController::class, 'backup'])->name('pengaturan.backup');
        Route::get('pengaturan/backup/{filename}/unduh', [SettingsController::class, 'downloadBackup'])
            ->name('pengaturan.backup.download');
        Route::post('pengaturan/import', [SettingsController::class, 'import'])->name('pengaturan.import');
    });

    // Semua pengguna boleh membaca & mencetak surat masuk.
    Route::get('surat-masuk', [IncomingLetterController::class, 'index'])->name('surat-masuk.index');
    Route::get('surat-masuk/{incomingLetter}/cetak', [IncomingLetterController::class, 'print'])->name('surat-masuk.cetak');
    Route::get('surat-masuk/{incomingLetter}/lampiran', [IncomingLetterController::class, 'attachment'])
        ->name('surat-masuk.lampiran');
    Route::get('surat-masuk/{incomingLetter}/lampiran/pratinjau', [IncomingLetterController::class, 'previewAttachment'])
        ->name('surat-masuk.lampiran.pratinjau');

    // Pencatatan surat masuk hanya untuk administrator.
    Route::middleware('surat-masuk.manage')->group(function () {
        Route::post('surat-masuk', [IncomingLetterController::class, 'store'])->name('surat-masuk.store');
        Route::put('surat-masuk/{incomingLetter}', [IncomingLetterController::class, 'update'])->name('surat-masuk.update');
        Route::delete('surat-masuk/{incomingLetter}', [IncomingLetterController::class, 'destroy'])->name('surat-masuk.destroy');

        // Disposisi surat masuk ke bidang (notifikasi WhatsApp + tautan unduh).
        Route::get('surat-masuk/{incomingLetter}/disposisi', [IncomingLetterController::class, 'disposition'])
            ->name('surat-masuk.disposisi');
        Route::post('surat-masuk/{incomingLetter}/disposisi', [IncomingLetterController::class, 'sendDisposition'])
            ->name('surat-masuk.disposisi.kirim');
        Route::delete('surat-masuk/{incomingLetter}/disposisi', [IncomingLetterController::class, 'cancelDisposition'])
            ->name('surat-masuk.disposisi.batal');

        // Lampiran surat diunggah dari popup disposisi (bukan saat mencatat surat).
        Route::post('surat-masuk/{incomingLetter}/lampiran', [IncomingLetterController::class, 'uploadAttachment'])
            ->name('surat-masuk.lampiran.unggah');
        Route::delete('surat-masuk/{incomingLetter}/lampiran', [IncomingLetterController::class, 'removeAttachment'])
            ->name('surat-masuk.lampiran.hapus');
    });

    Route::get('surat-keluar', [OutgoingLetterController::class, 'index'])->name('surat-keluar.index');

    // Permintaan nomor surat keluar dari bidang non-administrator.
    // Administrator menerbitkan nomornya lewat formulir Tambah Surat Keluar.
    Route::post('surat-keluar/permintaan-nomor', [LetterNumberRequestController::class, 'store'])
        ->name('surat-keluar.permintaan.store');
    Route::get('surat-keluar/permintaan-nomor', [LetterNumberRequestController::class, 'mine'])
        ->name('surat-keluar.permintaan.mine');
    Route::put('surat-keluar/permintaan-nomor/{letterNumberRequest}', [LetterNumberRequestController::class, 'update'])
        ->name('surat-keluar.permintaan.update');
    // Pemohon menghapus permintaannya; administrator membatalkannya lewat rute
    // yang sama (permintaan ikut dihapus dari sisi pemohon).
    Route::delete('surat-keluar/permintaan-nomor/{letterNumberRequest}', [LetterNumberRequestController::class, 'destroy'])
        ->name('surat-keluar.permintaan.destroy');
    Route::get('surat-keluar/permintaan-nomor/{letterNumberRequest}/lampiran', [LetterNumberRequestController::class, 'attachment'])
        ->name('surat-keluar.permintaan.lampiran');

    Route::get('surat-tugas', [TaskLetterController::class, 'index'])->name('surat-tugas.index');

    Route::get('sk-kadis', [SkKadisLetterController::class, 'index'])->name('sk-kadis.index');

    // CRUD arsip surat bernomor hanya untuk administrator; pengguna lain
    // hanya dapat melihat daftar (read only).
    Route::middleware('admin')->group(function () {
        Route::post('surat-keluar', [OutgoingLetterController::class, 'store'])->name('surat-keluar.store');
        Route::put('surat-keluar/{outgoingLetter}', [OutgoingLetterController::class, 'update'])->name('surat-keluar.update');
        Route::delete('surat-keluar/{outgoingLetter}', [OutgoingLetterController::class, 'destroy'])->name('surat-keluar.destroy');

        Route::post('surat-tugas', [TaskLetterController::class, 'store'])->name('surat-tugas.store');
        Route::put('surat-tugas/{taskLetter}', [TaskLetterController::class, 'update'])->name('surat-tugas.update');
        Route::delete('surat-tugas/{taskLetter}', [TaskLetterController::class, 'destroy'])->name('surat-tugas.destroy');

        Route::post('sk-kadis', [SkKadisLetterController::class, 'store'])->name('sk-kadis.store');
        Route::put('sk-kadis/{skKadisLetter}', [SkKadisLetterController::class, 'update'])->name('sk-kadis.update');
        Route::delete('sk-kadis/{skKadisLetter}', [SkKadisLetterController::class, 'destroy'])->name('sk-kadis.destroy');
    });

    Route::get('agenda', [AgendaController::class, 'index'])->name('agenda.index');
    // Ketersediaan tempat/kendaraan untuk formulir (cek bentrok sebelum simpan).
    Route::get('agenda/ketersediaan', [AgendaController::class, 'ketersediaan'])->name('agenda.ketersediaan');
    Route::post('agenda', [AgendaController::class, 'store'])->name('agenda.store');
    // Persetujuan peminjaman & penandaan kendaraan kembali (khusus administrator).
    Route::post('agenda/{agenda}/setujui', [AgendaController::class, 'approve'])->name('agenda.approve');
    Route::post('agenda/{agenda}/tolak', [AgendaController::class, 'reject'])->name('agenda.reject');
    Route::post('agenda/{agenda}/kembali', [AgendaController::class, 'markReturned'])->name('agenda.return');
    // Membatalkan konfirmasi pengembalian bila administrator salah menandai.
    Route::post('agenda/{agenda}/batal-kembali', [AgendaController::class, 'cancelReturn'])
        ->name('agenda.return.cancel');
    Route::put('agenda/{agenda}', [AgendaController::class, 'update'])->name('agenda.update');
    Route::delete('agenda/{agenda}', [AgendaController::class, 'destroy'])->name('agenda.destroy');

    // Jadwal kegiatan + notifikasi WhatsApp (langsung & pengingat H-1).
    Route::get('jadwal-kegiatan', [JadwalKegiatanController::class, 'index'])->name('jadwal-kegiatan.index');

    // Pengelolaan jadwal (termasuk pengiriman notifikasi WhatsApp) khusus administrator.
    Route::middleware('admin')->group(function () {
        Route::post('jadwal-kegiatan', [JadwalKegiatanController::class, 'store'])->name('jadwal-kegiatan.store');
        Route::put('jadwal-kegiatan/{jadwal}', [JadwalKegiatanController::class, 'update'])->name('jadwal-kegiatan.update');
        Route::delete('jadwal-kegiatan/{jadwal}', [JadwalKegiatanController::class, 'destroy'])->name('jadwal-kegiatan.destroy');
    });
    Route::get('klasifikasi', [LetterClassificationController::class, 'index'])->name('klasifikasi.index');
    Route::get('kode-wilayah', [KodeWilayahController::class, 'index'])->name('kode-wilayah.index');

    Route::view('laporan', 'modules.placeholder', [
        'title' => 'Laporan',
        'description' => 'Pantau rekapitulasi surat dan agenda dalam bentuk laporan yang siap dicetak.',
        'icon' => 'chart-bar',
        'features' => [
            'Rekap surat bulanan',
            'Ekspor data ke Excel dan PDF',
            'Statistik surat per bagian',
        ],
    ])->name('laporan.index');
});
