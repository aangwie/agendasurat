# Agenda Surat — Aplikasi Android (Flutter)

Aplikasi Android untuk memantau **surat masuk, arsip surat, agenda, jadwal kegiatan, dan
klasifikasi** dari server Laravel Agenda Surat. Seluruh data dibaca langsung dari API server
(tanpa database lokal), sehingga perubahan pada web langsung terlihat setelah pengguna menarik
layar untuk menyegarkan.

- **Framework:** Flutter (Dart 3.5+) dengan **Material 3**.
- **Tema:** aksen `rose-600` (`#E11D48`) seperti versi web, netral `zinc`, serta aksen
  `#1E3A8A` (surat keluar) dan `#CA8A04` (surat tugas).
- **Autentikasi:** Bearer token dari endpoint `/api/v1/auth/login` (tanpa cookie/CSRF).

## Fitur

| Menu | Kemampuan |
| --- | --- |
| Beranda | Sapaan, tanggal, 4 kartu statistik, aksi cepat, 5 surat masuk terbaru, agenda & jadwal mendatang |
| Surat Masuk | Daftar + pencarian + filter tahun, rincian, **disposisi (kirim/batalkan)**, **unggah/hapus lampiran**, **cetak lembar disposisi**, serta **catat/ubah/hapus** bila akun berhak. Nomor agenda baru terisi otomatis dari nomor terakhir tahun berjalan + 1. Kartu daftar menampilkan badge **tujuan disposisi memakai alias bidang** (mis. SD, SMP, PAUD, PTK) beserta status kirimnya |
| Surat Keluar | Daftar + pencarian + rincian, **tambah/ubah/hapus** sesuai hak akun, serta **request nomor** ke administrator (akun bidang: kirim, pantau, ubah, hapus permintaan sendiri; admin: tanggapi/batalkan) |
| Surat Tugas | Daftar + pencarian + rincian, **tambah/ubah/hapus** sesuai hak akun, serta **request nomor** ke administrator (akun bidang: kirim, pantau, ubah, hapus permintaan sendiri; admin: tanggapi/batalkan) |
| SK Kadis | Daftar + pencarian + rincian, **tambah/ubah/hapus** sesuai hak akun |
| Agenda | Daftar + pencarian, **tambah/ubah**, **hapus khusus administrator** (akun bidang tidak dapat menghapus agenda apa pun, termasuk pengajuannya sendiri), cek pemakaian ruangan/kendaraan pada tanggal tertentu, **pengajuan peminjaman** (akun bidang) + **setujui/tolak** (admin), **tandai kendaraan kembali** beserta tanggal kembali, **batalkan konfirmasi kembali** bila salah tandai, dan balon notifikasi tab untuk semua peran |
| Jadwal Kegiatan | Daftar + pencarian + rincian peserta, **tambah/ubah/hapus** beserta rencana notifikasi WhatsApp |
| Klasifikasi | Telusuri kode arsip Permendagri 83/2022 (Pemda & Kemendagri) |
| Kode Wilayah | Telusuri hierarki Kode Wilayah Kearsipan (Perbup Pacitan 87/2016) |
| Profil | Data akun, profil instansi, alamat server, sinkronkan profil, keluar |
| Menu admin | **Pegawai**, **Pengguna**, dan **Profil Instansi** (termasuk unggah logo) |

Semua daftar mendukung **tarik-untuk-menyegarkan** dan **muat bertahap** (infinite scroll).

### Pemeriksaan versi saat aplikasi dibuka (wajib)

Setiap kali aplikasi dibuka, aplikasi **lebih dulu** memanggil `GET /api/v1/app-version`
sebelum menampilkan halaman masuk/beranda:

- Bila `AppConfig.appVersionCode` **lebih kecil** dari `min_version_code` server, seluruh
  fitur dikunci (tidak ada tindakan yang dapat dilakukan) dan aplikasi menampilkan layar
  **Pembaruan Diperlukan** dengan tautan unduh APK **Android 7 (ARMv7 32-bit)** dan
  **Android 8+ (ARM64 64-bit)**.
- Bila pemeriksaan versi gagal (mis. jaringan), aplikasi menampilkan layar coba lagi dan
  tidak mengizinkan tindakan sampai pemeriksaan berhasil.
- Setelah pengguna memasang APK versi terbaru, pemeriksaan akan lolos dan aplikasi dapat
  digunakan kembali.

> **Catatan paritas dengan web:** seluruh modul operasional (dashboard, surat masuk,
> surat keluar, surat tugas, SK Kadis, agenda, jadwal kegiatan, klasifikasi, kode
> wilayah, profil, pegawai, pengguna, profil instansi) tersedia di Android. Modul
> khusus administrasi server yang tidak ditampilkan di Android adalah **WhatsApp
> Gateway** dan **Pengaturan** (backup/import/log), karena keduanya mengelola server
> dan sebaiknya dijalankan dari web. Menu **Laporan** di web masih berupa halaman
> placeholder, sehingga belum dibuat di Android.

## Struktur folder

```
lib/
├─ main.dart                     # bootstrap: ApiClient, sesi, services
├─ app.dart                      # MaterialApp + pemilihan layar berdasarkan sesi
├─ core/
│  ├─ api/                       # ApiClient (http) + ApiException
│  ├─ config/app_config.dart     # nama aplikasi, alamat server bawaan
│  ├─ state/                     # SessionController, AppServices, AppScope
│  ├─ storage/session_store.dart # token di secure storage, profil di SharedPreferences
│  ├─ theme/                     # AppColors & AppTheme (Material 3)
│  ├─ utils/                     # format tanggal/angka Indonesia, JSON helper
│  └─ widgets/                   # kartu, badge, statistik, pencarian, dsb.
├─ models/                       # model JSON dari API
├─ repositories/                 # pemanggilan endpoint per domain
└─ screens/                      # layar per modul (letters, agenda, jadwal, ...)
```

## Prasyarat

1. **Flutter SDK 3.24+** (Dart 3.5+) — `flutter doctor` harus hijau untuk Android.
2. **Android SDK / emulator** atau perangkat **Android 7 (API 24)+** dengan mode pengembang.
3. Server Laravel Agenda Surat yang dapat diakses dari perangkat.

## 1. Siapkan backend

Di folder proyek Laravel:

```bash
# Tabel api_tokens untuk Bearer token aplikasi Android
php artisan migrate

# Jalankan server agar bisa diakses emulator/perangkat lain di jaringan yang sama
php artisan serve --host=0.0.0.0 --port=8000
```

Opsional: atur `APP_URL` di `.env` ke alamat yang dipakai aplikasi, mis.
`APP_URL=http://192.168.1.10:8000`.

> Tautan lampiran surat memakai **signed URL** 60 menit, sehingga tetap dapat dibuka di
> browser ponsel tanpa header Authorization.

## 2. Jalankan aplikasi

```bash
cd mobile-app

# Opsional: lengkapi berkas platform bila Flutter melaporkan berkas hilang.
# Perintah ini tidak menimpa berkas yang sudah ada kecuali memakai --overwrite.
flutter create . --platforms=android

flutter pub get
flutter run
```

> Gradle wrapper (`android/gradlew`, `gradlew.bat`, dan `gradle-wrapper.jar`) sudah disertakan,
> sehingga `flutter run` dapat langsung dijalankan bila Android SDK sudah terpasang.

### Alamat server

Alamat bawaan: **`https://agendasurat.mufind.net`** (server hosting produksi).
Kolom alamat server **disembunyikan dari halaman masuk** agar pengguna cukup mengisi
email dan kata sandi. Untuk pengujian lokal, alamat diatur saat build/run:

```bash
# Emulator Android (10.0.2.2 = komputer host)
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000

# Perangkat fisik di jaringan lokal
flutter run --dart-define=API_BASE_URL=http://192.168.1.10:8000

# Server produksi
flutter build apk --release --dart-define=API_BASE_URL=https://agendasurat.mufind.net
```

APK hasil build tersimpan di `build/app/outputs/flutter-apk/`. Untuk memangkas ukuran
dan memisahkan per arsitektur, jalankan skrip berikut dari folder `mobile-app`:

```powershell
powershell -ExecutionPolicy Bypass -File tool/build_release.ps1
```

Skrip tersebut membangun tiga APK sekaligus dan menyalinnya ke folder `releases/`:

| Berkas | Arsitektur | Peruntukan |
| --- | --- | --- |
| `agenda-surat-1.0.9-armeabi-v7a.apk` | ARMv7 32-bit | Perangkat Android lama (umumnya Android 7) |
| `agenda-surat-1.0.9-arm64-v8a.apk` | ARM64 64-bit | Perangkat Android modern (umumnya Android 8 ke atas) |
| `agenda-surat-1.0.9-x86_64.apk` | x86_64 | Emulator Android / PC x86_64 |

Perintah manual yang setara:

```bash
flutter build apk --release --split-per-abi --dart-define=API_BASE_URL=https://agendasurat.mufind.net
```

> Build Android memerlukan **JDK 17 atau 21**. Bila Gradle melaporkan
> `Unsupported class file major version`, arahkan Flutter ke JDK tersebut dengan
> `flutter config --jdk-dir="C:\path\ke\jdk-21"`.

### Akun awal

Gunakan akun yang dibuat oleh `DatabaseSeeder`/`BidangUserSeeder` pada proyek
Laravel. Password tidak disimpan di repository; lihat `SEED_ADMIN_PASSWORD`,
`BIDANG_SEED_PASSWORD`, atau password acak pada output console saat seeding.
Akun bidang hanya dapat **membaca** surat masuk.

## 3. Tema Material 3

| Elemen | Warna | Padanan web |
| --- | --- | --- |
| Aksen utama | `#E11D48` | `rose-600` (tombol, FAB, navigasi aktif) |
| Latar aplikasi | `#F4F4F5` | `zinc-100` |
| Permukaan kartu | `#FFFFFF` + border `#E4E4E7` | `.card` web |
| Aksen surat keluar | `#1E3A8A` | `blue-900` |
| Aksen surat tugas | `#CA8A04` | `amber-600` |
| Aksen klasifikasi | `#7C3AED` | `violet-600` |
| Panel masuk | gradien gelap `#1F0712 → #09090B → #0F172A` | panel brand halaman login |

`ThemeData` dibangun dari `ColorScheme.fromSeed(seedColor: rose-600)` lalu disesuaikan
(`app_theme.dart`), sehingga komponen Material 3 (NavigationBar, FilledButton, FilterChip,
InputDecoration) otomatis mengikuti aksen yang sama dengan web.

## 4. Endpoint API yang dipakai

Semua endpoint berada di bawah `/api/v1` dan memerlukan header
`Authorization: Bearer <token>` kecuali login dan lampiran.

| Metode | Endpoint | Keterangan |
| --- | --- | --- |
| POST | `/auth/login` | Terbitkan token (email, password, device_name) |
| GET | `/app-version` | Versi terbaru, `min_version_code`, dan tautan unduhan APK (publik, tanpa token) |
| GET | `/auth/me` | Profil akun + instansi |
| POST | `/auth/logout` | Hapus token aktif |
| GET | `/dashboard` | Statistik, surat terbaru, agenda & jadwal mendatang |
| GET | `/meta` | Pilihan sifat surat, jenis pinjaman, ruangan, kendaraan |
| GET | `/surat-masuk` | Daftar surat masuk (`tahun`, `q`, `page`, `per_page`) |
| GET | `/surat-masuk/{id}` | Rincian + disposisi + tautan lampiran & cetak |
| POST/PUT/DELETE | `/surat-masuk` | Hanya admin & Subbag Umum (kode `408.37.01`) |
| GET | `/surat-masuk/{id}/lampiran` | Berkas lampiran (signed URL, tanpa token) |
| GET | `/surat-masuk/{id}/cetak` | Lembar disposisi siap cetak (signed URL) |
| GET/POST/DELETE | `/surat-masuk/{id}/disposisi` | Data popup, kirim, dan batalkan disposisi |
| POST/DELETE | `/surat-masuk/{id}/lampiran` | Unggah/ganti & hapus lampiran surat |
| GET | `/surat-keluar`, `/surat-tugas`, `/sk-kadis` | Arsip surat bernomor |
| GET | `/surat-keluar/meta`, `/surat-tugas/meta`, `/sk-kadis/meta` | Opsi formulir penomoran |
| POST/PUT/DELETE | `/surat-keluar`, `/surat-tugas`, `/sk-kadis` | Tambah/ubah/hapus surat bernomor |
| GET/POST/PUT/DELETE | `/permintaan-nomor` | Request nomor surat keluar/tugas (`letter_type`), riwayat pemohon, tanggapi/batalkan admin |
| GET | `/agenda` | Daftar agenda (visibilitas mengikuti peran akun) |
| GET | `/agenda/ketersediaan` | Pemakaian ruangan/kendaraan per tanggal |
| POST/PUT/DELETE | `/agenda` | Tambah/ubah/hapus agenda; pengajuan akun bidang tersimpan `pending` |
| POST | `/agenda/{id}/setujui`, `/agenda/{id}/tolak` | Tanggapi pengajuan peminjaman (admin) |
| POST | `/agenda/{id}/kembali` | Tandai kendaraan tersedia + `tanggal_kembali` (admin) |
| GET/POST | `/agenda/notifications`, `/agenda/notifications/seen` | Balon notifikasi tab Agenda & tandai sudah dilihat |
| GET | `/jadwal-kegiatan` | Daftar jadwal + pegawai peserta |
| GET | `/jadwal-kegiatan/meta` | Opsi pegawai peserta & status notifikasi |
| POST/PUT/DELETE | `/jadwal-kegiatan` | Tambah/ubah/hapus jadwal |
| GET | `/klasifikasi` | Klasifikasi surat (`scope`, `q`, `page`) |
| GET | `/kode-wilayah` | Hierarki Kode Wilayah Kearsipan |
| GET | `/profil`, `/profil-instansi` | Profil akun & instansi |
| POST | `/profil-instansi` | Perbarui profil instansi + logo (admin) |
| GET/POST/PUT/DELETE | `/pegawai` | Data pegawai (admin) |
| GET/POST/PUT/DELETE | `/pengguna` | Akun pengguna/bidang (admin) |

## 5. Catatan keamanan & batasan

- Token disimpan sebagai **hash SHA-256** di tabel `api_tokens` dan berlaku **90 hari**;
  logout menghapus token tersebut. Sesi web (cookie + CSRF) tidak terpengaruh.
- Di perangkat, token disimpan di **secure storage** (Android Keystore), bukan lagi
  SharedPreferences sebagai teks biasa. Data non-sensitif tetap memakai SharedPreferences.
- Build **release** hanya mengizinkan **HTTPS** (`usesCleartextTraffic="false"`). HTTP hanya
  diaktifkan untuk build debug/profile agar server pengembangan lokal tetap dapat dipakai.
- Modul **surat keluar, surat tugas, SK Kadis, jadwal kegiatan, pegawai, pengguna, dan
  profil instansi** hanya dapat diubah oleh akun yang berhak; administrator dapat mengelola
  seluruh data, sedangkan pengguna biasa dibatasi pada surat miliknya sendiri.
- Lampiran surat dibuka di browser ponsel melalui tautan bertanda tangan berumur pendek.
- **Hapus agenda hanya untuk administrator**: akun bidang tidak dapat menghapus agenda apa
  pun, baik di Android maupun API Laravel (`403`). Tombol hapus hanya tampil untuk admin.

## 6. Aturan wajib rilis Android (versi & build APK)

Setiap kali ada perubahan di sisi Android (`mobile-app/`) yang menghasilkan build baru,
**wajib** menerapkan aturan ini:

1. **Naikkan versi** — contoh: versi saat ini `1.0.9` (`versionCode 10`) → build berikutnya
   `1.0.10` (`versionCode 11`). Jangan menimpa APK versi lama dengan build baru.
2. Perbarui versi secara sinkron di:
   - `pubspec.yaml` (`version: 1.0.9+10`);
   - `lib/core/config/app_config.dart` (`appVersion` dan `appVersionCode`);
   - `../config/android.php` di proyek Laravel (`version`, `version_code`,
     `min_version_code`, serta nama berkas di `builds`);
   - `tool/build_release.ps1` (nilai bawaan `-Version`).
3. Jalankan `powershell -ExecutionPolicy Bypass -File tool/build_release.ps1` dan pastikan
   APK versi baru tersalin ke `releases/`.
4. Pertahankan pemeriksaan versi di `main.dart`/`app.dart`: aplikasi harus memanggil
   `/api/v1/app-version` saat dibuka dan mengunci semua fitur di layar paksa update bila
   versi terpasang lebih lama dari `min_version_code`.
5. Dashboard web Laravel menampilkan tautan unduhan APK terbaru untuk **Android 7**
   (`armeabi-v7a`) dan **Android 8+** (`arm64-v8a`). Commit perubahan kode, konfigurasi,
   dan APK baru ke repository.

## 7. Pemecahan masalah

| Gejala | Penyebab & solusi |
| --- | --- |
| "Tidak dapat terhubung ke server" | Server hosting tidak berjalan atau jaringan perangkat bermasalah. Untuk pengujian lokal, jalankan build **debug/profile** dengan `--dart-define=API_BASE_URL=http://10.0.2.2:8000` (emulator) atau IP LAN komputer. Build release menolak HTTP dan wajib HTTPS. |
| Respons 401 setelah beberapa lama | Token kedaluwarsa atau dihapus. Masuk kembali. |
| Respons 403 saat mencatat surat masuk | Akun bukan admin/Subbag Umum (`408.37.01`). |
| Lampiran 403/404 | Tautan kedaluwarsa (60 menit) atau berkas tidak ada. Segarkan rincian surat. |
| Gradle gagal menyala | Pastikan `android/gradle/wrapper/gradle-wrapper.jar` ada (sudah disertakan). Bila Flutter melaporkan berkas platform hilang, jalankan `flutter create . --platforms=android` lalu `flutter clean`. |

