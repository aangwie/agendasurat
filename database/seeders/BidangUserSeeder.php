<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class BidangUserSeeder extends Seeder
{
    /**
     * Password lama yang sebelumnya dipakai bersama oleh seluruh akun bidang.
     *
     * Nilai ini hanya dipakai untuk mendeteksi akun lama agar password-nya
     * dapat diganti otomatis; password baru tidak pernah memakai nilai ini.
     */
    private const LEGACY_PASSWORD = '@Dewisartika17';

    /**
     * Daftar bidang/subbagian beserta kode register-nya.
     *
     * Suffix email diambil dari 2 digit terakhir kode register,
     * contoh: 408.37.06 -> ptk.06@dindikpct.go.id
     *
     * @var list<array{code: string, slug: string, name: string, alias: string}>
     */
    public const BIDANG = [
        ['code' => '408.37.01', 'slug' => 'umum', 'name' => 'Subbagian Umum dan Kepegawaian / Tata Usaha', 'alias' => 'UMUM'],
        ['code' => '408.37.02', 'slug' => 'sekretariat', 'name' => 'Sekretariat (Subbag Keuangan & Aset / Subbag Program & Perencanaan)', 'alias' => 'SEKRETARIAT'],
        ['code' => '408.37.03', 'slug' => 'sd', 'name' => 'Bidang Pembinaan Sekolah Dasar (SD)', 'alias' => 'SD'],
        ['code' => '408.37.04', 'slug' => 'smp', 'name' => 'Bidang Pembinaan Sekolah Menengah Pertama (SMP)', 'alias' => 'SMP'],
        ['code' => '408.37.05', 'slug' => 'paud', 'name' => 'Bidang Pembinaan PAUD dan PNF', 'alias' => 'PAUD'],
        ['code' => '408.37.06', 'slug' => 'ptk', 'name' => 'Bidang Pendidik dan Tenaga Kependidikan (PTK)', 'alias' => 'PTK'],
    ];

    /**
     * Domain email instansi.
     */
    public const DOMAIN = 'dindikpct.go.id';

    /**
     * Seed akun untuk setiap bidang/subbagian.
     *
     * Non-destruktif: memakai firstOrNew sehingga data pengguna lain tidak
     * dihapus. Password hanya diisi untuk akun baru atau akun yang masih
     * memakai password lama bersama; password yang sudah diubah pengguna
     * tidak ditimpa.
     */
    public function run(): void
    {
        $password = (string) config('seeding.bidang_password');
        $generated = [];
        $created = 0;
        $updated = 0;

        foreach (self::BIDANG as $bidang) {
            $suffix = Str::afterLast($bidang['code'], '.');
            $email = $bidang['slug'].'.'.$suffix.'@'.self::DOMAIN;

            $user = User::query()->firstOrNew(['email' => $email]);
            $isNew = ! $user->exists;
            $usesLegacyPassword = $user->exists && Hash::check(self::LEGACY_PASSWORD, (string) $user->password);

            $user->fill([
                'name' => $bidang['name'],
                'kode_bidang' => $bidang['code'],
                'email_verified_at' => $user->email_verified_at ?? now(),
                'is_admin' => false,
            ]);

            if ($isNew || $usesLegacyPassword) {
                $plain = $password !== '' ? $password : Str::password(32);
                $user->password = Hash::make($plain);

                if ($password === '') {
                    $generated[$email] = $plain;
                }
            }

            // Alias hanya diisi saat akun dibuat atau bila masih kosong, agar
            // perubahan manual dari menu Pengguna tidak tertimpa.
            if (blank($user->alias)) {
                $user->alias = $bidang['alias'];
            }

            $user->save();

            $isNew ? $created++ : $updated++;
        }

        if ($generated !== []) {
            $this->command?->warn('Password sementara akun bidang (simpan dan ganti setelah login pertama):');

            foreach ($generated as $email => $plain) {
                $this->command?->line("  - {$email}: {$plain}");
            }
        }

        $this->command?->info(sprintf(
            'Akun bidang: %d dibuat, %d diperbarui.',
            $created,
            $updated,
        ));

        foreach (self::BIDANG as $bidang) {
            $suffix = Str::afterLast($bidang['code'], '.');
            $this->command?->line('  - '.$bidang['slug'].'.'.$suffix.'@'.self::DOMAIN.'  ('.$bidang['code'].')');
        }
    }
}
