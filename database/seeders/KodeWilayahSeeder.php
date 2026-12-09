<?php

namespace Database\Seeders;

use App\Models\KodeWilayah;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class KodeWilayahSeeder extends Seeder
{
    /**
     * Seed the Kode Wilayah Kearsipan hierarchy from Lampiran Perbup Pacitan
     * Nomor 87 Tahun 2016.
     */
    public function run(): void
    {
        $path = database_path('seeders/data/kode-wilayah.json');

        if (! is_file($path)) {
            $this->command?->warn('Berkas kode-wilayah.json tidak ditemukan, seeder dilewati.');

            return;
        }

        $rows = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($rows) {
            $now = now();
            $ids = [];

            foreach ([1, 2, 3, 4, 5] as $level) {
                $batch = [];

                foreach ($rows as $row) {
                    if ($row['level'] !== $level) {
                        continue;
                    }

                    $parentId = $row['parent'] !== null
                        ? ($ids[$row['parent']] ?? null)
                        : null;

                    $batch[] = [
                        'code' => $row['code'],
                        'name' => $row['name'],
                        'parent_id' => $parentId,
                        'level' => $level,
                        'sort_order' => $row['order'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                // Non-destruktif: perbarui baris yang sudah ada, tambahkan yang baru.
                // Tidak ada data yang dihapus.
                foreach (array_chunk($batch, 500) as $chunk) {
                    DB::table('kode_wilayah')->upsert(
                        $chunk,
                        ['code'],
                        ['name', 'parent_id', 'level', 'sort_order', 'updated_at'],
                    );
                }

                // Petakan ulang kode -> id agar level berikutnya dapat menemukan induknya.
                DB::table('kode_wilayah')
                    ->select(['id', 'code'])
                    ->orderBy('id')
                    ->get()
                    ->each(function ($record) use (&$ids) {
                        $ids[$record->code] = $record->id;
                    });
            }
        });

        $this->command?->info('Kode wilayah: '.KodeWilayah::query()->count().' baris dimuat.');
    }
}
