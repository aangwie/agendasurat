<?php

use App\Http\Controllers\Api\AgendaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClassificationController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\IncomingLetterController;
use App\Http\Controllers\Api\JadwalKegiatanController;
use App\Http\Controllers\Api\MetaController;
use App\Http\Controllers\Api\OutgoingLetterController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SkKadisLetterController;
use App\Http\Controllers\Api\TaskLetterController;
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

    // Lampiran surat dibuka dari browser ponsel, jadi memakai tautan bertanda
    // tangan berumur pendek (tanpa header Authorization).
    Route::get('surat-masuk/{incomingLetter}/lampiran', [IncomingLetterController::class, 'attachment'])
        ->middleware('signed:relative')
        ->name('api.surat-masuk.lampiran');

    Route::middleware('api.token')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me'])->name('api.auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');

        Route::get('meta', MetaController::class)->name('api.meta');
        Route::get('dashboard', DashboardController::class)->name('api.dashboard');

        Route::get('profil', [ProfileController::class, 'show'])->name('api.profil');
        Route::get('profil-instansi', [ProfileController::class, 'institution'])->name('api.profil-instansi');

        // Surat masuk: semua pengguna dapat membaca, pencatatan dibatasi
        // middleware `surat-masuk.manage` (sama seperti versi web).
        Route::get('surat-masuk', [IncomingLetterController::class, 'index'])->name('api.surat-masuk.index');
        Route::get('surat-masuk/{incomingLetter}', [IncomingLetterController::class, 'show'])->name('api.surat-masuk.show');
        Route::middleware('surat-masuk.manage')->group(function () {
            Route::post('surat-masuk', [IncomingLetterController::class, 'store'])->name('api.surat-masuk.store');
            Route::put('surat-masuk/{incomingLetter}', [IncomingLetterController::class, 'update'])->name('api.surat-masuk.update');
            Route::delete('surat-masuk/{incomingLetter}', [IncomingLetterController::class, 'destroy'])->name('api.surat-masuk.destroy');
        });

        // Arsip surat bernomor (baca saja dari aplikasi mobile).
        Route::get('surat-keluar', [OutgoingLetterController::class, 'index'])->name('api.surat-keluar.index');
        Route::get('surat-keluar/{outgoingLetter}', [OutgoingLetterController::class, 'show'])->name('api.surat-keluar.show');

        Route::get('surat-tugas', [TaskLetterController::class, 'index'])->name('api.surat-tugas.index');
        Route::get('surat-tugas/{taskLetter}', [TaskLetterController::class, 'show'])->name('api.surat-tugas.show');

        Route::get('sk-kadis', [SkKadisLetterController::class, 'index'])->name('api.sk-kadis.index');
        Route::get('sk-kadis/{skKadisLetter}', [SkKadisLetterController::class, 'show'])->name('api.sk-kadis.show');

        // Agenda kegiatan & peminjaman ruangan/kendaraan (baca & tulis).
        Route::get('agenda', [AgendaController::class, 'index'])->name('api.agenda.index');
        Route::get('agenda/ketersediaan', [AgendaController::class, 'ketersediaan'])->name('api.agenda.ketersediaan');
        Route::post('agenda', [AgendaController::class, 'store'])->name('api.agenda.store');
        Route::get('agenda/{agenda}', [AgendaController::class, 'show'])->name('api.agenda.show');
        Route::put('agenda/{agenda}', [AgendaController::class, 'update'])->name('api.agenda.update');
        Route::delete('agenda/{agenda}', [AgendaController::class, 'destroy'])->name('api.agenda.destroy');

        Route::get('jadwal-kegiatan', [JadwalKegiatanController::class, 'index'])->name('api.jadwal.index');
        Route::get('jadwal-kegiatan/{jadwal}', [JadwalKegiatanController::class, 'show'])->name('api.jadwal.show');

        Route::get('klasifikasi', [ClassificationController::class, 'index'])->name('api.klasifikasi.index');
    });
});
