<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Rilis aplikasi Android (APK)
    |--------------------------------------------------------------------------
    |
    | Versi dan berkas APK terbaru yang disajikan untuk diunduh dari dashboard
    | serta dipakai endpoint pemeriksaan versi aplikasi Android.
    |
    | Aturan pengembangan: setiap kali ada perubahan pada mobile-app yang
    | menghasilkan build APK baru, naikkan versi (mis. 1.0.6 -> 1.0.7) lalu
    | perbarui nilai di bawah ini, pubspec.yaml, AppConfig, dan skrip build.
    |
    */

    'version' => '1.0.9',

    'version_code' => 10,

    // Versi minimum yang masih diizinkan. Versi lebih rendah akan dipaksa update.
    'min_version_code' => 10,

    'apk_directory' => base_path('mobile-app/releases'),

    'builds' => [
        'android7' => [
            'label' => 'Android 7 (ARMv7 32-bit)',
            'abi' => 'armeabi-v7a',
            'file' => 'agenda-surat-1.0.9-armeabi-v7a.apk',
        ],
        'android8' => [
            'label' => 'Android 8+ (ARM64 64-bit)',
            'abi' => 'arm64-v8a',
            'file' => 'agenda-surat-1.0.9-arm64-v8a.apk',
        ],
    ],

];
