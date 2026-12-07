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
| Surat Masuk | Daftar + pencarian + filter tahun, rincian + disposisi, lampiran (buka di browser), **catat/ubah/hapus** bila akun berhak |
| Surat Keluar | Daftar + pencarian + rincian (baca saja) |
| Surat Tugas | Daftar + pencarian + rincian (baca saja) |
| SK Kadis | Daftar + pencarian + rincian (baca saja) |
| Agenda | Daftar + pencarian, **tambah/ubah/hapus**, cek pemakaian ruangan/kendaraan pada tanggal tertentu |
| Jadwal Kegiatan | Daftar + pencarian + rincian pegawai peserta (baca saja) |
| Klasifikasi | Telusuri kode arsip Permendagri 83/2022 (Pemda & Kemendagri) |
| Profil | Data akun, profil instansi, alamat server, sinkronkan profil, keluar |

Semua daftar mendukung **tarik-untuk-menyegarkan** dan **muat bertahap** (infinite scroll).

## Struktur folder

```
lib/
├─ main.dart                     # bootstrap: ApiClient, sesi, services
├─ app.dart                      # MaterialApp + pemilihan layar berdasarkan sesi
├─ core/
│  ├─ api/                       # ApiClient (http) + ApiException
│  ├─ config/app_config.dart     # nama aplikasi, alamat server bawaan
│  ├─ state/                     # SessionController, AppServices, AppScope
│  ├─ storage/session_store.dart # token & profil di SharedPreferences
│  ├─ theme/                     # AppColors & AppTheme (Material 3)
│  ├─ utils/                     # format tanggal/angka Indonesia, JSON helper
│  └─ widgets/                   # kartu, badge, statistik, pencarian, dsb.
├─ models/                       # model JSON dari API
├─ repositories/                 # pemanggilan endpoint per domain
└─ screens/                      # layar per modul (letters, agenda, jadwal, ...)
```

## Prasyarat

1. **Flutter SDK 3.24+** (Dart 3.5+) — `flutter doctor` harus hijau untuk Android.
2. **Android SDK / emulator** atau perangkat Android dengan mode pengembang.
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

Alamat bawaan: `http://10.0.2.2:8000` (khusus **emulator Android**, menunjuk ke komputer host).
Alamat dapat diubah langsung pada kolom **Alamat server** di halaman masuk, atau saat build:

```bash
# Perangkat fisik (ganti dengan IP LAN komputer server)
flutter run --dart-define=API_BASE_URL=http://192.168.1.10:8000

# Server produksi
flutter build apk --release --dart-define=API_BASE_URL=https://agenda.domain.go.id
```

APK hasil build tersimpan di `build/app/outputs/flutter-apk/app-release.apk`.

### Akun demo

| Email | Kata sandi | Peran |
| --- | --- | --- |
| `admin@agendasurat.test` | `password` | Administrator (bisa mencatat surat masuk) |

Akun bidang lain hanya dapat **membaca** surat masuk. Data akun mengikuti `DatabaseSeeder`
dan `BidangUserSeeder` pada proyek Laravel.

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
| GET | `/auth/me` | Profil akun + instansi |
| POST | `/auth/logout` | Hapus token aktif |
| GET | `/dashboard` | Statistik, surat terbaru, agenda & jadwal mendatang |
| GET | `/meta` | Pilihan sifat surat, jenis pinjaman, ruangan, kendaraan |
| GET | `/surat-masuk` | Daftar surat masuk (`tahun`, `q`, `page`, `per_page`) |
| GET | `/surat-masuk/{id}` | Rincian + disposisi + tautan lampiran |
| POST/PUT/DELETE | `/surat-masuk` | Hanya admin & Subbag Umum (kode `408.37.01`) |
| GET | `/surat-masuk/{id}/lampiran` | Berkas lampiran (signed URL, tanpa token) |
| GET | `/surat-keluar`, `/surat-tugas`, `/sk-kadis` | Arsip surat bernomor (baca) |
| GET | `/agenda` | Daftar agenda |
| GET | `/agenda/ketersediaan` | Pemakaian ruangan/kendaraan per tanggal |
| POST/PUT/DELETE | `/agenda` | Tambah/ubah/hapus agenda |
| GET | `/jadwal-kegiatan` | Daftar jadwal + pegawai peserta |
| GET | `/klasifikasi` | Klasifikasi surat (`scope`, `q`, `page`) |
| GET | `/profil`, `/profil-instansi` | Profil akun & instansi |

## 5. Catatan keamanan & batasan

- Token disimpan sebagai **hash SHA-256** di tabel `api_tokens` dan berlaku **90 hari**;
  logout menghapus token tersebut. Sesi web (cookie + CSRF) tidak terpengaruh.
- `android:usesCleartextTraffic="true"` disediakan agar server pengembangan `http://` dapat
  diakses. Untuk produksi gunakan **HTTPS** dan hapus atribut tersebut.
- Modul **surat keluar, surat tugas, SK Kadis, dan jadwal kegiatan** bersifat baca saja di
  aplikasi; pencatatannya dilakukan melalui web (termasuk notifikasi WhatsApp).
- Lampiran surat dibuka di browser ponsel melalui tautan bertanda tangan berumur pendek.

## 6. Pemecahan masalah

| Gejala | Penyebab & solusi |
| --- | --- |
| "Tidak dapat terhubung ke server" | Alamat server salah / server tidak berjalan. Emulator memakai `10.0.2.2`, perangkat fisik memakai IP LAN. Jalankan `php artisan serve --host=0.0.0.0`. |
| Respons 401 setelah beberapa lama | Token kedaluwarsa atau dihapus. Masuk kembali. |
| Respons 403 saat mencatat surat masuk | Akun bukan admin/Subbag Umum (`408.37.01`). |
| Lampiran 403/404 | Tautan kedaluwarsa (60 menit) atau berkas tidak ada. Segarkan rincian surat. |
| Gradle gagal menyala | Pastikan `android/gradle/wrapper/gradle-wrapper.jar` ada (sudah disertakan). Bila Flutter melaporkan berkas platform hilang, jalankan `flutter create . --platforms=android` lalu `flutter clean`. |

