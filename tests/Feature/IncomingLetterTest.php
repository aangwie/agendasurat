<?php

namespace Tests\Feature;

use App\Models\IncomingLetter;
use App\Models\InstitutionProfile;
use App\Models\User;
use Database\Seeders\IncomingLetterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IncomingLetterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'agenda_number' => '1600',
            'received_date' => now()->subDay()->format('Y-m-d'),
            'letter_date' => now()->subDays(3)->format('Y-m-d'),
            'letter_number' => '005/123/DISKOMINFO/2026',
            'sender' => 'Dinas Pendidikan Provinsi',
            'subject' => 'Undangan Rapat Koordinasi Tata Usaha',
            'sifat' => ['segera'],
        ], $overrides);
    }

    /**
     * Akun administrator yang boleh mencatat surat masuk.
     *
     * Sejak pembatasan akses, hanya administrator yang dapat CRUD surat masuk;
     * akun bidang lain (termasuk Subbagian Umum dan Kepegawaian) hanya membaca.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function manager(array $attributes = []): User
    {
        return User::factory()->admin()->create(array_merge([
            'name' => 'Subbagian Umum dan Kepegawaian / Tata Usaha',
            'kode_bidang' => IncomingLetter::MANAGER_KODE_BIDANG,
        ], $attributes));
    }

    /**
     * Akun bidang lain yang hanya boleh membaca surat masuk.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function reader(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Bidang Pembinaan Sekolah Dasar (SD)',
            'kode_bidang' => '408.37.03',
        ], $attributes));
    }

    public function test_guests_are_redirected_to_the_login_screen(): void
    {
        $this->get('/surat-masuk')->assertRedirect(route('login'));
        $this->post('/surat-masuk', $this->payload())->assertRedirect(route('login'));
    }

    public function test_the_datatable_is_rendered_with_all_columns_and_actions(): void
    {
        IncomingLetter::create($this->payload());

        $this->actingAs($this->manager())
            ->get('/surat-masuk')
            ->assertOk()
            ->assertSee('Nomor Agenda')
            ->assertSee('Tanggal Diterima')
            ->assertSee('Tanggal Surat')
            ->assertSee('Nomor Surat')
            ->assertSee('Asal Surat')
            ->assertSee('Perihal')
            ->assertSee('1600')
            ->assertSee('data-table-search', escape: false)
            ->assertSee('data-table-per-page', escape: false)
            ->assertSee('10 data')
            ->assertSee('data-letter-edit', escape: false)
            ->assertSee('data-confirm-delete', escape: false)
            ->assertSee('data-letter-modal', escape: false)
            ->assertSee('/cetak', escape: false);
    }

    public function test_an_incoming_letter_can_be_stored(): void
    {
        $this->actingAs($this->manager())
            ->post('/surat-masuk', $this->payload())
            ->assertRedirect(route('surat-masuk.index', ['tahun' => now()->year]))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('incoming_letters', [
            'agenda_number' => '1600',
            'letter_number' => '005/123/DISKOMINFO/2026',
            'sender' => 'Dinas Pendidikan Provinsi',
            'year' => now()->year,
        ]);

        $this->assertSame(
            now()->subDays(3)->format('Y-m-d'),
            IncomingLetter::query()->first()->letter_date?->format('Y-m-d'),
        );

        $this->assertSame(['segera'], IncomingLetter::query()->first()->sifat);
    }

    public function test_sifat_supports_multiple_checkboxes_and_can_be_cleared(): void
    {
        $user = $this->manager();

        $this->actingAs($user)->post('/surat-masuk', $this->payload([
            'sifat' => ['segera', 'rahasia'],
        ]));

        $letter = IncomingLetter::query()->first();

        $this->assertSame(['segera', 'rahasia'], $letter->sifat);
        $this->assertSame(['Segera/Penting', 'Rahasia'], $letter->sifatLabels());

        // Seluruh centang dilepas saat update -> sifat harus ikut terhapus.
        $this->actingAs($user)->put("/surat-masuk/{$letter->id}", $this->payload(['sifat' => []]));

        $this->assertSame([], $letter->fresh()->sifat);
    }

    public function test_sifat_must_use_the_available_options(): void
    {
        $this->actingAs($this->manager())
            ->post('/surat-masuk', $this->payload(['sifat' => ['biasa']]))
            ->assertSessionHasErrors('sifat.0');
    }

    public function test_the_sifat_badges_and_printed_label_are_shown(): void
    {
        $letter = IncomingLetter::create($this->payload(['sifat' => ['segera', 'terbuka']]));

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/surat-masuk')
            ->assertOk()
            ->assertSee('Sifat')
            ->assertSee('Segera/Penting')
            ->assertSee('Terbuka');

        $this->actingAs($user)
            ->get("/surat-masuk/{$letter->id}/cetak")
            ->assertOk()
            ->assertSee('Sifat')
            ->assertSee('Segera/Penting')
            ->assertSee('Terbuka')
            ->assertSee('data-sifat="segera"', escape: false)
            ->assertSee('data-checked="true"', escape: false)
            ->assertSee('data-sifat="rahasia"', escape: false);
    }

    public function test_the_form_fields_follow_the_requested_order(): void
    {
        $content = $this->actingAs($this->manager())
            ->get('/surat-masuk')
            ->assertOk()
            ->getContent();

        // Ambil hanya bagian formulir (modal) agar tidak tertukar dengan header tabel.
        $formStart = strpos($content, 'data-letter-form');
        $this->assertNotFalse($formStart);

        $form = substr($content, $formStart, strpos($content, '</form>', $formStart) - $formStart);

        $positions = [];

        foreach (['Tanggal Surat', 'Nomor Surat', 'Asal Surat', 'Perihal', 'Sifat Surat', 'Tanggal Diterima', 'Nomor Agenda'] as $label) {
            $matched = preg_match('/>\s*'.preg_quote($label, '/').'\s*</', $form, $match, PREG_OFFSET_CAPTURE);

            $this->assertSame(1, $matched, "Label {$label} tidak ditemukan pada formulir.");
            $positions[$label] = $match[0][1];
        }

        $this->assertSame(
            array_keys($positions),
            collect($positions)->sort()->keys()->all(),
            'Urutan field formulir tidak sesuai permintaan.',
        );

        // Ketiga pilihan sifat tersedia sebagai checkbox.
        $this->assertStringContainsString('name="sifat[]" value="segera"', $form);
        $this->assertStringContainsString('name="sifat[]" value="terbuka"', $form);
        $this->assertStringContainsString('name="sifat[]" value="rahasia"', $form);
    }

    public function test_storing_requires_all_fields(): void
    {
        $this->actingAs($this->manager())
            ->post('/surat-masuk', [])
            ->assertSessionHasErrors([
                'agenda_number',
                'received_date',
                'letter_date',
                'letter_number',
                'sender',
                'subject',
            ])
            ->assertSessionHas('open_form', 'create');
    }

    public function test_the_letter_date_is_required(): void
    {
        $this->actingAs($this->manager())
            ->post('/surat-masuk', $this->payload(['letter_date' => '']))
            ->assertSessionHasErrors('letter_date');
    }

    public function test_the_letter_date_may_be_in_the_future(): void
    {
        $futureDate = now()->addWeek()->format('Y-m-d');

        $this->actingAs($this->manager())
            ->post('/surat-masuk', $this->payload(['letter_date' => $futureDate]))
            ->assertRedirect(route('surat-masuk.index', ['tahun' => now()->year]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('incoming_letters', [
            'agenda_number' => '1600',
            'letter_date' => $futureDate.' 00:00:00',
        ]);
    }

    public function test_the_letter_date_is_shown_in_indonesian_format(): void
    {
        IncomingLetter::create($this->payload([
            'received_date' => '2026-08-14',
            'letter_date' => '2026-08-12',
        ]));

        $user = User::factory()->create();

        // Tabel datatable.
        $this->actingAs($user)
            ->get('/surat-masuk')
            ->assertOk()
            ->assertSee('Tanggal Surat')
            ->assertSee('12 Agustus 2026');

        // Lembar disposisi: tanggal surat tampil dengan format Indonesia.
        $content = $this->actingAs($user)
            ->get('/surat-masuk/'.IncomingLetter::query()->value('id').'/cetak')
            ->assertOk()
            ->assertSee('12 Agustus 2026')
            ->getContent();

        $this->assertStringContainsString('Tanggal Surat', $content);
        $this->assertLessThan(
            strpos($content, 'Tanggal Surat'),
            strpos($content, 'Nomor Surat'),
            'Nomor surat tampil sebelum tanggal surat sesuai lembar disposisi.',
        );
    }

    public function test_the_agenda_number_must_be_unique(): void
    {
        IncomingLetter::create($this->payload());

        $this->actingAs($this->manager())
            ->post('/surat-masuk', $this->payload(['letter_number' => '999/999/XXX/2026']))
            ->assertSessionHasErrors('agenda_number');
    }

    public function test_the_agenda_number_must_be_digits(): void
    {
        foreach (['SM/2026/001', '16OO', '1600A', '-5', '16 00'] as $invalid) {
            $this->actingAs($this->manager())
                ->post('/surat-masuk', $this->payload(['agenda_number' => $invalid]))
                ->assertSessionHasErrors('agenda_number');
        }

        $this->assertSame(0, IncomingLetter::query()->count());
    }

    public function test_the_agenda_number_zero_is_accepted_as_the_first_letter_of_the_year(): void
    {
        $this->actingAs($this->manager())
            ->post('/surat-masuk', $this->payload(['agenda_number' => '0']))
            ->assertRedirect(route('surat-masuk.index', ['tahun' => now()->year]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('incoming_letters', [
            'agenda_number' => '0',
            'year' => now()->year,
        ]);

        // Nomor agenda berikutnya melanjutkan nomor terakhir + 1.
        $this->assertSame('1', IncomingLetter::suggestAgendaNumber());
    }

    public function test_the_agenda_number_is_stored_without_leading_zeros(): void
    {
        $this->actingAs($this->manager())
            ->post('/surat-masuk', $this->payload(['agenda_number' => '001600']))
            ->assertRedirect(route('surat-masuk.index', ['tahun' => now()->year]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('incoming_letters', ['agenda_number' => '1600']);
    }

    public function test_the_agenda_number_field_is_a_numeric_input_with_the_suggestion(): void
    {
        IncomingLetter::create($this->payload(['agenda_number' => '1600']));

        $this->actingAs($this->manager())
            ->get('/surat-masuk')
            ->assertOk()
            ->assertSee('name="agenda_number"', escape: false)
            ->assertSee('type="number"', escape: false)
            ->assertSee('placeholder="0"', escape: false)
            ->assertSee('min="0"', escape: false)
            ->assertSee('value="1601"', escape: false);
    }

    public function test_the_received_date_cannot_be_in_the_future(): void
    {
        $this->actingAs($this->manager())
            ->post('/surat-masuk', $this->payload(['received_date' => now()->addWeek()->format('Y-m-d')]))
            ->assertSessionHasErrors('received_date');
    }

    public function test_an_incoming_letter_can_be_updated(): void
    {
        $letter = IncomingLetter::create($this->payload());

        $this->actingAs($this->manager())
            ->put("/surat-masuk/{$letter->id}", $this->payload([
                'sender' => 'Inspektorat Daerah',
                'subject' => 'Permohonan Data Rekapitulasi Surat',
            ]))
            ->assertRedirect(route('surat-masuk.index', ['tahun' => now()->year]))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('incoming_letters', [
            'id' => $letter->id,
            'sender' => 'Inspektorat Daerah',
            'subject' => 'Permohonan Data Rekapitulasi Surat',
        ]);
    }

    public function test_an_incoming_letter_can_be_deleted(): void
    {
        $letter = IncomingLetter::create($this->payload());

        $this->actingAs($this->manager())
            ->delete("/surat-masuk/{$letter->id}")
            ->assertRedirect(route('surat-masuk.index', ['tahun' => now()->year]))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('incoming_letters', ['id' => $letter->id]);
    }

    public function test_only_administrators_can_write_incoming_letters(): void
    {
        $letter = IncomingLetter::create($this->payload());

        // Akun bidang lain (termasuk Subbagian Umum dan Kepegawaian) hanya boleh
        // membaca: tambah/ubah/hapus ditolak.
        $readers = [
            $this->reader(),
            User::factory()->create([
                'name' => 'Subbagian Umum dan Kepegawaian',
                'kode_bidang' => IncomingLetter::MANAGER_KODE_BIDANG,
            ]),
        ];

        foreach ($readers as $reader) {
            $this->actingAs($reader)
                ->post('/surat-masuk', $this->payload(['agenda_number' => '1601']))
                ->assertForbidden();

            $this->actingAs($reader)
                ->put("/surat-masuk/{$letter->id}", $this->payload(['sender' => 'Diubah Pembaca']))
                ->assertForbidden();

            $this->actingAs($reader)
                ->delete("/surat-masuk/{$letter->id}")
                ->assertForbidden();
        }

        $this->assertSame(1, IncomingLetter::query()->count());
        $this->assertDatabaseHas('incoming_letters', [
            'id' => $letter->id,
            'sender' => 'Dinas Pendidikan Provinsi',
        ]);

        // Administrator diperbolehkan.
        $this->actingAs(User::factory()->admin()->create())
            ->post('/surat-masuk', $this->payload(['agenda_number' => '1602']))
            ->assertRedirect(route('surat-masuk.index', ['tahun' => now()->year]));

        $this->assertSame(2, IncomingLetter::query()->count());
    }

    public function test_read_only_users_see_the_table_without_write_actions(): void
    {
        IncomingLetter::create($this->payload());

        $this->actingAs($this->reader())
            ->get('/surat-masuk')
            ->assertOk()
            ->assertSee('1600')
            ->assertSee('Anda hanya dapat melihat dan mencetak surat masuk.')
            ->assertDontSee('data-letter-open="create"', escape: false)
            ->assertDontSee('data-letter-edit', escape: false)
            ->assertDontSee('data-confirm-delete', escape: false)
            ->assertDontSee('data-letter-modal', escape: false)
            // Seluruh aksi (termasuk cetak) hanya untuk administrator.
            ->assertDontSee('/cetak', escape: false)
            ->assertDontSee('data-letter-disposisi', escape: false)
            ->assertSee('Hanya administrator yang dapat mencetak, mendisposisikan, mengubah, atau menghapus surat masuk');
    }

    public function test_the_print_sheet_route_stays_reachable_by_any_logged_in_user(): void
    {
        $letter = IncomingLetter::create($this->payload());

        // Tombol cetak hanya tampil untuk admin, tetapi tautan cetak tetap sah
        // bila dibuka langsung (mis. dari tautan lama atau notifikasi).
        $this->actingAs($this->reader())
            ->get("/surat-masuk/{$letter->id}/cetak")
            ->assertOk()
            ->assertSee('LEMBAR DISPOSISI');
    }

    public function test_search_matches_agenda_number_sender_and_subject(): void
    {
        IncomingLetter::create($this->payload());
        IncomingLetter::create($this->payload([
            'agenda_number' => '1601',
            'sender' => 'Kecamatan Sukamaju',
            'subject' => 'Laporan Bulanan Arsip',
        ]));

        $user = User::factory()->create();

        $this->actingAs($user)->get('/surat-masuk?q=1601')
            ->assertOk()->assertSee('1601')->assertDontSee('1600');

        $this->actingAs($user)->get('/surat-masuk?q=sukamaju')
            ->assertOk()->assertSee('Kecamatan Sukamaju')->assertDontSee('Dinas Pendidikan Provinsi');

        $this->actingAs($user)->get('/surat-masuk?q=undangan')
            ->assertOk()->assertSee('Undangan Rapat Koordinasi Tata Usaha')->assertDontSee('Laporan Bulanan Arsip');
    }

    public function test_pagination_uses_a_slice_of_ten_by_default(): void
    {
        foreach (range(1, 12) as $i) {
            IncomingLetter::create($this->payload([
                'agenda_number' => (string) $i,
                'received_date' => now()->subDays($i)->format('Y-m-d'),
            ]));
        }

        $user = User::factory()->create();

        $first = $this->actingAs($user)->get('/surat-masuk');
        $first->assertOk()->assertSee('1–10');
        $this->assertSame(10, substr_count($first->getContent(), 'data-row'));

        $second = $this->actingAs($user)->get('/surat-masuk?page=2');
        $second->assertOk()->assertSee('11–12');
        $this->assertSame(2, substr_count($second->getContent(), 'data-row'));
    }

    public function test_invalid_per_page_value_falls_back_to_ten(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/surat-masuk?per_page=500')
            ->assertOk()
            ->assertSee('10 data');
    }

    public function test_ajax_requests_only_return_the_table_partial(): void
    {
        IncomingLetter::create($this->payload());

        $this->actingAs(User::factory()->create())
            ->get('/surat-masuk', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('1600')
            ->assertDontSee('<html', escape: false)
            ->assertDontSee('Tambah Surat Masuk');
    }

    public function test_the_print_sheet_shows_the_letter_and_institution_header(): void
    {
        InstitutionProfile::current()->update([
            'government_name' => 'Pemerintah Kota Bandung',
            'institution_name' => 'Dinas Komunikasi dan Informatika',
            'address' => 'Jl. Wastukancana No. 2, Bandung',
            'website' => 'diskominfo.bandung.go.id',
            'email' => 'diskominfo@bandung.go.id',
        ]);

        $letter = IncomingLetter::create($this->payload());

        $this->actingAs(User::factory()->create(['name' => 'Budi Santoso']))
            ->get("/surat-masuk/{$letter->id}/cetak")
            ->assertOk()
            ->assertSee('LEMBAR DISPOSISI')
            ->assertSee('Surat Dari')
            ->assertSee('Diterima Tanggal')
            ->assertSee('Nomor Agenda')
            ->assertSee('Diteruskan Kepada')
            ->assertSee('Dengan hormat harap')
            ->assertSee('Catatan :')
            ->assertSee('Pemerintah Kota Bandung')
            ->assertSee('Dinas Komunikasi dan Informatika')
            ->assertSee('Jl. Wastukancana No. 2, Bandung')
            ->assertSee('diskominfo.bandung.go.id')
            ->assertSee('diskominfo@bandung.go.id')
            ->assertSee('1600')
            ->assertSee('Undangan Rapat Koordinasi Tata Usaha');
    }

    public function test_the_print_sheet_takes_the_kop_and_logo_from_the_institution_profile(): void
    {
        Storage::fake('public');

        $logo = UploadedFile::fake()->image('logo-pemkab.png', 200, 200)->store('logos', 'public');

        InstitutionProfile::current()->update([
            'government_name' => 'Pemerintah Kabupaten Pacitan',
            'institution_name' => 'Dinas Pendidikan',
            'address' => 'Jl. Dewi Sartika No. 17 Pacitan',
            'website' => 'www.dindik.pacitankab.go.id',
            'email' => 'dindik@pacitankab.go.id',
            'logo_path' => $logo,
        ]);

        $letter = IncomingLetter::create($this->payload());

        $response = $this->actingAs(User::factory()->create())
            ->get("/surat-masuk/{$letter->id}/cetak")
            ->assertOk()
            ->assertSee('Pemerintah Kabupaten Pacitan')
            ->assertSee('Dinas Pendidikan')
            ->assertSee('Jl. Dewi Sartika No. 17 Pacitan')
            ->assertSee('www.dindik.pacitankab.go.id')
            ->assertSee('dindik@pacitankab.go.id');

        // Logo yang diunggah lewat menu Profil Instansi dipakai pada kop cetak.
        $response->assertSee('src="/storage/'.$logo.'?v=', escape: false);
        $response->assertSee('alt="Logo Dinas Pendidikan"', escape: false);
    }

    public function test_the_sidebar_logo_and_name_come_from_the_institution_profile(): void
    {
        Storage::fake('public');

        $logo = UploadedFile::fake()->image('logo.png', 120, 120)->store('logos', 'public');

        InstitutionProfile::current()->update([
            'government_name' => 'Pemerintah Kota Bandung',
            'institution_name' => 'Dinas Komunikasi dan Informatika',
            'logo_path' => $logo,
        ]);

        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Dinas Komunikasi dan Informatika')
            ->assertSee('Pemerintah Kota Bandung')
            ->assertSee('src="/storage/'.$logo.'?v=', escape: false);
    }

    public function test_the_kop_font_sizes_follow_the_requested_sizes(): void
    {
        InstitutionProfile::current()->update([
            'government_name' => 'Pemerintah Kabupaten Pacitan',
            'institution_name' => 'Dinas Pendidikan',
            'address' => 'Jl. Dewi Sartika No. 17 Pacitan',
            'website' => 'www.dindik.pacitankab.go.id',
            'email' => 'dindik@pacitankab.go.id',
        ]);

        $letter = IncomingLetter::create($this->payload());

        $content = $this->actingAs(User::factory()->create())
            ->get("/surat-masuk/{$letter->id}/cetak")
            ->assertOk()
            ->getContent();

        // Nama pemerintahan 14pt, nama instansi 16pt, alamat/website/email 12pt.
        $this->assertMatchesRegularExpression(
            '/<p class="text-\[14pt\][^"]*">\s*Pemerintah Kabupaten Pacitan/',
            $content,
        );
        $this->assertMatchesRegularExpression(
            '/<p class="text-\[16pt\][^"]*">\s*Dinas Pendidikan/',
            $content,
        );
        $this->assertMatchesRegularExpression(
            '/<p class="mt-0\.5 text-\[12pt\]">\s*Jl\. Dewi Sartika No\. 17 Pacitan/',
            $content,
        );
        $this->assertMatchesRegularExpression('/<p class="text-\[12pt\]">/', $content);
        $this->assertStringContainsString('dindik.pacitankab.go.id', $content);
        $this->assertStringContainsString('dindik@pacitankab.go.id', $content);
    }

    public function test_the_colon_cells_have_no_vertical_borders(): void
    {
        $letter = IncomingLetter::create($this->payload());

        $content = $this->actingAs(User::factory()->create())
            ->get("/surat-masuk/{$letter->id}/cetak")
            ->assertOk()
            ->getContent();

        // Tanda ":" memakai kelas cell-colon tanpa garis kiri/kanan.
        $this->assertStringContainsString('.disposisi .cell-colon {', $content);
        $this->assertMatchesRegularExpression('/\.disposisi \.cell-colon \{[^}]*border-left: 0;/s', $content);
        $this->assertMatchesRegularExpression('/\.disposisi \.cell-colon \{[^}]*border-right: 0;/s', $content);
        $this->assertMatchesRegularExpression('/\.disposisi \.cell-label \{[^}]*border-right: 0;/s', $content);
        $this->assertMatchesRegularExpression('/\.disposisi \.cell-value \{[^}]*border-left: 0;/s', $content);

        // Semua baris "Surat Dari" s.d. "Hal" memakai kelas tersebut
        // (2+2 baris dua kolom, lalu Tanggal Surat, Sifat, dan Hal).
        $this->assertSame(7, substr_count($content, 'class="cell-colon'));
        $this->assertSame(7, substr_count($content, 'class="cell-label'));
        $this->assertSame(7, substr_count($content, 'class="cell-value"'));
        $this->assertStringNotContainsString('class="cell-center">:', $content);
    }

    public function test_the_left_right_divider_sits_near_the_middle(): void
    {
        $letter = IncomingLetter::create($this->payload());

        $content = $this->actingAs(User::factory()->create())
            ->get("/surat-masuk/{$letter->id}/cetak")
            ->assertOk()
            ->getContent();

        preg_match_all('/<col style="width: (\d+)mm">/', $content, $matches);
        $widths = array_map('intval', $matches[1]);

        $this->assertSame([24, 2, 80, 27, 2, 59], $widths);
        $this->assertSame(194, array_sum($widths));

        // Garis tegak sebelum "Diterima Tanggal" berada di ±55% lebar lembar.
        $divider = $widths[0] + $widths[1] + $widths[2];
        $ratio = $divider / array_sum($widths);

        $this->assertGreaterThan(0.52, $ratio);
        $this->assertLessThan(0.58, $ratio);
    }

    public function test_the_colgroup_keeps_the_sheet_width(): void
    {
        $letter = IncomingLetter::create($this->payload());

        $content = $this->actingAs(User::factory()->create())
            ->get("/surat-masuk/{$letter->id}/cetak")
            ->assertOk()
            ->getContent();

        // Enam kolom dengan total selebar lembar (194mm).
        preg_match_all('/<col style="width: (\d+)mm">/', $content, $matches);
        $widths = array_map('intval', $matches[1]);

        $this->assertCount(6, $widths);
        $this->assertSame(194, array_sum($widths));
    }

    public function test_the_right_side_colons_are_shifted_slightly_right(): void
    {
        $letter = IncomingLetter::create($this->payload());

        $content = $this->actingAs(User::factory()->create())
            ->get("/surat-masuk/{$letter->id}/cetak")
            ->assertOk()
            ->getContent();

        // Hanya titik dua sisi kanan (Diterima Tanggal & Nomor Agenda) yang digeser.
        $this->assertSame(2, substr_count($content, 'class="cell-colon cell-colon-right"'));
        $this->assertSame(5, substr_count($content, 'class="cell-colon"'));

        $this->assertMatchesRegularExpression(
            '/\.disposisi \.cell-colon-right \{[^}]*padding-left: 1\.5mm;[^}]*padding-right: 0\.3mm;/s',
            $content,
        );

        // Penyesuaian manual font-size tidak berubah.
        $this->assertMatchesRegularExpression('/\.disposisi \.cell-label \{[^}]*font-size:\s*9pt;/s', $content);
        $this->assertMatchesRegularExpression('/\.disposisi \.cell-value \{[^}]*font-size:\s*9pt;/s', $content);
    }

    public function test_the_print_sheet_uses_half_a4_on_white_paper(): void
    {
        $letter = IncomingLetter::create($this->payload());

        $this->actingAs(User::factory()->create())
            ->get("/surat-masuk/{$letter->id}/cetak")
            ->assertOk()
            ->assertSee('size: A4 portrait;', escape: false)
            ->assertSee('width: 194mm;', escape: false)
            ->assertSee('min-height: 148mm;', escape: false)
            ->assertSee('min-height: 170mm;', escape: false)
            ->assertSee('background: #fff;', escape: false);
    }

    public function test_the_catatan_area_is_tall_enough_for_handwriting(): void
    {
        $letter = IncomingLetter::create($this->payload());

        $this->actingAs(User::factory()->create())
            ->get("/surat-masuk/{$letter->id}/cetak")
            ->assertOk()
            ->assertSee('catatan-area', escape: false)
            ->assertSee('min-height: 170mm;', escape: false);
    }

    public function test_the_sample_seeder_is_non_destructive(): void
    {
        $existing = IncomingLetter::create($this->payload(['agenda_number' => 'SM/KEEP/001']));

        $this->seed(IncomingLetterSeeder::class);
        $firstRun = IncomingLetter::query()->count();

        $this->seed(IncomingLetterSeeder::class);

        // Data lama tetap ada dan seeder ulang tidak menggandakan baris.
        $this->assertSame($firstRun, IncomingLetter::query()->count());
        $this->assertDatabaseHas('incoming_letters', [
            'id' => $existing->id,
            'agenda_number' => 'SM/KEEP/001',
        ]);
    }

    public function test_the_agenda_number_suggestion_is_the_highest_number_plus_one(): void
    {
        // Awal tahun tanpa surat: nomor agenda dimulai dari 0.
        $this->assertSame('0', IncomingLetter::suggestAgendaNumber());

        IncomingLetter::create($this->payload(['agenda_number' => '1600']));
        $this->assertSame('1601', IncomingLetter::suggestAgendaNumber());

        // Nilai terbesar yang menentukan, bukan data yang terakhir dibuat.
        IncomingLetter::create($this->payload(['agenda_number' => '999']));
        $this->assertSame('1601', IncomingLetter::suggestAgendaNumber());

        IncomingLetter::create($this->payload(['agenda_number' => '1700']));
        $this->assertSame('1701', IncomingLetter::suggestAgendaNumber());
    }

    public function test_the_agenda_number_suggestion_starts_at_zero_and_continues_with_the_last_number(): void
    {
        $this->assertSame('0', IncomingLetter::suggestAgendaNumber());

        IncomingLetter::create($this->payload(['agenda_number' => '0']));
        $this->assertSame('1', IncomingLetter::suggestAgendaNumber());

        IncomingLetter::create($this->payload(['agenda_number' => '1']));
        $this->assertSame('2', IncomingLetter::suggestAgendaNumber());
    }

    public function test_the_agenda_number_suggestion_ignores_legacy_non_numeric_values(): void
    {
        IncomingLetter::create($this->payload(['agenda_number' => 'SM/KEEP/001']));

        $this->assertSame('1', IncomingLetter::suggestAgendaNumber());
    }

    public function test_the_next_agenda_card_shows_the_highest_number_plus_one(): void
    {
        IncomingLetter::create($this->payload(['agenda_number' => '1599']));
        IncomingLetter::create($this->payload(['agenda_number' => '1600']));

        $content = $this->actingAs($this->manager())
            ->get('/surat-masuk')
            ->assertOk()
            ->assertSee('Nomor Agenda Berikutnya')
            ->assertSee('nomor terakhir tahun '.now()->year.' + 1, dimulai dari 0')
            ->getContent();

        // Periksa nilai di dalam kartu, bukan nilai pada formulir.
        $cardStart = strpos($content, 'Nomor Agenda Berikutnya');
        $this->assertNotFalse($cardStart);

        $this->assertStringContainsString('1601', substr($content, $cardStart, 600));
    }

    public function test_the_year_filter_defaults_to_the_current_year(): void
    {
        IncomingLetter::create($this->payload(['agenda_number' => '1600', 'sender' => 'Kantor Tahun Ini']));

        IncomingLetter::create($this->payload([
            'agenda_number' => '1599',
            'sender' => 'Kantor Tahun Lalu',
            'received_date' => now()->subYear()->format('Y-m-d'),
        ]));

        $content = $this->actingAs(User::factory()->create())
            ->get('/surat-masuk')
            ->assertOk()
            ->assertSee('name="tahun"', escape: false)
            ->assertSee('data-table-filter', escape: false)
            ->assertSee('Kantor Tahun Ini')
            ->assertDontSee('Kantor Tahun Lalu')
            ->assertSee('surat tercatat tahun '.now()->year)
            ->getContent();

        // Tahun berjalan otomatis terpilih pada dropdown filter.
        $this->assertMatchesRegularExpression(
            '/<option value="'.now()->year.'"\s+selected/',
            $content,
        );
    }

    public function test_the_year_filter_lists_the_current_year_and_five_years_back(): void
    {
        $currentYear = (int) now()->year;

        $content = $this->actingAs(User::factory()->create())
            ->get('/surat-masuk')
            ->assertOk()
            ->getContent();

        // Ambil hanya pilihan pada <select name="tahun">.
        $start = strpos($content, 'name="tahun"');
        $this->assertNotFalse($start);

        $select = substr($content, $start, strpos($content, '</select>', $start) - $start);

        preg_match_all('/<option value="(\d{4})"/', $select, $matches);
        $years = array_map('intval', $matches[1]);

        // Tahun sekarang + 5 tahun ke belakang (6 pilihan, terbaru lebih dulu).
        $this->assertSame(
            range($currentYear, $currentYear - IncomingLetter::YEAR_FILTER_YEARS_BACK),
            $years,
        );
    }

    public function test_the_year_filter_keeps_older_years_that_still_have_letters(): void
    {
        $oldYear = (int) now()->year - 8;

        IncomingLetter::create($this->payload([
            'agenda_number' => '1',
            'sender' => 'Kantor Arsip Lama',
            'received_date' => now()->subYears(8)->format('Y-m-d'),
        ]));

        // Tahun lama di luar rentang 5 tahun tetap tersedia agar datanya terbuka.
        $this->assertTrue(IncomingLetter::availableYears()->contains($oldYear));

        $this->actingAs(User::factory()->create())
            ->get('/surat-masuk?tahun='.$oldYear)
            ->assertOk()
            ->assertSee('Kantor Arsip Lama')
            ->assertSee('surat tercatat tahun '.$oldYear);
    }

    public function test_the_year_filter_shows_only_letters_of_the_selected_year(): void
    {
        $lastYear = (int) now()->subYear()->year;

        IncomingLetter::create($this->payload(['agenda_number' => '1600', 'sender' => 'Kantor Tahun Ini']));

        IncomingLetter::create($this->payload([
            'agenda_number' => '1',
            'sender' => 'Kantor Tahun Lalu',
            'received_date' => now()->subYear()->format('Y-m-d'),
        ]));

        $this->actingAs(User::factory()->create())
            ->get('/surat-masuk?tahun='.$lastYear)
            ->assertOk()
            ->assertSee('Kantor Tahun Lalu')
            ->assertDontSee('Kantor Tahun Ini')
            ->assertSee('surat tercatat tahun '.$lastYear);
    }

    public function test_an_invalid_year_filter_falls_back_to_the_current_year(): void
    {
        IncomingLetter::create($this->payload(['sender' => 'Kantor Tahun Ini']));

        $user = User::factory()->create();

        foreach (['abc', '1800'] as $invalid) {
            $this->actingAs($user)
                ->get('/surat-masuk?tahun='.$invalid)
                ->assertOk()
                ->assertSee('Kantor Tahun Ini');
        }
    }

    public function test_the_agenda_number_suggestion_restarts_in_a_new_year(): void
    {
        $lastYear = (int) now()->subYear()->year;

        IncomingLetter::create($this->payload([
            'agenda_number' => '1600',
            'received_date' => now()->subYear()->format('Y-m-d'),
        ]));

        // Tahun berjalan belum punya surat: nomor agenda dimulai dari 0.
        $this->assertSame('0', IncomingLetter::suggestAgendaNumber());
        $this->assertSame('0', IncomingLetter::suggestAgendaNumber((int) now()->year));

        // Tahun lalu tetap melanjutkan nomor terakhirnya.
        $this->assertSame('1601', IncomingLetter::suggestAgendaNumber($lastYear));

        IncomingLetter::create($this->payload(['agenda_number' => '0']));

        $this->assertSame('1', IncomingLetter::suggestAgendaNumber());
        $this->assertSame('1601', IncomingLetter::suggestAgendaNumber($lastYear));
    }

    public function test_the_agenda_number_can_be_reused_in_a_different_year(): void
    {
        $lastYear = (int) now()->subYear()->year;

        IncomingLetter::create($this->payload([
            'agenda_number' => '1',
            'received_date' => now()->subYear()->format('Y-m-d'),
        ]));

        $this->actingAs($this->manager())
            ->post('/surat-masuk', $this->payload(['agenda_number' => '1']))
            ->assertRedirect(route('surat-masuk.index', ['tahun' => now()->year]))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, IncomingLetter::query()->where('agenda_number', '1')->count());
        $this->assertSame(1, IncomingLetter::query()->where('year', $lastYear)->count());
        $this->assertSame(1, IncomingLetter::query()->where('year', now()->year)->count());
    }

    public function test_the_agenda_number_stays_unique_within_the_same_year(): void
    {
        IncomingLetter::create($this->payload(['agenda_number' => '1600']));

        $this->actingAs($this->manager())
            ->post('/surat-masuk', $this->payload(['agenda_number' => '1600']))
            ->assertSessionHasErrors('agenda_number');

        $this->assertSame(1, IncomingLetter::query()->count());
    }

    public function test_the_next_agenda_card_starts_at_zero_when_the_year_has_no_letter(): void
    {
        $content = $this->actingAs($this->manager())
            ->get('/surat-masuk')
            ->assertOk()
            ->assertSee('Nomor Agenda Berikutnya')
            ->assertSee('value="0"', escape: false)
            ->getContent();

        $cardStart = strpos($content, 'Nomor Agenda Berikutnya');
        $this->assertNotFalse($cardStart);
        $this->assertMatchesRegularExpression('/font-mono[^>]*>\s*0\s*</', substr($content, $cardStart, 600));
    }

    public function test_the_next_agenda_card_and_form_follow_the_selected_year(): void
    {
        $lastYear = (int) now()->subYear()->year;

        IncomingLetter::create($this->payload([
            'agenda_number' => '7',
            'received_date' => now()->subYear()->format('Y-m-d'),
        ]));

        $content = $this->actingAs($this->manager())
            ->get('/surat-masuk?tahun='.$lastYear)
            ->assertOk()
            ->assertSee('Nomor Agenda Berikutnya')
            ->assertSee('nomor terakhir tahun '.$lastYear.' + 1, dimulai dari 0')
            ->assertSee('value="8"', escape: false)
            ->getContent();

        $cardStart = strpos($content, 'Nomor Agenda Berikutnya');
        $this->assertNotFalse($cardStart);
        $this->assertMatchesRegularExpression('/font-mono[^>]*>\s*8\s*</', substr($content, $cardStart, 600));
    }

    public function test_the_next_agenda_number_uses_the_last_number_of_the_selected_year(): void
    {
        $lastYear = (int) now()->subYear()->year;

        // Tahun berjalan punya nomor besar, tahun lalu hanya 12.
        IncomingLetter::create($this->payload(['agenda_number' => '1699']));

        IncomingLetter::create($this->payload([
            'agenda_number' => '11',
            'received_date' => now()->subYear()->format('Y-m-d'),
        ]));

        IncomingLetter::create($this->payload([
            'agenda_number' => '12',
            'received_date' => now()->subYear()->format('Y-m-d'),
        ]));

        $user = $this->manager();

        // Tahun berjalan: nomor terakhir 1699 + 1.
        $current = $this->actingAs($user)
            ->get('/surat-masuk')
            ->assertOk()
            ->getContent();

        $currentCard = strpos($current, 'Nomor Agenda Berikutnya');
        $this->assertNotFalse($currentCard);
        $this->assertMatchesRegularExpression('/font-mono[^>]*>\s*1700\s*</', substr($current, $currentCard, 600));

        // Tahun lalu: nomor terakhir 12 + 1 (bukan 1700).
        $previous = $this->actingAs($user)
            ->get('/surat-masuk?tahun='.$lastYear)
            ->assertOk()
            ->assertSee('nomor terakhir tahun '.$lastYear.' + 1, dimulai dari 0')
            ->assertSee('value="13"', escape: false)
            ->getContent();

        $previousCard = strpos($previous, 'Nomor Agenda Berikutnya');
        $this->assertNotFalse($previousCard);
        $this->assertMatchesRegularExpression('/font-mono[^>]*>\s*13\s*</', substr($previous, $previousCard, 600));
        $this->assertDoesNotMatchRegularExpression('/font-mono[^>]*>\s*1700\s*</', substr($previous, $previousCard, 600));

        // Tahun lain yang belum punya surat: dimulai dari 0.
        $empty = $this->actingAs($user)
            ->get('/surat-masuk?tahun='.($lastYear - 1))
            ->assertOk()
            ->getContent();

        $emptyCard = strpos($empty, 'Nomor Agenda Berikutnya');
        $this->assertNotFalse($emptyCard);
        $this->assertMatchesRegularExpression('/font-mono[^>]*>\s*0\s*</', substr($empty, $emptyCard, 600));
    }

    public function test_the_year_filter_reloads_the_page_so_the_agenda_suggestion_follows_the_year(): void
    {
        // Filter tahun memakai submit form (bukan AJAX) agar kartu ringkasan
        // dan saran nomor agenda ikut dirender ulang untuk tahun terpilih.
        $this->actingAs($this->manager())
            ->get('/surat-masuk')
            ->assertOk()
            ->assertSee('name="tahun"', escape: false)
            ->assertSee('data-table-filter', escape: false)
            ->assertSee('data-table-form', escape: false)
            ->assertSee('type="submit"', escape: false);
    }
}
