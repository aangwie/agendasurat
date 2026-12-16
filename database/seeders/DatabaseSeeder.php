<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->seedAdministrator();

        $this->call(LetterClassificationSeeder::class);
        $this->call(KodeWilayahSeeder::class);
        $this->call(BidangUserSeeder::class);
    }

    /**
     * Buat akun administrator tanpa password default yang diketahui publik.
     *
     * Password hanya diisi untuk akun baru atau akun yang masih memakai
     * password lama "password". Akun yang sudah memiliki password sendiri
     * tidak diubah agar seeder aman dijalankan ulang.
     */
    private function seedAdministrator(): void
    {
        $email = mb_strtolower(trim((string) config('seeding.admin_email')));
        $password = (string) config('seeding.admin_password');

        if ($email === '') {
            $this->command?->warn('SEED_ADMIN_EMAIL kosong; akun administrator tidak dibuat.');

            return;
        }

        $admin = User::query()->firstOrNew(['email' => $email]);
        $isNew = ! $admin->exists;
        $usesLegacyPassword = $admin->exists && Hash::check('password', (string) $admin->password);

        if (! $isNew && ! $usesLegacyPassword) {
            return;
        }

        if ($password === '') {
            $password = Str::password(32);

            $this->command?->warn("Password administrator sementara untuk {$email}: {$password}");
            $this->command?->warn('Simpan password tersebut dan ganti setelah login pertama.');
        }

        $admin->fill([
            'name' => $admin->name ?: 'Administrator',
            'password' => Hash::make($password),
            'email_verified_at' => $admin->email_verified_at ?? now(),
            'is_admin' => true,
        ]);

        $admin->save();
    }
}
