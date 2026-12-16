<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Akun Awal (Seeder)
    |--------------------------------------------------------------------------
    |
    | Password akun awal tidak lagi ditulis di repository. Isi variabel
    | lingkungan di bawah ini sebelum menjalankan seeder. Bila dikosongkan,
    | seeder akan membuat password acak dan menampilkannya sekali di console.
    | Ganti password tersebut setelah login pertama.
    |
    */

    'admin_email' => env('SEED_ADMIN_EMAIL', 'admin@agendasurat.test'),

    'admin_password' => env('SEED_ADMIN_PASSWORD'),

    'bidang_password' => env('BIDANG_SEED_PASSWORD'),

];
