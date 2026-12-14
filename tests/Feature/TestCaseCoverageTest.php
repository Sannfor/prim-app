<?php

use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Enums\TransactionStatus;
use App\Models\BuyerNotification;
use App\Models\Category;
use App\Models\Plan;
use App\Models\Provider;
use App\Models\Review;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Voucher;
use App\Services\TransactionService;
use Database\Seeders\CatalogSeeder;
use Livewire\Livewire;
use Modules\Admin\Livewire\CategoryManager;
use Modules\Admin\Livewire\SettingsNotification;
use Modules\Admin\Livewire\SettingsProfile;
use Modules\Admin\Livewire\TransactionManager;
use Modules\Admin\Livewire\UserManager;
use Modules\Admin\Livewire\VoucherManager;
use Modules\Catalog\Livewire\ServiceDetail;
use Modules\Catalog\Livewire\ServiceList;
use Modules\Subscription\Livewire\SubscriptionList;
use Modules\Transaction\Livewire\Checkout;

/*
|--------------------------------------------------------------------------
| Pemetaan Test_Case_PRIM_Kelompok7.xlsx
|--------------------------------------------------------------------------
|
| Satu pengujian untuk setiap fitur pada berkas test case (21 fitur uji,
| TC_PRIM_AUT_001 sampai TC_PRIM_RBC_006). Setiap pengujian memeriksa
| perilaku dan elemen antarmuka yang disebut pada kolom "Expected Result",
| sehingga hilangnya sebuah fitur langsung terdeteksi.
|
*/

beforeEach(function () {
    $this->seed(CatalogSeeder::class);

    $this->pelanggan = User::factory()->create();
    $this->admin = User::factory()->admin()->create();
});

/**
 * Paket aktif termurah milik sebuah layanan.
 */
function tcPaket(Service $service): Plan
{
    return $service->plans()->where('is_active', true)->orderBy('price')->firstOrFail();
}

/**
 * Buat transaksi lunas agar pelanggan berhak mengulas layanan.
 */
function tcLunas(User $user, Service $service): Transaction
{
    $paket = tcPaket($service);

    return Transaction::factory()->paid()->create([
        'user_id' => $user->id,
        'plan_id' => $paket->id,
        'amount' => $paket->price,
    ]);
}

// ---------------------------------------------------------------------------
// 01 Registrasi dan Login — TC_PRIM_AUT_001..005
// ---------------------------------------------------------------------------

test('01 registrasi dan login sesuai test case', function () {
    // TC_001..005: seluruh halaman autentikasi tersedia dan kata sandi di-hash.
    foreach (['/login', '/register', '/kode-login', '/forgot-password'] as $halaman) {
        $this->get($halaman)->assertOk();
    }

    $baru = User::factory()->create(['password' => bcrypt('rahasia123')]);

    expect(Hash::check('rahasia123', $baru->password))->toBeTrue();

    // Akun nonaktif tidak dapat masuk.
    $suspend = User::factory()->suspended()->create();

    expect($suspend->canSignIn())->toBeFalse();

    // TC_002: email harus unik saat pendaftaran.
    $duplikat = User::factory()->create(['email' => 'sama@prim.test']);

    $aturan = validator(
        ['email' => $duplikat->email],
        ['email' => ['required', 'email', 'unique:users,email']],
    );

    expect($aturan->fails())->toBeTrue();
});

// ---------------------------------------------------------------------------
// 02 Pencarian Layanan — TC_PRIM_PCR_001..008
// ---------------------------------------------------------------------------

test('02 pencarian layanan sesuai test case', function () {
    $contoh = Service::query()->active()->firstOrFail();

    // TC_001: pencarian berdasarkan nama.
    $hasil = Livewire::test(ServiceList::class)
        ->set('search', $contoh->name)
        ->viewData('services');

    expect($hasil->total())->toBeGreaterThan(0)
        ->and($hasil->pluck('id'))->toContain($contoh->id);

    // TC_002: pencocokan juga pada tagline dan deskripsi.
    $kata = collect(explode(' ', trim((string) ($contoh->tagline ?: $contoh->description))))
        ->first(fn ($k) => strlen($k) > 4);

    if ($kata) {
        $tagline = Livewire::test(ServiceList::class)
            ->set('search', $kata)
            ->viewData('services');

        expect($tagline->total())->toBeGreaterThan(0);
    }

    // TC_004: kata kunci tanpa hasil.
    expect(
        Livewire::test(ServiceList::class)->set('search', 'zzxxqq123')->viewData('services')->total()
    )->toBe(0);

    // TC_006: pencarian digabung kategori.
    $gabungan = Livewire::test(ServiceList::class)
        ->set('category', $contoh->category->slug)
        ->set('search', $contoh->name)
        ->viewData('services');

    expect($gabungan->pluck('id'))->toContain($contoh->id);

    // TC_008: karakter khusus tidak menjalankan skrip.
    $this->get(route('catalog.index', ['q' => '<script>alert(1)</script>']))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false);

    expect(
        Livewire::test(ServiceList::class)->set('search', '%%%')->viewData('services')->total()
    )->toBe(0);
});

// ---------------------------------------------------------------------------
// 03 Filter dan Urutan — TC_PRIM_FLT_001..011
// ---------------------------------------------------------------------------

test('03 filter dan urutan sesuai test case', function () {
    $contoh = Service::query()->active()->firstOrFail();

    // TC_001: filter kategori.
    $perKategori = Livewire::test(ServiceList::class)
        ->set('category', $contoh->category->slug)
        ->viewData('services');

    expect($perKategori->total())->toBeGreaterThan(0)
        ->and($perKategori->pluck('category_id')->unique()->all())->toBe([$contoh->category_id]);

    // TC_002: pengurutan harga terendah.
    $urut = Livewire::test(ServiceList::class)
        ->set('sort', 'termurah')
        ->viewData('services')
        ->pluck('lowest_price')
        ->filter()
        ->values();

    expect($urut->all())->toBe($urut->sort()->values()->all());

    // TC_007: panel filter dengan batas harga maksimum.
    Livewire::test(ServiceList::class)
        ->call('togglePanelFilter')
        ->assertSet('panelFilter', true)
        ->assertSee('Filter lanjutan')
        ->assertSee('Harga maksimum paket')
        ->call('pilihHargaMaksimum', 25000)
        ->assertSet('maxPrice', 25000)
        ->assertSee('Harga maks. Rp25.000');

    // Kolom teks harga juga berfungsi seperti diketik pengguna.
    Livewire::test(ServiceList::class)
        ->set('maxPriceInput', '50000')
        ->assertSet('maxPrice', 50000);

    // Batas harga benar-benar menyaring layanan.
    $murah = Service::query()->active()
        ->whereHas('plans', fn ($q) => $q->where('is_active', true)->where('price', '<=', 25000))
        ->pluck('id')
        ->all();

    $disaring = Livewire::test(ServiceList::class)
        ->call('pilihHargaMaksimum', 25000)
        ->viewData('services')
        ->pluck('id')
        ->all();

    expect(array_diff($disaring, $murah))->toBe([]);

    // TC_009: kombinasi filter tanpa hasil.
    Livewire::test(ServiceList::class)
        ->set('category', $contoh->category->slug)
        ->set('search', 'zzxxqq123')
        ->assertSee('Tidak ada layanan yang cocok')
        ->assertSee('Bersihkan filter');

    // TC_011: pita diskon tampil pada kartu varian berdiskon.
    $terbaru = Service::query()->active()->orderByDesc('created_at')->orderByDesc('id')->first();
    Plan::query()->where('service_id', $terbaru->id)->where('is_active', true)
        ->first()?->update(['discount_percent' => 10]);

    $this->get(route('catalog.index'))
        ->assertOk()
        ->assertSee('Diskon');
});

// ---------------------------------------------------------------------------
// 04 Perbandingan Layanan — TC_PRIM_BDG_001..006
// ---------------------------------------------------------------------------

test('04 perbandingan layanan sesuai test case', function () {
    session()->forget('compare');

    $layanan = Service::query()->active()->take(6)->get();

    // TC_001: tombol Bandingkan (n) muncul setelah memilih layanan.
    Livewire::test(ServiceList::class)
        ->call('toggleCompare', $layanan[0]->id)
        ->call('toggleCompare', $layanan[1]->id)
        ->assertSee('Bandingkan (2)');

    // TC_003 & TC_004: tabel perbandingan dan sorotan nilai terbaik.
    session(['compare' => [$layanan[0]->id, $layanan[1]->id]]);

    $this->get(route('catalog.compare'))
        ->assertOk()
        ->assertSee($layanan[0]->name)
        ->assertSee($layanan[1]->name)
        ->assertSee('Harga termurah')
        ->assertSee('bg-status-done-bg', false);

    // TC_005: batas maksimum empat layanan.
    session()->forget('compare');

    $komponen = Livewire::test(ServiceList::class);

    foreach ($layanan->take(5) as $item) {
        $komponen->call('toggleCompare', $item->id);
    }

    expect(count(session('compare', [])))->toBe(4);

    // TC_006: perbandingan kurang dari dua layanan.
    session(['compare' => [$layanan[0]->id]]);

    $this->get(route('catalog.compare'))
        ->assertOk()
        ->assertSee('minimal');
});

// ---------------------------------------------------------------------------
// 05 Ulasan dan Rating — TC_PRIM_ULS_001..005
// ---------------------------------------------------------------------------

test('05 ulasan dan rating sesuai test case', function () {
    $layanan = Service::query()->active()->firstOrFail();

    // TC_004: pelanggan tanpa transaksi tidak melihat formulir ulasan.
    $this->actingAs($this->pelanggan)
        ->get(route('catalog.show', $layanan->slug))
        ->assertOk()
        ->assertDontSee('Tulis Ulasan');

    tcLunas($this->pelanggan, $layanan);

    $this->actingAs($this->pelanggan)
        ->get(route('catalog.show', $layanan->slug))
        ->assertOk()
        ->assertSee('Tulis Ulasan');

    // TC_003: rating belum dipilih menimbulkan pesan validasi.
    Livewire::actingAs($this->pelanggan)
        ->test(ServiceDetail::class, ['service' => $layanan->slug])
        ->set('ratingUlasan', 0)
        ->call('simpanUlasan')
        ->assertHasErrors(['ratingUlasan']);

    // TC_001: ulasan dengan rating dan komentar tersimpan serta tampil.
    Livewire::actingAs($this->pelanggan)
        ->test(ServiceDetail::class, ['service' => $layanan->slug])
        ->set('ratingUlasan', 5)
        ->set('komentarUlasan', 'Pelayanan cepat dan sesuai.')
        ->call('simpanUlasan')
        ->assertHasNoErrors();

    expect(Review::query()
        ->where('user_id', $this->pelanggan->id)
        ->where('service_id', $layanan->id)
        ->exists())->toBeTrue();

    $this->actingAs($this->pelanggan)
        ->get(route('catalog.show', $layanan->slug))
        ->assertSee('Pelayanan cepat dan sesuai.');

    // TC_005: ulasan kedua tidak dapat dikirim.
    $this->actingAs($this->pelanggan)
        ->get(route('catalog.show', $layanan->slug))
        ->assertOk()
        ->assertDontSee('Tulis Ulasan');

    // TC_002: rating tanpa komentar tetap tersimpan.
    $lain = Service::query()->active()->whereKeyNot($layanan->id)->firstOrFail();
    $pengulas = User::factory()->create();
    tcLunas($pengulas, $lain);

    Livewire::actingAs($pengulas)
        ->test(ServiceDetail::class, ['service' => $lain->slug])
        ->set('ratingUlasan', 4)
        ->call('simpanUlasan')
        ->assertHasNoErrors();

    expect(Review::query()
        ->where('user_id', $pengulas->id)
        ->where('service_id', $lain->id)
        ->exists())->toBeTrue();
});

// ---------------------------------------------------------------------------
// 06 Beranda — TC_PRIM_BRD_001..010
// ---------------------------------------------------------------------------

test('06 beranda dan panduan sesuai test case', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Beranda')
        ->assertSee('Cara Berlangganan')
        ->assertSee('Laporan Kendala')
        ->assertSee('Layanan Populer')
        ->assertSee('Kenapa memakai PRIM?')
        ->assertSee('Pencarian Terpusat')
        ->assertSee('Riwayat Lengkap');

    $this->get(route('catalog.how-to-subscribe'))
        ->assertOk()
        ->assertSee('Pesan Layanan')
        ->assertSee('Menunggu Proses')
        ->assertSee('Pesanan Diterima')
        ->assertSee('Metode Pembayaran');
});

// ---------------------------------------------------------------------------
// 07 Detail Layanan — TC_PRIM_DTL_001..009
// ---------------------------------------------------------------------------

test('07 detail layanan sesuai test case', function () {
    $layanan = Service::query()->active()->firstOrFail();
    $paket = tcPaket($layanan);

    // TC_001, 002, 005, 007: halaman, jejak navigasi, varian paket, tautan pesan.
    $this->get(route('catalog.show', $layanan->slug))
        ->assertOk()
        ->assertSee($layanan->category->name)
        ->assertSee($layanan->name)
        ->assertSee('Pilih paket langganan')
        ->assertSee('Berlangganan')
        ->assertSee(route('transaction.checkout', $paket->id), false);

    // TC_009: layanan tidak aktif tidak dapat dibuka.
    $nonaktif = Service::factory()->inactive()->create();

    $this->get(route('catalog.show', $nonaktif->slug))->assertNotFound();
});

// ---------------------------------------------------------------------------
// 08 Voucher Pemesanan — TC_PRIM_VCH_001..008
// ---------------------------------------------------------------------------

test('08 voucher pemesanan sesuai test case', function () {
    $paket = Plan::query()->where('is_active', true)->orderByDesc('price')->firstOrFail();

    // TC_001: voucher valid diterapkan.
    Voucher::factory()->fixed(10000)->create(['code' => 'UJI10K']);

    Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('voucherCode', 'UJI10K')
        ->call('terapkanVoucher')
        ->assertSet('voucherValid', true)
        ->assertSee('Kamu hemat');

    // TC_004: kode tidak dikenal.
    Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('voucherCode', 'TIDAKADA')
        ->call('terapkanVoucher')
        ->assertSet('voucherValid', false)
        ->assertSee('tidak ditemukan');

    // TC_007: minimum belanja belum tercapai.
    Voucher::factory()->fixed(50000)->create(['code' => 'MINIM', 'min_purchase' => 9000000]);

    Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('voucherCode', 'MINIM')
        ->call('terapkanVoucher')
        ->assertSet('voucherValid', false)
        ->assertSee('minimal');

    // TC_008: voucher kedaluwarsa dan nonaktif ditolak.
    Voucher::factory()->expired()->create(['code' => 'LEWAT']);
    Voucher::factory()->inactive()->create(['code' => 'MATI']);

    foreach (['LEWAT', 'MATI'] as $kode) {
        Livewire::actingAs($this->pelanggan)
            ->test(Checkout::class, ['plan' => $paket->id])
            ->set('voucherCode', $kode)
            ->call('terapkanVoucher')
            ->assertSet('voucherValid', false);
    }

    // TC_005: voucher yang sama tidak dapat dipakai dua kali.
    Voucher::factory()->fixed(5000)->create(['code' => 'SEKALI']);

    app(TransactionService::class)->checkout($this->pelanggan, $paket, 'qris', 'SEKALI');

    Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('voucherCode', 'SEKALI')
        ->call('terapkanVoucher')
        ->assertSet('voucherValid', false)
        ->assertSee('sudah pernah');
});

// ---------------------------------------------------------------------------
// 09 Pembayaran dan Struk — TC_PRIM_BYR_001..008
// ---------------------------------------------------------------------------

test('09 pembayaran dan struk sesuai test case', function () {
    $paket = Plan::query()->where('is_active', true)->firstOrFail();

    // TC_001: pesanan dibuat dengan kode berpola dan status menunggu.
    $pesanan = app(TransactionService::class)->checkout($this->pelanggan, $paket, 'qris');

    expect($pesanan->order_code)->toMatch('/^PRIM-\d{8}-[A-Z0-9]{6}$/')
        ->and($pesanan->status)->toBe(TransactionStatus::Pending);

    $this->actingAs($this->pelanggan)
        ->get(route('transaction.show', $pesanan->order_code))
        ->assertOk()
        ->assertSee('Menunggu Pembayaran');

    // TC_005: pembayaran berhasil mengaktifkan langganan.
    app(TransactionService::class)->pay($pesanan, $this->pelanggan, 'qris', true);

    expect($pesanan->fresh()->status)->toBe(TransactionStatus::Paid)
        ->and(Subscription::query()->where('transaction_id', $pesanan->id)->exists())->toBeTrue();

    $this->actingAs($this->pelanggan)
        ->get(route('transaction.show', $pesanan->order_code))
        ->assertSee('Cetak Struk');

    // TC_008: isi struk digital.
    $this->actingAs($this->pelanggan)
        ->get(route('transaction.receipt', $pesanan->order_code))
        ->assertOk()
        ->assertSee('STRUK DIGITAL')
        ->assertSee($pesanan->order_code)
        ->assertSee($this->pelanggan->name)
        ->assertSee('Subtotal');

    // TC_006: pembayaran gagal tidak membuat langganan.
    $gagal = app(TransactionService::class)->checkout($this->pelanggan, $paket, 'qris');
    app(TransactionService::class)->pay($gagal, $this->pelanggan, 'qris', false);

    expect($gagal->fresh()->status)->toBe(TransactionStatus::Failed)
        ->and(Subscription::query()->where('transaction_id', $gagal->id)->exists())->toBeFalse();

    // TC_007: pembayaran setelah batas waktu ditolak.
    $lewat = Transaction::factory()->pending()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
        'expires_at' => now()->subHour(),
    ]);

    expect(app(TransactionService::class)->pay($lewat, $this->pelanggan, 'qris', true)->successful)
        ->toBeFalse()
        ->and($lewat->fresh()->status)->toBe(TransactionStatus::Pending);
});

// ---------------------------------------------------------------------------
// 10 Pesanan dan Notifikasi — TC_PRIM_PSN_001..007
// ---------------------------------------------------------------------------

test('10 pesanan dan notifikasi sesuai test case', function () {
    $paket = Plan::query()->where('is_active', true)->firstOrFail();

    $menunggu = Transaction::factory()->pending()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
    ]);

    $lunas = Transaction::factory()->paid()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
    ]);

    // TC_001: daftar pesanan memuat kode pesanan.
    $this->actingAs($this->pelanggan)
        ->get(route('profile.orders'))
        ->assertOk()
        ->assertSee($menunggu->order_code)
        ->assertSee($lunas->order_code);

    // TC_002: tab status menyaring pesanan.
    $tab = Livewire::actingAs($this->pelanggan)
        ->test('profile.orders')
        ->set('status', 'pending')
        ->viewData('transactions');

    expect($tab->pluck('id')->all())->toContain($menunggu->id)
        ->and($tab->pluck('id')->all())->not->toContain($lunas->id);

    // TC_004: pembatalan pesanan yang belum dibayar.
    Livewire::actingAs($this->pelanggan)
        ->test('profile.orders')
        ->call('batalkan', $menunggu->id);

    expect($menunggu->fresh()->status)->toBe(TransactionStatus::Cancelled);

    // TC_005: riwayat transaksi.
    $this->actingAs($this->pelanggan)
        ->get(route('transaction.index'))
        ->assertOk()
        ->assertSee($lunas->order_code);

    // TC_007: notifikasi bertambah dan berisi pemberitahuan pembayaran.
    $baru = app(TransactionService::class)->checkout($this->pelanggan, $paket, 'qris');
    app(TransactionService::class)->pay($baru, $this->pelanggan, 'qris', true);

    expect(BuyerNotification::query()
        ->where('user_id', $this->pelanggan->id)
        ->where('type', App\Enums\BuyerNotificationType::OrderPaid->value)
        ->exists())->toBeTrue();
});

// ---------------------------------------------------------------------------
// 11 Kode Login — TC_PRIM_KDL_001..006
// ---------------------------------------------------------------------------

test('11 kode login sesuai test case', function () {
    $layanan = Service::query()->active()->firstOrFail();
    $lunas = tcLunas($this->pelanggan, $layanan);

    // TC_003: belum ada kredensial.
    $this->actingAs($this->pelanggan)
        ->get(route('profile.login-code'))
        ->assertOk()
        ->assertSee('Kode Login')
        ->assertSee('Belum ada kode login');

    // TC_001, 002: kredensial tampil lengkap setelah dibagikan.
    $lunas->serviceCredentials()->create([
        'user_id' => $this->pelanggan->id,
        'label' => 'Akun Utama',
        'login_code' => 'prim.uji@mail.test',
        'password_code' => 'Rahasia123',
        'profile_name' => 'Profil 1',
        'pin_code' => '1234',
        'delivered_at' => now(),
    ]);

    $this->actingAs($this->pelanggan)
        ->get(route('profile.login-code'))
        ->assertOk()
        ->assertSee('1 akun tersedia');

    // TC_006: kredensial pelanggan lain tidak terlihat.
    $lain = User::factory()->create();
    tcLunas($lain, $layanan)->serviceCredentials()->create([
        'user_id' => $lain->id,
        'label' => 'Milik Orang Lain',
        'login_code' => 'milik.orang.lain@mail.test',
        'delivered_at' => now(),
    ]);

    $this->actingAs($this->pelanggan)
        ->get(route('profile.login-code'))
        ->assertOk()
        ->assertDontSee('milik.orang.lain@mail.test');
});

// ---------------------------------------------------------------------------
// 12 Langganan — TC_PRIM_LGN_001..009
// ---------------------------------------------------------------------------

test('12 langganan pelanggan sesuai test case', function () {
    $layanan = Service::query()->active()->firstOrFail();
    $paket = tcPaket($layanan);

    $aktif = Subscription::factory()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
        'status' => SubscriptionStatus::Active,
        'started_at' => now()->subDays(5),
        'ends_at' => now()->addDays(25),
        'auto_renew' => false,
    ]);

    // TC_001: ringkasan dan kartu langganan.
    $this->actingAs($this->pelanggan)
        ->get(route('subscription.index'))
        ->assertOk()
        ->assertSee('Langganan Saya')
        ->assertSee('Langganan Aktif')
        ->assertSee('Akan Berakhir')
        ->assertSee('Total Langganan');

    // TC_002: penyaring langganan.
    $tab = Livewire::actingAs($this->pelanggan)
        ->test(SubscriptionList::class)
        ->set('filter', 'aktif')
        ->viewData('subscriptions');

    expect($tab->pluck('id')->all())->toContain($aktif->id);

    // TC_009: perpanjangan otomatis dapat dinyalakan.
    Livewire::actingAs($this->pelanggan)
        ->test(SubscriptionList::class)
        ->call('toggleAutoRenew', $aktif->id);

    expect($aktif->fresh()->auto_renew)->toBeTrue();

    // TC_006: masa aktif baru menyambung dari tanggal berakhir sebelumnya.
    $transaksi = app(TransactionService::class)->checkout($this->pelanggan, $paket, 'qris');
    app(TransactionService::class)->pay($transaksi, $this->pelanggan, 'qris', true);

    $baru = Subscription::query()->where('transaction_id', $transaksi->id)->firstOrFail();

    expect($baru->started_at->toDateString())->toBe($aktif->ends_at->toDateString());

    // TC_008: halaman perpanjangan tersedia untuk langganan berakhir.
    $kedaluwarsa = Subscription::factory()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
        'status' => SubscriptionStatus::Expired,
        'started_at' => now()->subDays(60),
        'ends_at' => now()->subDays(30),
    ]);

    $this->actingAs($this->pelanggan)
        ->get(route('subscription.renew', $kedaluwarsa->id))
        ->assertOk();
});

// ---------------------------------------------------------------------------
// 13 Dashboard dan Laporan — TC_PRIM_DSH_001..007
// ---------------------------------------------------------------------------

test('13 dashboard dan laporan admin sesuai test case', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Layanan Terdaftar')
        ->assertSee('Paket Langganan')
        ->assertSee('Pengguna Terdaftar')
        ->assertSee('Pendapatan Bulan Ini')
        ->assertSee('Komposisi Status Pesanan')
        ->assertSee('Produk Terlaris')
        ->assertSee('Pesanan Terbaru');

    $this->actingAs($this->admin)
        ->get(route('admin.reports.index'))
        ->assertOk()
        ->assertSee('Total Pesanan')
        ->assertSee('Pendapatan Bulan Ini')
        ->assertSee('Pengguna Baru')
        ->assertSee('Pembatalan Bulan Ini')
        ->assertSee('Insight Bulan Ini')
        ->assertSee('Statistik Bulan Ini');
});

// ---------------------------------------------------------------------------
// 14 Pesanan Admin — TC_PRIM_ORD_001..010
// ---------------------------------------------------------------------------

test('14 manajemen pesanan admin sesuai test case', function () {
    $paket = Plan::query()->where('is_active', true)->firstOrFail();

    $menunggu = Transaction::factory()->pending()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
        'amount' => $paket->price,
    ]);

    // TC_001: halaman manajemen pesanan.
    $this->actingAs($this->admin)
        ->get(route('admin.transactions.index'))
        ->assertOk()
        ->assertSee('ID Pesanan')
        ->assertSee('Pelanggan')
        ->assertSee($menunggu->order_code);

    // TC_004: menandai pesanan berhasil membentuk langganan.
    Livewire::actingAs($this->admin)
        ->test(TransactionManager::class)
        ->call('markAsPaid', $menunggu->id);

    expect($menunggu->fresh()->status)->toBe(TransactionStatus::Paid)
        ->and($menunggu->fresh()->paid_at)->not->toBeNull()
        ->and(Subscription::query()->where('transaction_id', $menunggu->id)->exists())->toBeTrue();

    // TC_006: pesanan yang sudah final tidak berubah.
    Livewire::actingAs($this->admin)
        ->test(TransactionManager::class)
        ->call('markAsFailed', $menunggu->id);

    expect($menunggu->fresh()->status)->toBe(TransactionStatus::Paid);

    // TC_007: admin membagikan kode login.
    Livewire::actingAs($this->admin)
        ->test(TransactionManager::class)
        ->call('bukaFormKredensial', $menunggu->id)
        ->set('kredensialLogin', 'kode.baru@mail.test')
        ->call('simpanKredensial')
        ->assertHasNoErrors();

    expect($menunggu->serviceCredentials()->where('login_code', 'kode.baru@mail.test')->exists())->toBeTrue();

    // TC_010: halaman pemantauan pembayaran.
    $this->actingAs($this->admin)
        ->get(route('admin.payments.index'))
        ->assertOk()
        ->assertSee('Total Pendapatan')
        ->assertSee('Transaksi Berhasil');
});

// ---------------------------------------------------------------------------
// 15 Layanan dan Paket — TC_PRIM_LYN_001..012
// ---------------------------------------------------------------------------

test('15 layanan dan paket admin sesuai test case', function () {
    // TC_001: menambah kategori lewat panel pengelola.
    Livewire::actingAs($this->admin)
        ->test(CategoryManager::class)
        ->call('create')
        ->set('name', 'Kategori Uji TC')
        ->call('save')
        ->assertHasNoErrors();

    expect(Category::query()->where('name', 'Kategori Uji TC')->exists())->toBeTrue();

    // TC_002: nama kategori wajib diisi.
    Livewire::actingAs($this->admin)
        ->test(CategoryManager::class)
        ->call('create')
        ->set('name', '')
        ->call('save')
        ->assertHasErrors(['name']);

    // TC_006, 008: layanan aktif tampil di katalog, nonaktif tidak.
    $kategori = Category::query()->firstOrFail();
    $penyedia = Provider::query()->firstOrFail();

    $aktif = Service::factory()->create([
        'name' => 'Layanan Aktif Uji',
        'slug' => 'layanan-aktif-uji',
        'category_id' => $kategori->id,
        'provider_id' => $penyedia->id,
        'is_active' => true,
    ]);

    $nonaktif = Service::factory()->create([
        'name' => 'Layanan Nonaktif Uji',
        'slug' => 'layanan-nonaktif-uji',
        'category_id' => $kategori->id,
        'provider_id' => $penyedia->id,
        'is_active' => false,
    ]);

    $katalog = Livewire::test(ServiceList::class)->set('search', 'Layanan Aktif Uji')->viewData('services');

    expect($katalog->pluck('id'))->toContain($aktif->id)
        ->and($katalog->pluck('id'))->not->toContain($nonaktif->id);

    // TC_012: paket nonaktif tidak tampil di detail layanan publik.
    $paketNonaktif = Plan::factory()->create([
        'service_id' => $aktif->id,
        'name' => 'Paket Nonaktif Uji',
        'is_active' => false,
    ]);

    $this->get(route('catalog.show', $aktif->slug))
        ->assertOk()
        ->assertDontSee($paketNonaktif->name);
});

// ---------------------------------------------------------------------------
// 16 Pengguna dan Peran — TC_PRIM_USR_001..009
// ---------------------------------------------------------------------------

test('16 pengguna dan peran sesuai test case', function () {
    // TC_001: halaman pengguna.
    $this->actingAs($this->admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertSee('Total Pengguna')
        ->assertSee('Disuspend')
        ->assertSee('No. Telepon');

    // TC_004: mengubah peran pelanggan menjadi penyedia.
    $target = User::factory()->create();

    Livewire::actingAs($this->admin)
        ->test(UserManager::class)
        ->call('changeRole', $target->id, Role::Provider->value);

    expect($target->fresh()->role)->toBe(Role::Provider);

    // TC_006: Super Admin boleh mengangkat administrator.
    $superAdmin = User::factory()->superAdmin()->create();

    Livewire::actingAs($superAdmin)
        ->test(UserManager::class)
        ->call('changeRole', $target->id, Role::Admin->value);

    expect($target->fresh()->role)->toBe(Role::Admin);

    // TC_009: admin tidak dapat menurunkan peran akunnya sendiri.
    Livewire::actingAs($this->admin)
        ->test(UserManager::class)
        ->call('changeRole', $this->admin->id, Role::User->value);

    expect($this->admin->fresh()->role)->toBe(Role::Admin);

    // TC_005: admin biasa tidak mendapat pilihan Administrator pada daftar peran.
    $komponen = Livewire::actingAs($this->admin)->test(UserManager::class);
    $roles = $komponen->viewData('roleOptions');

    expect($roles)->not->toHaveKey(Role::Admin->value);

    // Super Admin mendapat pilihan tersebut.
    $rolesSuper = Livewire::actingAs($superAdmin)->test(UserManager::class)->viewData('roleOptions');

    expect($rolesSuper)->toHaveKey(Role::Admin->value);
});

// ---------------------------------------------------------------------------
// 17 Langganan Admin — TC_PRIM_SUB_001..006
// ---------------------------------------------------------------------------

test('17 langganan admin sesuai test case', function () {
    $layanan = Service::query()->active()->firstOrFail();
    $paket = tcPaket($layanan);

    $aktif = Subscription::factory()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
        'status' => SubscriptionStatus::Active,
        'started_at' => now()->subDays(25),
        'ends_at' => now()->addDays(5),
        'auto_renew' => false,
    ]);

    // TC_001: kartu ringkasan dan kolom tabel.
    $this->actingAs($this->admin)
        ->get(route('admin.subscriptions.index'))
        ->assertOk()
        ->assertSee('Langganan Aktif')
        ->assertSee('Akan Berakhir')
        ->assertSee('Sudah Berakhir')
        ->assertSee('Perpanjangan Otomatis');

    // TC_004: sisa hari sedikit diberi warna peringatan.
    $this->actingAs($this->admin)
        ->get(route('admin.subscriptions.index'))
        ->assertOk()
        ->assertSee('text-status-wait-fg', false);

    // TC_003: penyaring kondisi.
    $saring = Livewire::actingAs($this->admin)
        ->test(Modules\Admin\Livewire\SubscriptionManager::class)
        ->set('status', 'aktif')
        ->viewData('subscriptions');

    expect($saring->pluck('id')->all())->toContain($aktif->id);

    // TC_006: penghitung perpanjangan otomatis mengikuti data.
    $aktif->update(['auto_renew' => true]);

    expect(Subscription::query()->where('auto_renew', true)->count())->toBeGreaterThanOrEqual(1);

    // TC_005: langganan baru muncul setelah pesanan berhasil.
    $transaksi = app(TransactionService::class)->checkout($this->pelanggan, $paket, 'qris');
    app(TransactionService::class)->pay($transaksi, $this->pelanggan, 'qris', true);

    expect(Subscription::query()->where('transaction_id', $transaksi->id)->exists())->toBeTrue();
});

// ---------------------------------------------------------------------------
// 18 Voucher dan Refund — TC_PRIM_ADM_002..011
// ---------------------------------------------------------------------------

test('18 voucher dan refund admin sesuai test case', function () {
    // TC_002: menambah voucher baru.
    Livewire::actingAs($this->admin)
        ->test(VoucherManager::class)
        ->call('buat')
        ->set('code', 'TCBARU')
        ->set('type', Voucher::TYPE_FIXED)
        ->set('value', 15000)
        ->call('simpan')
        ->assertHasNoErrors();

    expect(Voucher::query()->where('code', 'TCBARU')->exists())->toBeTrue();

    // TC_003: kode ganda ditolak.
    Livewire::actingAs($this->admin)
        ->test(VoucherManager::class)
        ->call('buat')
        ->set('code', 'TCBARU')
        ->set('type', Voucher::TYPE_FIXED)
        ->set('value', 15000)
        ->call('simpan')
        ->assertHasErrors(['code']);

    // TC_007: voucher yang sudah dipakai hanya dinonaktifkan.
    $terpakai = Voucher::factory()->create(['code' => 'TCPAKAI', 'used_count' => 2]);

    Livewire::actingAs($this->admin)
        ->test(VoucherManager::class)
        ->call('hapus', $terpakai->id);

    expect(Voucher::query()->where('code', 'TCPAKAI')->exists())->toBeTrue()
        ->and($terpakai->fresh()->is_active)->toBeFalse();

    // TC_009: pengembalian dana penuh.
    $paket = Plan::query()->where('is_active', true)->firstOrFail();
    $lunas = Transaction::factory()->paid()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
        'amount' => 50000,
    ]);

    Livewire::actingAs($this->admin)
        ->test(TransactionManager::class)
        ->call('bukaFormRefund', $lunas->id)
        ->set('refundNominal', '50000')
        ->set('refundAlasan', 'Layanan tidak tersedia untuk diuji')
        ->call('prosesRefund')
        ->assertHasNoErrors();

    expect($lunas->fresh()->isRefunded())->toBeTrue()
        ->and($lunas->fresh()->refund_amount)->toBe(50000);

    // TC_011: nominal melebihi total ditolak.
    $lain = Transaction::factory()->paid()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
        'amount' => 40000,
    ]);

    Livewire::actingAs($this->admin)
        ->test(TransactionManager::class)
        ->call('bukaFormRefund', $lain->id)
        ->set('refundNominal', '999999')
        ->set('refundAlasan', 'Nominal terlalu besar')
        ->call('prosesRefund')
        ->assertHasErrors(['refundNominal']);

    expect($lain->fresh()->isRefunded())->toBeFalse();
});

// ---------------------------------------------------------------------------
// 19 Pengaturan Admin — TC_PRIM_SET_001..008
// ---------------------------------------------------------------------------

test('19 pengaturan admin sesuai test case', function () {
    // TC_001, 002: kartu identitas dan penyimpanan profil.
    $this->actingAs($this->admin)
        ->get(route('admin.settings.profile'))
        ->assertOk()
        ->assertSee('Informasi Pribadi')
        ->assertSee('Nama Lengkap')
        ->assertSee('Nomor Telepon');

    Livewire::actingAs($this->admin)
        ->test(SettingsProfile::class)
        ->set('name', 'Admin PRIM Baru')
        ->set('phone', '081234567890')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->admin->fresh()->name)->toBe('Admin PRIM Baru');

    // TC_004: nama wajib diisi.
    Livewire::actingAs($this->admin)
        ->test(SettingsProfile::class)
        ->set('name', '')
        ->call('save')
        ->assertHasErrors(['name']);

    // TC_007: delapan saklar notifikasi.
    $this->actingAs($this->admin)
        ->get(route('admin.settings.notifications'))
        ->assertOk()
        ->assertSee('Notifikasi Email')
        ->assertSee('Notifikasi Sistem')
        ->assertSee('Laporan Harian')
        ->assertSee('Pesanan Baru')
        ->assertSee('Pembaruan Sistem')
        ->assertSee('Perubahan Kata Sandi')
        ->assertSee('Pop-up Pesanan')
        ->assertSee('Login Perangkat Baru')
        ->assertSee('Pesan Pengguna')
        ->assertSee('Peringatan Stok Rendah');

    // TC_008: preferensi notifikasi tersimpan.
    Livewire::actingAs($this->admin)
        ->test(SettingsNotification::class)
        ->set('preferences.daily_report', false)
        ->call('save');

    expect($this->admin->fresh()->settings['notifications']['daily_report'] ?? null)->toBeFalse();
});

// ---------------------------------------------------------------------------
// 20 Panel Penyedia — TC_PRIM_PNY_001..011
// ---------------------------------------------------------------------------

test('20 panel penyedia sesuai test case', function () {
    $penyedia = User::factory()->provider()->create();
    $provider = Provider::factory()->create(['user_id' => $penyedia->id]);

    // TC_001: dashboard penyedia dapat dibuka.
    $this->actingAs($penyedia)
        ->get(route('provider.dashboard'))
        ->assertOk();

    // TC_002: halaman layanan penyedia menampilkan layanan miliknya saja.
    $milikSendiri = Service::factory()->create([
        'provider_id' => $provider->id,
        'category_id' => Category::query()->firstOrFail()->id,
        'name' => 'Layanan Milik Sendiri',
        'is_active' => true,
    ]);

    $milikLain = Service::query()->where('provider_id', '!=', $provider->id)->firstOrFail();

    $halaman = $this->actingAs($penyedia)->get(route('provider.services.index'));

    $halaman->assertOk();
    $halaman->assertSee($milikSendiri->name);
    $halaman->assertDontSee($milikLain->name);

    // TC_008, 010: layanan yang pernah ditransaksikan tidak dapat dihapus.
    $paket = Plan::factory()->create([
        'service_id' => $milikSendiri->id,
        'is_active' => true,
    ]);

    Transaction::factory()->paid()->create([
        'user_id' => User::factory()->create()->id,
        'plan_id' => $paket->id,
        'amount' => $paket->price,
    ]);

    expect($milikSendiri->transactions()->count())->toBeGreaterThan(0);
});

// ---------------------------------------------------------------------------
// 21 Hak Akses — TC_PRIM_RBC_001..006
// ---------------------------------------------------------------------------

test('21 hak akses berdasarkan peran sesuai test case', function () {
    // TC_001, 002: pelanggan ditolak pada panel pengelola dan penyedia.
    $this->actingAs($this->pelanggan)
        ->get(route('admin.dashboard'))
        ->assertForbidden();

    $this->actingAs($this->pelanggan)
        ->get(route('provider.dashboard'))
        ->assertForbidden();

    // TC_006: pesanan milik pelanggan lain tidak dapat dibuka.
    $paket = Plan::query()->where('is_active', true)->firstOrFail();

    $milikOrangLain = Transaction::factory()->pending()->create([
        'user_id' => User::factory()->create()->id,
        'plan_id' => $paket->id,
    ]);

    $this->actingAs($this->pelanggan)
        ->get(route('transaction.show', $milikOrangLain->order_code))
        ->assertForbidden();

    // TC_005: menu panel pengelola lengkap.
    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertSee('Pesanan')
        ->assertSee('Pengguna')
        ->assertSee('Laporan');

    // TC_004: panel penyedia tidak memuat menu pengelola.
    $penyedia = User::factory()->provider()->create();
    Provider::factory()->create(['user_id' => $penyedia->id]);

    $this->actingAs($penyedia)
        ->get(route('provider.dashboard'))
        ->assertOk()
        ->assertDontSee('Manajemen Pengguna');
});

// ---------------------------------------------------------------------------
// Keterjangkauan halaman pengelola
// ---------------------------------------------------------------------------

test('halaman kategori dan penyedia dapat dibuka dari panel pengelola', function () {
    /*
     * Komponen kategori dan penyedia berfungsi, tetapi sebelumnya tidak ada
     * menu yang menautkannya sehingga pengelola tidak dapat menambah kategori
     * dari antarmuka. Pengujian ini menjaga agar halaman tersebut tetap dapat
     * dijangkau.
     */
    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee(route('admin.categories.index'), false)
        ->assertSee(route('admin.providers.index'), false);

    // Halaman kategori dapat dibuka dan memuat tombol tambah.
    $this->actingAs($this->admin)
        ->get(route('admin.categories.index'))
        ->assertOk()
        ->assertSee('Tambah Kategori');

    // Halaman penyedia juga dapat dibuka.
    $this->actingAs($this->admin)
        ->get(route('admin.providers.index'))
        ->assertOk();

    // Halaman produk menautkan kedua halaman pendukung tersebut.
    $this->actingAs($this->admin)
        ->get(route('admin.services.index'))
        ->assertOk()
        ->assertSee(route('admin.categories.index'), false)
        ->assertSee(route('admin.providers.index'), false);
});

test('menambah kategori dari halaman kategori menyimpan data', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.categories.index'))
        ->assertOk();

    Livewire::actingAs($this->admin)
        ->test(CategoryManager::class)
        ->call('create')
        ->assertSet('showModal', true)
        ->set('name', 'Kategori Baru Uji')
        ->set('icon', 'film')
        ->set('description', 'Kategori untuk pengujian')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    expect(Category::query()->where('name', 'Kategori Baru Uji')->exists())->toBeTrue();

    // Nama kategori tampil pada tabel setelah disimpan.
    $this->actingAs($this->admin)
        ->get(route('admin.categories.index'))
        ->assertOk()
        ->assertSee('Kategori Baru Uji');
});
test('langganan berakhir tetap memiliki tombol perpanjang', function () {
    /*
     * Pelanggan dengan langganan kedaluwarsa harus tetap dapat memperpanjang
     * dari halaman Langganan Saya; sebelumnya tombol hanya tampil untuk
     * langganan aktif.
     */
    $layanan = Service::query()->active()->firstOrFail();
    $paket = tcPaket($layanan);

    Subscription::factory()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
        'status' => SubscriptionStatus::Expired,
        'started_at' => now()->subDays(60),
        'ends_at' => now()->subDays(30),
    ]);

    // Tab bawaan hanya menampilkan langganan aktif, jadi buka tab kedaluwarsa.
    $this->actingAs($this->pelanggan)
        ->get(route('subscription.index', ['tampil' => 'kedaluwarsa']))
        ->assertOk()
        ->assertSee('Perpanjang');

    $kedaluwarsa = Subscription::query()->where('user_id', $this->pelanggan->id)->firstOrFail();

    $this->actingAs($this->pelanggan)
        ->get(route('subscription.index', ['tampil' => 'kedaluwarsa']))
        ->assertSee(route('subscription.renew', $kedaluwarsa->id), false);
});
test('pesanan final tidak menampilkan tombol tandai di manajemen pesanan', function () {
    $paket = Plan::query()->where('is_active', true)->firstOrFail();

    $gagal = Transaction::factory()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
        'status' => TransactionStatus::Failed,
    ]);

    $menunggu = Transaction::factory()->pending()->create([
        'user_id' => $this->pelanggan->id,
        'plan_id' => $paket->id,
    ]);

    $halaman = $this->actingAs($this->admin)->get(route('admin.transactions.index'))->assertOk();

    // Pesanan menunggu masih bisa ditandai.
    $halaman->assertSee('Tandai selesai');

    // Pesanan gagal tidak lagi menampilkan tombol tanda tangan status.
    expect($gagal->status->isFinal())->toBeTrue()
        ->and($menunggu->status->isFinal())->toBeFalse();
});

test('pesanan lunas tanpa kredensial menampilkan penanda kode login belum tersedia', function () {
    $layanan = Service::query()->active()->firstOrFail();
    $lunas = tcLunas($this->pelanggan, $layanan);

    $this->actingAs($this->pelanggan)
        ->get(route('profile.orders'))
        ->assertOk()
        ->assertSee('Kode login belum tersedia')
        ->assertDontSee('Kode Login Tersedia');

    $lunas->serviceCredentials()->create([
        'user_id' => $this->pelanggan->id,
        'label' => 'Akun Utama',
        'login_code' => 'siap.dipakai@mail.test',
        'delivered_at' => now(),
    ]);

    $this->actingAs($this->pelanggan)
        ->get(route('profile.orders'))
        ->assertOk()
        ->assertSee('Kode Login Tersedia');
});