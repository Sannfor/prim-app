<?php

use App\Enums\TransactionStatus;
use App\Models\Category;
use App\Models\Plan;
use App\Models\Review;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Modules\Catalog\Livewire\Comparison;
use Modules\Catalog\Livewire\ServiceDetail;
use Modules\Catalog\Livewire\ServiceList;

/*
|--------------------------------------------------------------------------
| Dokumen test case PRIM — fitur 01 sampai 05 (25 test case)
|--------------------------------------------------------------------------
|
| Setiap test() di bawah ini mewakili tepat satu test case pada dokumen resmi
| (storage/app/tc/01.txt s.d. 05.txt) dan memeriksa "Harapan" pada dokumen
| tersebut, bukan sekadar status halaman:
|
|   01 Registrasi dan Login ........ TC_PRIM_AUT_001..005 (5)
|   02 Pencarian Layanan ........... TC_PRIM_PCR_001,002,004,006,008 (5)
|   03 Filter dan Urutan ........... TC_PRIM_FLT_001,002,007,009,011 (5)
|   04 Perbandingan Layanan ....... TC_PRIM_BDG_001,003,004,005,006 (5)
|   05 Ulasan dan Rating ........... TC_PRIM_ULS_001..005 (5)
|
| Helper function pada berkas ini diberi awalan "akun_" agar tidak bentrok
| dengan helper berkas pengujian lain.
|
*/

beforeEach(function () {
    $this->seed(CatalogSeeder::class);
});

/** Layanan katalog berdasarkan slug. */
function akun_layanan(string $slug): Service
{
    return Service::query()->where('slug', $slug)->firstOrFail();
}

/** Paket aktif termurah milik sebuah layanan. */
function akun_paket(Service $layanan): Plan
{
    return $layanan->plans()->where('is_active', true)->orderBy('price')->firstOrFail();
}

/** Transaksi berhasil, syarat pelanggan boleh menulis ulasan. */
function akun_transaksi_lunas(User $user, Service $layanan): Transaction
{
    $paket = akun_paket($layanan);

    return Transaction::factory()->paid()->create([
        'user_id' => $user->id,
        'plan_id' => $paket->id,
        'amount' => $paket->price,
        'status' => TransactionStatus::Paid,
    ]);
}

// ---------------------------------------------------------------------------
// 01 — Registrasi dan Login
// ---------------------------------------------------------------------------

test('TC_PRIM_AUT_001 pendaftaran akun baru berhasil', function () {
    $nama = 'Pengunjung Baru Prim';
    $email = 'pendaftar.baru@prim.test';

    expect(User::query()->where('email', $email)->exists())->toBeFalse();

    $komponen = Volt::test('auth.register')
        ->set('name', $nama)
        ->set('email', $email)
        ->set('phone', '0812-3456-7890')
        ->set('password', 'Prim12345')
        ->set('password_confirmation', 'Prim12345')
        ->set('terms', true)
        ->call('register')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.orders', absolute: false));

    $pengguna = User::query()->where('email', $email)->firstOrFail();

    // Akun benar-benar tersimpan beserta data pendaftarannya.
    expect($pengguna->name)->toBe($nama)
        ->and($pengguna->phone)->toBe('0812-3456-7890')
        ->and(Hash::check('Prim12345', $pengguna->password))->toBeTrue();

    // Pengunjung langsung masuk setelah mendaftar.
    $this->assertAuthenticatedAs($pengguna);

    // Halaman Pusat Pesanan terbuka dan menampilkan nama akun yang baru dibuat.
    $this->get(route('profile.orders'))
        ->assertOk()
        ->assertSee('Pesanan Saya')
        ->assertSee($nama);
});

test('TC_PRIM_AUT_002 pendaftaran dengan email yang sudah terdaftar ditolak', function () {
    // Akun demo seeder: emailnya dipakai untuk menguji penolakan pendaftaran.
    $this->seed(DemoDataSeeder::class);

    $email = 'andi@prim.test';

    expect(User::query()->where('email', $email)->exists())->toBeTrue();

    $jumlahSebelum = User::query()->count();

    $komponen = Volt::test('auth.register')
        ->set('name', 'Pendaftar Duplikat')
        ->set('email', $email)
        ->set('phone', '0812-3456-7890')
        ->set('password', 'Prim12345')
        ->set('password_confirmation', 'Prim12345')
        ->set('terms', true)
        ->call('register');

    // Pesan bahwa email sudah dipakai tampil pada formulir.
    $komponen->assertHasErrors(['email'])
        ->assertSee(__('validation.unique', ['attribute' => 'email']));

    expect($komponen->errors()->get('email'))
        ->toContain(__('validation.unique', ['attribute' => 'email']));

    // Tidak ada akun baru yang dibuat dan pengunjung tetap tamu.
    expect(User::query()->count())->toBe($jumlahSebelum)
        ->and(User::query()->where('email', $email)->count())->toBe(1);

    $this->assertGuest();
});

test('TC_PRIM_AUT_003 pelanggan masuk dengan email dan kata sandi yang benar', function () {
    $pengguna = User::factory()->create([
        'name' => 'Andi Susanto',
        'email' => 'andi@prim.test',
    ]);

    Volt::test('auth.login')
        ->set('email', $pengguna->email)
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.orders', absolute: false));

    $this->assertAuthenticatedAs($pengguna);

    // Nama akun tampil dan menu pesanan dapat dibuka.
    $this->get(route('profile.orders'))
        ->assertOk()
        ->assertSee('Pesanan Saya')
        ->assertSee($pengguna->name)
        ->assertSee(route('profile.orders'), false);
});

test('TC_PRIM_AUT_004 kata sandi salah berulang memicu pembatasan percobaan', function () {
    $pengguna = User::factory()->create(['email' => 'andi@prim.test']);

    $komponen = Volt::test('auth.login')
        ->set('email', $pengguna->email)
        ->set('password', 'salah12345');

    // Lima percobaan pertama ditolak dengan pesan kredensial tidak cocok.
    for ($percobaan = 1; $percobaan <= 5; $percobaan++) {
        $komponen->call('login')
            ->assertHasErrors(['email'])
            ->assertSee(__('auth.failed'));

        expect($komponen->errors()->get('email'))->toContain(__('auth.failed'));

        $this->assertGuest();
    }

    // Percobaan keenam dibatasi, bukan lagi sekadar kredensial salah.
    $komponen->call('login')->assertHasErrors(['email']);

    $pesanPembatasan = trim(Str::before(
        __('auth.throttle', ['seconds' => 60, 'minutes' => 1]),
        '60'
    ));

    expect($pesanPembatasan)->not->toBe('');

    $pesanKeenam = implode(' ', $komponen->errors()->get('email'));

    expect($pesanKeenam)->toContain($pesanPembatasan)
        ->and($pesanKeenam)->not->toContain(__('auth.failed'));

    // Pesan pembatasan benar-benar tampil di halaman Login.
    $komponen->assertSee($pesanPembatasan);

    $this->assertGuest();
});

test('TC_PRIM_AUT_005 pelanggan masuk memakai kode OTP verifikasi perangkat', function () {
    $pengguna = User::factory()->create([
        'name' => 'Rina Kusuma',
        'email' => 'rina@prim.test',
    ]);

    $komponen = Volt::test('auth.login-code')
        ->set('email', $pengguna->email)
        ->call('requestCode')
        ->assertHasNoErrors()
        ->assertSet('codeRequested', true);

    $kode = $komponen->get('issuedCode');

    // Panel "Kode OTP" menampilkan enam angka.
    expect($kode)->toBeString()
        ->and($kode)->toMatch('/^\d{6}$/');

    $komponen->assertSee('Kode OTP')
        ->assertSee($kode);

    // Kode yang benar memasukkan pengguna dan mengarahkannya ke Pusat Pesanan.
    $komponen->set('code', $kode)
        ->call('verify')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.orders', absolute: false));

    $this->assertAuthenticatedAs($pengguna);

    $this->get(route('profile.orders'))
        ->assertOk()
        ->assertSee('Pesanan Saya')
        ->assertSee($pengguna->name);
});

// ---------------------------------------------------------------------------
// 02 — Pencarian Layanan
// ---------------------------------------------------------------------------

test('TC_PRIM_PCR_001 pengunjung mencari layanan berdasarkan nama', function () {
    $layanan = Service::factory()->create([
        'name' => 'Zebra Analytics',
        'slug' => 'zebra-analytics',
        'tagline' => 'Analitik data untuk tim produk',
        'description' => 'Layanan analitik data.',
    ]);

    $komponen = Livewire::test(ServiceList::class)
        ->set('search', 'Zebra')
        ->assertSet('search', 'Zebra')
        ->assertSee('Zebra Analytics')
        ->assertDontSee('Netflix');

    $hasil = $komponen->viewData('services');

    // Kartu layanan yang cocok tampil dan jumlah layanan sesuai hasil.
    expect($hasil->total())->toBe(1)
        ->and($hasil->pluck('id')->all())->toBe([$layanan->id]);

    $komponen->assertSee('Menampilkan 1 dari 1 layanan');

    // Kata kunci tetap terlihat pada ringkasan kriteria pencarian.
    $komponen->assertSee('Kata kunci: "Zebra"');
});

test('TC_PRIM_PCR_002 pencarian mencocokkan tagline dan deskripsi layanan', function () {
    $layananTagline = Service::factory()->create([
        'name' => 'Layanan Tagline Uji',
        'slug' => 'layanan-tagline-uji',
        'tagline' => 'Kecepatan sinematik tanpa batas',
    ]);

    $layananDeskripsi = Service::factory()->create([
        'name' => 'Layanan Deskripsi Uji',
        'slug' => 'layanan-deskripsi-uji',
        'tagline' => 'Layanan pendamping',
        'description' => 'Didukung pengalaman sinematik penuh untuk keluarga.',
    ]);

    // Kata kunci tidak ada pada nama layanan mana pun.
    expect($layananTagline->name)->not->toContain('sinematik')
        ->and($layananDeskripsi->name)->not->toContain('sinematik');

    $komponen = Livewire::test(ServiceList::class)
        ->set('search', 'sinematik')
        ->assertSee('Layanan Tagline Uji')
        ->assertSee('Layanan Deskripsi Uji');

    expect($komponen->viewData('services')->pluck('id')->all())
        ->toContain($layananTagline->id)
        ->toContain($layananDeskripsi->id);
});

test('TC_PRIM_PCR_003 kata kunci tidak menemukan layanan', function () {
    $komponen = Livewire::test(ServiceList::class)
        ->set('search', 'zzxxqq123')
        ->assertSee('Tidak ada layanan yang cocok')
        ->assertSee('Coba ubah kata kunci atau bersihkan filter yang aktif.');

    expect($komponen->viewData('services')->total())->toBe(0);

    $komponen->assertSee('Menampilkan 0 dari 0 layanan')
        ->assertDontSee('Netflix');
});

test('TC_PRIM_PCR_004 pencarian digabung dengan filter kategori', function () {
    $musik = Category::query()->where('slug', 'musik')->firstOrFail();
    $bundling = akun_layanan('bundling-hemat-6k');

    // Layanan ini cocok dengan kata kunci "Spotify" tetapi bukan kategori musik.
    expect($bundling->tagline)->toContain('Spotify')
        ->and($bundling->category_id)->not->toBe($musik->id);

    $komponen = Livewire::test(ServiceList::class)
        ->set('category', 'musik')
        ->set('search', 'Spotify')
        ->assertSet('category', 'musik')
        ->assertSet('search', 'Spotify')
        ->assertSee('Spotify Premium')
        ->assertSee('Spotify Platinum')
        ->assertDontSee('Bundling Hemat 6K');

    $hasil = $komponen->viewData('services');

    // Hanya layanan yang cocok kata kunci DAN berada pada kategori terpilih.
    expect($hasil->total())->toBe(2)
        ->and($hasil->pluck('category_id')->unique()->values()->all())->toBe([$musik->id]);
});

test('TC_PRIM_PCR_005 pencarian dengan karakter khusus tidak error dan tidak menjalankan skrip', function () {
    foreach (['<script>alert(1)</script>', '%%%'] as $kunci) {
        $komponen = Livewire::test(ServiceList::class)
            ->set('search', $kunci)
            ->assertHasNoErrors()
            ->assertSee('Tidak ada layanan yang cocok');

        expect($komponen->viewData('services')->total())->toBe(0);
    }

    // Skrip tidak dieksekusi: nilainya di-escape saat ditampilkan.
    Livewire::test(ServiceList::class)
        ->set('search', '<script>alert(1)</script>')
        ->assertDontSeeHtml('<script>alert(1)</script>')
        ->assertSeeHtml('&lt;script&gt;alert(1)&lt;/script&gt;');

    $this->get(route('catalog.index', ['q' => '<script>alert(1)</script>']))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('Tidak ada layanan yang cocok');
});

// ---------------------------------------------------------------------------
// 03 — Filter dan Urutan
// ---------------------------------------------------------------------------

test('TC_PRIM_FLT_001 pengunjung menyaring layanan berdasarkan kategori', function () {
    $edukasi = Category::query()->where('slug', 'edukasi')->firstOrFail();

    $komponen = Livewire::test(ServiceList::class)
        ->set('category', 'edukasi')
        ->assertSet('category', 'edukasi')
        ->assertSee('Duolingo')
        ->assertDontSee('Netflix');

    $hasil = $komponen->viewData('services');

    // Hanya layanan kategori terpilih yang tampil.
    expect($hasil->pluck('category_id')->unique()->values()->all())->toBe([$edukasi->id]);

    // Keterangan jumlah layanan menyesuaikan hasil.
    $komponen->assertSee('Menampilkan '.$hasil->count().' dari '.$hasil->total().' layanan');
});

test('TC_PRIM_FLT_002 pengurutan harga terendah', function () {
    $komponen = Livewire::test(ServiceList::class)
        ->set('sort', 'termurah')
        ->assertSet('sort', 'termurah')
        ->assertSee('Harga terendah');

    $hasil = $komponen->viewData('services');

    $harga = $hasil->pluck('lowest_price')
        ->map(fn ($nilai) => (int) $nilai)
        ->values();

    // Tersusun dari harga termurah hingga termahal.
    expect($harga->all())->toBe($harga->sort()->values()->all())
        ->and($harga)->not->toBeEmpty();

    // Kartu pertama adalah layanan dengan harga termurah di seluruh katalog.
    $termurah = Service::query()->active()->with('plans')->get()
        ->map(fn (Service $layanan) => $layanan->lowestPrice())
        ->filter()
        ->min();

    expect($hasil->first()->lowestPrice())->toBe($termurah);
});

test('TC_PRIM_FLT_003 pengunjung membatasi harga maksimum', function () {
    $komponen = Livewire::test(ServiceList::class)
        ->call('togglePanelFilter')
        ->assertSet('panelFilter', true)
        ->assertSee('Harga maksimum paket')
        ->set('maxPriceInput', '50000')
        ->assertSet('maxPrice', 50000)
        ->assertSee('Harga maks. Rp50.000');

    $hasil = $komponen->viewData('services');

    // Hanya layanan yang memiliki minimal satu paket di bawah batas.
    expect($hasil->total())->toBe(
        Service::query()->active()
            ->whereHas('plans', fn ($q) => $q->where('is_active', true)->where('price', '<=', 50000))
            ->count()
    );

    foreach ($hasil as $layanan) {
        expect($layanan->plans->where('is_active', true)->contains(fn (Plan $paket) => $paket->price <= 50000))
            ->toBeTrue();
    }

    // Layanan yang seluruh paketnya di atas batas tidak tampil.
    $terlaluMahal = Service::query()->active()
        ->whereDoesntHave('plans', fn ($q) => $q->where('is_active', true)->where('price', '<=', 50000))
        ->orderBy('name')
        ->first();

    expect($terlaluMahal)->not->toBeNull();

    $komponen->assertDontSee($terlaluMahal->name);
});

test('TC_PRIM_FLT_004 kombinasi filter tanpa hasil', function () {
    $komponen = Livewire::test(ServiceList::class)
        ->set('category', 'musik')
        ->set('search', 'zzxxqq123')
        ->assertSee('Tidak ada layanan yang cocok')
        ->assertSee('Coba ubah kata kunci atau bersihkan filter yang aktif.')
        ->assertSee('Bersihkan filter')
        ->assertDontSee('Spotify Premium');

    expect($komponen->viewData('services')->total())->toBe(0);
});

test('TC_PRIM_FLT_005 penanda diskon dan preorder pada kartu layanan', function () {
    $berdiskon = Service::factory()->create([
        'name' => 'Pita Diskon Uji',
        'slug' => 'pita-diskon-uji',
        'tagline' => 'Layanan uji dengan varian berdiskon',
    ]);

    Plan::factory()->create([
        'service_id' => $berdiskon->id,
        'name' => 'Varian Diskon',
        'variant_group' => 'Varian Diskon',
        'price' => 30000,
        'compare_at_price' => 40000,
        'discount_percent' => 25,
        'duration_days' => 30,
        'max_devices' => 1,
        'is_active' => true,
        'is_preorder' => false,
    ]);

    $preorder = Service::factory()->create([
        'name' => 'Pita Preorder Uji',
        'slug' => 'pita-preorder-uji',
        'tagline' => 'Layanan uji dengan paket preorder',
    ]);

    Plan::factory()->create([
        'service_id' => $preorder->id,
        'name' => 'Varian Preorder',
        'variant_group' => 'Varian Preorder',
        'price' => 60000,
        'compare_at_price' => null,
        'discount_percent' => 0,
        'duration_days' => 30,
        'max_devices' => 1,
        'is_active' => true,
        'is_preorder' => true,
    ]);

    $komponen = Livewire::test(ServiceList::class)
        ->set('search', 'Pita')
        ->assertSee('Pita Diskon Uji')
        ->assertSee('Pita Preorder Uji')
        ->assertSee('Diskon 25%')
        ->assertSee('Preorder');

    // Keduanya memakai pita pada sudut kartu (satu pita per kartu).
    expect(substr_count($komponen->html(), 'prim-ribbon'))->toBe(2);
});

// ---------------------------------------------------------------------------
// 04 — Perbandingan Layanan
// ---------------------------------------------------------------------------

test('TC_PRIM_BDG_001 pengunjung menambahkan layanan ke daftar perbandingan', function () {
    $satu = Service::factory()->create(['name' => 'Banding Uji Satu', 'slug' => 'banding-uji-satu']);
    Plan::factory()->create(['service_id' => $satu->id, 'is_active' => true]);

    $dua = Service::factory()->create(['name' => 'Banding Uji Dua', 'slug' => 'banding-uji-dua']);
    Plan::factory()->create(['service_id' => $dua->id, 'is_active' => true]);

    $komponen = Livewire::test(ServiceList::class)
        ->set('search', 'Banding Uji')
        ->call('toggleCompare', $satu->id)
        ->assertSee('Bandingkan (1)')
        ->call('toggleCompare', $dua->id)
        ->assertSee('Bandingkan (2)');

    // Pilihan tersimpan berurutan sesuai layanan yang diklik.
    expect(session('compare'))->toBe([$satu->id, $dua->id]);

    // Tombol bundar berubah menjadi keadaan terpilih (tanda centang).
    expect(substr_count($komponen->html(), 'title="Lepas dari perbandingan"'))->toBe(2);
});

test('TC_PRIM_BDG_002 menampilkan tabel perbandingan', function () {
    $chatgpt = akun_layanan('chatgpt-plus');
    $netflix = akun_layanan('netflix');

    $this->withSession(['compare' => [$chatgpt->id, $netflix->id]]);

    $komponen = Livewire::test(Comparison::class);

    $baris = collect($komponen->viewData('rows'))->keyBy('label');

    $labelWajib = [
        'Harga termurah',
        'Jumlah paket',
        'Perangkat maksimum',
        'Durasi terpanjang',
        'Penyedia',
        'Kategori',
        'Rating pengguna',
    ];

    expect(array_values(array_intersect($labelWajib, $baris->keys()->all())))->toBe($labelWajib);

    // Setiap kolom berisi data layanan yang benar.
    expect($baris['Harga termurah']['values'])->toBe(['Rp79.900', 'Rp47.500'])
        ->and($baris['Jumlah paket']['values'])->toBe(['1', '3'])
        ->and($baris['Perangkat maksimum']['values'])->toBe(['1', '5'])
        ->and($baris['Penyedia']['values'])->toBe([$chatgpt->provider->name, $netflix->provider->name])
        ->and($baris['Kategori']['values'])->toBe([$chatgpt->category->name, $netflix->category->name]);

    // Daftar fitur tiap paket ikut dibandingkan.
    expect($baris->keys())->toContain('Akun legal bergaransi');

    // Tabel mendatar benar-benar dirender beserta nama dan penyedia tiap layanan.
    $this->get(route('catalog.compare'))
        ->assertOk()
        ->assertSee('Bandingkan Layanan')
        ->assertSee($chatgpt->name)
        ->assertSee($netflix->name)
        ->assertSee($chatgpt->provider->name)
        ->assertSee($netflix->provider->name)
        ->assertSee('Harga termurah')
        ->assertSee('Jumlah paket')
        ->assertSee('Perangkat maksimum')
        ->assertSee('Durasi terpanjang')
        ->assertSee('Penyedia')
        ->assertSee('Kategori')
        ->assertSee('Rating pengguna')
        ->assertSee('Akun legal bergaransi')
        ->assertSee('Rp47.500');
});

test('TC_PRIM_BDG_003 nilai terbaik disorot', function () {
    $buatLayanan = function (string $nama, string $slug, int $harga, int $perangkat, int $hari): Service {
        $layanan = Service::factory()->create(['name' => $nama, 'slug' => $slug]);

        Plan::factory()->create([
            'service_id' => $layanan->id,
            'name' => 'Paket Uji',
            'variant_group' => 'Paket Uji',
            'price' => $harga,
            'compare_at_price' => null,
            'discount_percent' => 0,
            'duration_days' => $hari,
            'max_devices' => $perangkat,
            'is_active' => true,
            'is_preorder' => false,
        ]);

        return $layanan;
    };

    $murah = $buatLayanan('Banding Sorot Murah', 'banding-sorot-murah', 20000, 1, 30);
    $unggul = $buatLayanan('Banding Sorot Unggul', 'banding-sorot-unggul', 15000, 3, 90);
    $lama = $buatLayanan('Banding Sorot Lama', 'banding-sorot-lama', 30000, 2, 365);

    $this->withSession(['compare' => [$murah->id, $unggul->id, $lama->id]]);

    $komponen = Livewire::test(Comparison::class);

    $baris = collect($komponen->viewData('rows'))->keyBy('label');

    // Kolom dengan nilai paling menguntungkan pada setiap baris.
    expect($baris['Harga termurah']['highlight'])->toBe(1)      // Rp15.000 pada layanan kedua
        ->and($baris['Perangkat maksimum']['highlight'])->toBe(1) // 3 perangkat pada layanan kedua
        ->and($baris['Durasi terpanjang']['highlight'])->toBe(2); // 12 bulan pada layanan ketiga

    // Sel terbaik diberi latar hijau tua (bg-status-done-bg) pada HTML.
    expect(substr_count($komponen->html(), 'bg-status-done-bg'))->toBe(3);

    $this->get(route('catalog.compare'))
        ->assertOk()
        ->assertSeeHtml('bg-status-done-bg')
        ->assertSee('Rp15.000')
        ->assertSee('12 Bulan');
});

test('TC_PRIM_BDG_004 perbandingan dibatasi maksimal empat layanan', function () {
    $ids = Service::query()->active()->orderBy('id')->pluck('id')->take(4)->values();

    expect($ids)->toHaveCount(4);

    $this->withSession(['compare' => $ids->all()]);

    $kelima = Service::query()->active()
        ->whereNotIn('id', $ids->all())
        ->orderBy('id')
        ->value('id');

    expect($kelima)->not->toBeNull();

    $komponen = Livewire::test(ServiceList::class)
        ->call('toggleCompare', $kelima);

    // Daftar tetap berisi empat layanan; layanan kelima ditolak.
    expect(session('compare'))->toHaveCount(4)
        ->not->toContain($kelima);

    // Pesan maksimal empat layanan ditampilkan kepada pengunjung.
    $komponen->assertSee('Bandingkan (4)')
        ->assertDispatched('toast-show', slots: ['text' => 'Maksimal 4 layanan dapat dibandingkan sekaligus.']);
});

test('TC_PRIM_BDG_005 perbandingan kurang dari dua layanan', function () {
    $satu = Service::query()->active()->orderBy('id')->firstOrFail();

    $this->withSession(['compare' => [$satu->id]]);

    // Tombol menuju halaman perbandingan tersedia pada detail layanan.
    $this->get(route('catalog.show', $satu->slug))
        ->assertOk()
        ->assertSee('Lihat Perbandingan');

    $this->get(route('catalog.compare'))
        ->assertOk()
        ->assertSee('Baru satu layanan yang dipilih')
        ->assertSee('minimal dua layanan');
});

// ---------------------------------------------------------------------------
// 05 — Ulasan dan Rating
// ---------------------------------------------------------------------------

test('TC_PRIM_ULS_001 pelanggan mengirim ulasan dengan rating dan komentar', function () {
    $layanan = akun_layanan('netflix');

    // Sudah ada ulasan lain, sehingga rata-rata awal 2,0.
    $pengulasLain = User::factory()->create(['name' => 'Rina Kusuma']);

    Review::factory()->create([
        'user_id' => $pengulasLain->id,
        'service_id' => $layanan->id,
        'rating' => 2,
        'comment' => 'Ulasan sebelumnya.',
    ]);

    $this->get(route('catalog.show', $layanan->slug))
        ->assertOk()
        ->assertSee('★ 2 / 5');

    $pelanggan = User::factory()->create(['name' => 'Andi Susanto']);
    akun_transaksi_lunas($pelanggan, $layanan);

    Livewire::actingAs($pelanggan)
        ->test(ServiceDetail::class, ['service' => $layanan->slug])
        ->assertSee('Tulis Ulasan')
        ->set('ratingUlasan', 4)
        ->set('komentarUlasan', 'Layanan aktif cepat, kode login langsung dikirim.')
        ->call('simpanUlasan')
        ->assertHasNoErrors();

    $ulasan = Review::query()
        ->where('user_id', $pelanggan->id)
        ->where('service_id', $layanan->id)
        ->firstOrFail();

    expect($ulasan->rating)->toBe(4)
        ->and($ulasan->comment)->toBe('Layanan aktif cepat, kode login langsung dikirim.');

    // Ulasan tampil dengan nama penulis, bintang, dan komentar.
    $this->actingAs($pelanggan)
        ->get(route('catalog.show', $layanan->slug))
        ->assertOk()
        ->assertSee('Ulasan pengguna')
        ->assertSee($pelanggan->name)
        ->assertSee('★★★★')
        ->assertSee('Layanan aktif cepat, kode login langsung dikirim.');

    // Rata-rata lencana rating ikut berubah: (2 + 4) / 2 = 3,0.
    expect($layanan->fresh()->averageRating())->toBe(3.0);

    $this->actingAs($pelanggan)
        ->get(route('catalog.show', $layanan->slug))
        ->assertSee('★ 3 / 5');
});

test('TC_PRIM_ULS_002 pelanggan mengirim rating tanpa komentar', function () {
    $layanan = akun_layanan('spotify-premium');
    $pelanggan = User::factory()->create(['name' => 'Budi Wahyu']);

    akun_transaksi_lunas($pelanggan, $layanan);

    Livewire::actingAs($pelanggan)
        ->test(ServiceDetail::class, ['service' => $layanan->slug])
        ->set('ratingUlasan', 5)
        ->set('komentarUlasan', '')
        ->call('simpanUlasan')
        ->assertHasNoErrors();

    $ulasan = Review::query()
        ->where('user_id', $pelanggan->id)
        ->where('service_id', $layanan->id)
        ->firstOrFail();

    expect($ulasan->rating)->toBe(5)
        ->and($ulasan->comment)->toBeNull();

    // Ulasan tetap tampil pada daftar ulasan meski tanpa komentar.
    $this->actingAs($pelanggan)
        ->get(route('catalog.show', $layanan->slug))
        ->assertOk()
        ->assertSee('Ulasan pengguna')
        ->assertSee($pelanggan->name)
        ->assertSee('★★★★★')
        ->assertSee('★ 5 / 5');
});

test('TC_PRIM_ULS_003 pelanggan lupa memilih rating', function () {
    $layanan = akun_layanan('capcut-pro');
    $pelanggan = User::factory()->create(['name' => 'Citra Kirana']);

    akun_transaksi_lunas($pelanggan, $layanan);

    $komponen = Livewire::actingAs($pelanggan)
        ->test(ServiceDetail::class, ['service' => $layanan->slug])
        ->assertSee('Tulis Ulasan')
        ->set('ratingUlasan', 0)
        ->set('komentarUlasan', 'Bagus')
        ->call('simpanUlasan')
        ->assertHasErrors(['ratingUlasan']);

    /*
     * Pilihan "Pilih rating" pada formulir bernilai 0, sehingga rating yang
     * belum dipilih ditolak oleh aturan minimal satu bintang. Pesannya tampil
     * tepat pada kolom rating sebagai penanda rating wajib dipilih.
     */
    $pesanRating = __('validation.min.numeric', ['attribute' => 'rating', 'min' => 1]);

    $komponen->assertSee($pesanRating);

    expect($komponen->errors()->get('ratingUlasan'))->toContain($pesanRating);

    // Ulasan tidak tersimpan.
    expect(Review::query()->count())->toBe(0);
});

test('TC_PRIM_ULS_004 pelanggan tanpa transaksi berhasil tidak melihat formulir ulasan', function () {
    $layanan = akun_layanan('viu-premium');

    $pembaca = User::factory()->create(['name' => 'Dewi Lestari']);
    $pengulas = User::factory()->create(['name' => 'Eko Prasetyo']);

    Review::factory()->create([
        'user_id' => $pengulas->id,
        'service_id' => $layanan->id,
        'rating' => 5,
        'comment' => 'Ulasan pengguna lain.',
    ]);

    expect(Transaction::query()->where('user_id', $pembaca->id)->exists())->toBeFalse();

    // Area di antara daftar paket dan daftar ulasan tidak memuat formulir.
    $this->actingAs($pembaca)
        ->get(route('catalog.show', $layanan->slug))
        ->assertOk()
        ->assertSee('Pilih paket langganan')
        ->assertDontSee('Tulis Ulasan')
        ->assertDontSee('Kirim Ulasan')
        ->assertDontSee('sudah menulis ulasan')
        // Ulasan pengguna lain tetap dapat dibaca.
        ->assertSee('Ulasan pengguna')
        ->assertSee($pengulas->name)
        ->assertSee('Ulasan pengguna lain.');
});

test('TC_PRIM_ULS_005 pelanggan yang sudah mengulas tidak dapat mengulas lagi', function () {
    $layanan = akun_layanan('disney-plus-hotstar');
    $pelanggan = User::factory()->create(['name' => 'Fitri Handayani']);

    akun_transaksi_lunas($pelanggan, $layanan);

    Review::query()->create([
        'user_id' => $pelanggan->id,
        'service_id' => $layanan->id,
        'rating' => 4,
        'comment' => 'Ulasan pertama.',
    ]);

    // Formulir tidak ditampilkan; halaman memuat keterangan ulasan sudah dikirim.
    $this->actingAs($pelanggan)
        ->get(route('catalog.show', $layanan->slug))
        ->assertOk()
        ->assertSee('sudah menulis ulasan')
        ->assertDontSee('Tulis Ulasan')
        ->assertDontSee('Kirim Ulasan');

    // Pengiriman ulasan kedua tetap ditolak dan tidak menambah data.
    Livewire::actingAs($pelanggan)
        ->test(ServiceDetail::class, ['service' => $layanan->slug])
        ->set('ratingUlasan', 5)
        ->call('simpanUlasan')
        ->assertForbidden();

    expect(Review::query()->count())->toBe(1);
});
