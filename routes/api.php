<?php

use App\Http\Controllers\AndroidReleaseController;
use App\Http\Controllers\Api\AgendaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClassificationController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\IncomingLetterController;
use App\Http\Controllers\Api\JadwalKegiatanController;
use App\Http\Controllers\Api\KodeWilayahController;
use App\Http\Controllers\Api\LetterNumberRequestController;
use App\Http\Controllers\Api\MetaController;
use App\Http\Controllers\Api\OutgoingLetterController;
use App\Http\Controllers\Api\PegawaiController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SkKadisLetterController;
use App\Http\Controllers\Api\TaskLetterController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API aplikasi Android (mobile-app)
|--------------------------------------------------------------------------
| Semua data yang tampil di aplikasi Android diambil langsung dari server
| Laravel ini (tanpa database lokal), sehingga perubahan pada web langsung
| terlihat setelah pengguna menarik layar untuk menyegarkan.
|
| Autentikasi memakai Bearer token (lihat App\Http\Middleware\AuthenticateApiToken)
| karena aplikasi mobile tidak memakai sesi browser maupun token CSRF.
*/

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('api.auth.login');

    // Pemeriksaan versi aplikasi Android (publik, tanpa token) agar aplikasi
    // dapat memaksa pembaruan sebelum pengguna melakukan tindakan apa pun.
    Route::get('app-version', [AndroidReleaseController::class, 'version'])
        ->name('api.app-version');

    // Lampiran & lembar disposisi dibuka dari browser ponsel, jadi memakai
    // tautan bertanda tangan berumur pendek (tanpa header Authorization).
    Route::get('surat-masuk/{incomingLetter}/lampiran', [IncomingLetterController::class, 'attachment'])
        ->middleware('signed:relative')
        ->name('api.surat-masuk.lampiran');

    Route::get('surat-masuk/{incomingLetter}/cetak', [IncomingLetterController::class, 'print'])
        ->middleware('signed:relative')
        ->name('api.surat-masuk.cetak');

    // Lampiran permintaan nomor surat dibuka dari browser ponsel (tautan
    // bertanda tangan berumur pendek, tanpa header Authorization).
    Route::get('permintaan-nomor/{letterNumberRequest}/lampiran', [LetterNumberRequestController::class, 'attachment'])
        ->middleware('signed:relative')
        ->name('api.permintaan-nomor.lampiran');

    Route::middleware('api.token')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me'])->name('api.auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');

        Route::get('meta', MetaController::class)->name('api.meta');
        Route::get('dashboard', DashboardController::class)->name('api.dashboard');

        Route::get('profil', [ProfileController::class, 'show'])->name('api.profil');
        Route::get('profil-instansi', [ProfileController::class, 'institution'])->name('api.profil-instansi');

        // Surat masuk: semua pengguna dapat membaca, pencatatan & disposisi
        // dibatasi middleware `surat-masuk.manage` (sama seperti versi web).
        Route::get('surat-masuk', [IncomingLetterController::class, 'index'])->name('api.surat-masuk.index');
        Route::get('surat-masuk/{incomingLetter}', [IncomingLetterController::class, 'show'])->name('api.surat-masuk.show');
        Route::middleware('surat-masuk.manage')->group(function () {
            Route::post('surat-masuk', [IncomingLetterController::class, 'store'])->name('api.surat-masuk.store');
            Route::put('surat-masuk/{incomingLetter}', [IncomingLetterController::class, 'update'])->name('api.surat-masuk.update');
            Route::delete('surat-masuk/{incomingLetter}', [IncomingLetterController::class, 'destroy'])->name('api.surat-masuk.destroy');

            Route::get('surat-masuk/{incomingLetter}/disposisi', [IncomingLetterController::class, 'disposition'])
                ->name('api.surat-masuk.disposisi');
            Route::post('surat-masuk/{incomingLetter}/disposisi', [IncomingLetterController::class, 'sendDisposition'])
                ->name('api.surat-masuk.disposisi.kirim');
            Route::delete('surat-masuk/{incomingLetter}/disposisi', [IncomingLetterController::class, 'cancelDisposition'])
                ->name('api.surat-masuk.disposisi.batal');

            Route::post('surat-masuk/{incomingLetter}/lampiran', [IncomingLetterController::class, 'uploadAttachment'])
                ->name('api.surat-masuk.lampiran.unggah');
            Route::delete('surat-masuk/{incomingLetter}/lampiran', [IncomingLetterController::class, 'removeAttachment'])
                ->name('api.surat-masuk.lampiran.hapus');
        });

        // Arsip surat bernomor: daftar & rincian dapat dibaca semua pengguna,
        // sedangkan CRUD hanya untuk administrator.
        Route::get('surat-keluar/meta', [OutgoingLetterController::class, 'meta'])->name('api.surat-keluar.meta');
        Route::get('surat-keluar', [OutgoingLetterController::class, 'index'])->name('api.surat-keluar.index');
        Route::get('surat-keluar/{outgoingLetter}', [OutgoingLetterController::class, 'show'])->name('api.surat-keluar.show');

        Route::get('surat-tugas/meta', [TaskLetterController::class, 'meta'])->name('api.surat-tugas.meta');
        Route::get('surat-tugas', [TaskLetterController::class, 'index'])->name('api.surat-tugas.index');
        Route::get('surat-tugas/{taskLetter}', [TaskLetterController::class, 'show'])->name('api.surat-tugas.show');

        // Permintaan nomor surat keluar & surat tugas dari akun bidang.
        Route::get('permintaan-nomor', [LetterNumberRequestController::class, 'index'])
            ->name('api.permintaan-nomor.index');
        Route::post('permintaan-nomor', [LetterNumberRequestController::class, 'store'])
            ->name('api.permintaan-nomor.store');
        Route::put('permintaan-nomor/{letterNumberRequest}', [LetterNumberRequestController::class, 'update'])
            ->name('api.permintaan-nomor.update');
        Route::delete('permintaan-nomor/{letterNumberRequest}', [LetterNumberRequestController::class, 'destroy'])
            ->name('api.permintaan-nomor.destroy');

        Route::get('sk-kadis/meta', [SkKadisLetterController::class, 'meta'])->name('api.sk-kadis.meta');
        Route::get('sk-kadis', [SkKadisLetterController::class, 'index'])->name('api.sk-kadis.index');
        Route::get('sk-kadis/{skKadisLetter}', [SkKadisLetterController::class, 'show'])->name('api.sk-kadis.show');

        // CRUD arsip surat bernomor hanya untuk administrator.
        Route::middleware('admin')->group(function () {
            Route::post('surat-keluar', [OutgoingLetterController::class, 'store'])->name('api.surat-keluar.store');
            Route::put('surat-keluar/{outgoingLetter}', [OutgoingLetterController::class, 'update'])->name('api.surat-keluar.update');
            Route::delete('surat-keluar/{outgoingLetter}', [OutgoingLetterController::class, 'destroy'])->name('api.surat-keluar.destroy');

            Route::post('surat-tugas', [TaskLetterController::class, 'store'])->name('api.surat-tugas.store');
            Route::put('surat-tugas/{taskLetter}', [TaskLetterController::class, 'update'])->name('api.surat-tugas.update');
            Route::delete('surat-tugas/{taskLetter}', [TaskLetterController::class, 'destroy'])->name('api.surat-tugas.destroy');

            Route::post('sk-kadis', [SkKadisLetterController::class, 'store'])->name('api.sk-kadis.store');
            Route::put('sk-kadis/{skKadisLetter}', [SkKadisLetterController::class, 'update'])->name('api.sk-kadis.update');
            Route::delete('sk-kadis/{skKadisLetter}', [SkKadisLetterController::class, 'destroy'])->name('api.sk-kadis.destroy');
        });

        // Agenda kegiatan & peminjaman ruangan/kendaraan.
        Route::get('agenda/notifications', [AgendaController::class, 'notifications'])->name('api.agenda.notifications');
        Route::post('agenda/notifications/seen', [AgendaController::class, 'markNotificationsSeen'])
            ->name('api.agenda.notifications.seen');
        Route::get('agenda', [AgendaController::class, 'index'])->name('api.agenda.index');
        Route::get('agenda/ketersediaan', [AgendaController::class, 'ketersediaan'])->name('api.agenda.ketersediaan');
        Route::post('agenda', [AgendaController::class, 'store'])->name('api.agenda.store');
        Route::post('agenda/{agenda}/setujui', [AgendaController::class, 'approve'])->name('api.agenda.approve');
        Route::post('agenda/{agenda}/tolak', [AgendaController::class, 'reject'])->name('api.agenda.reject');
        Route::post('agenda/{agenda}/kembali', [AgendaController::class, 'markReturned'])->name('api.agenda.return');
        Route::post('agenda/{agenda}/batal-kembali', [AgendaController::class, 'cancelReturn'])
            ->name('api.agenda.return.cancel');
        Route::get('agenda/{agenda}', [AgendaController::class, 'show'])->name('api.agenda.show');
        Route::put('agenda/{agenda}', [AgendaController::class, 'update'])->name('api.agenda.update');
        Route::delete('agenda/{agenda}', [AgendaController::class, 'destroy'])->name('api.agenda.destroy');

        // Jadwal kegiatan + notifikasi WhatsApp.
        Route::get('jadwal-kegiatan', [JadwalKegiatanController::class, 'index'])->name('api.jadwal.index');

        // Opsi pegawai & pengelolaan jadwal khusus administrator.
        Route::middleware('admin')->group(function () {
            Route::get('jadwal-kegiatan/meta', [JadwalKegiatanController::class, 'meta'])->name('api.jadwal.meta');
            Route::post('jadwal-kegiatan', [JadwalKegiatanController::class, 'store'])->name('api.jadwal.store');
            Route::put('jadwal-kegiatan/{jadwal}', [JadwalKegiatanController::class, 'update'])->name('api.jadwal.update');
            Route::delete('jadwal-kegiatan/{jadwal}', [JadwalKegiatanController::class, 'destroy'])->name('api.jadwal.destroy');
        });

        Route::get('jadwal-kegiatan/{jadwal}', [JadwalKegiatanController::class, 'show'])
            ->whereNumber('jadwal')
            ->name('api.jadwal.show');

        Route::get('klasifikasi', [ClassificationController::class, 'index'])->name('api.klasifikasi.index');
        Route::get('kode-wilayah', [KodeWilayahController::class, 'index'])->name('api.kode-wilayah.index');

        // Menu khusus administrator.
        Route::middleware('admin')->group(function () {
            Route::post('profil-instansi', [ProfileController::class, 'updateInstitution'])
                ->name('api.profil-instansi.update');

            Route::get('pegawai/meta', [PegawaiController::class, 'meta'])->name('api.pegawai.meta');
            Route::get('pegawai', [PegawaiController::class, 'index'])->name('api.pegawai.index');
            Route::post('pegawai', [PegawaiController::class, 'store'])->name('api.pegawai.store');
            Route::put('pegawai/{pegawai}', [PegawaiController::class, 'update'])->name('api.pegawai.update');
            Route::delete('pegawai/{pegawai}', [PegawaiController::class, 'destroy'])->name('api.pegawai.destroy');

            Route::get('pengguna', [UserController::class, 'index'])->name('api.pengguna.index');
            Route::post('pengguna', [UserController::class, 'store'])->name('api.pengguna.store');
            Route::put('pengguna/{pengguna}', [UserController::class, 'update'])->name('api.pengguna.update');
            Route::delete('pengguna/{pengguna}', [UserController::class, 'destroy'])->name('api.pengguna.destroy');
        });
    });
});
