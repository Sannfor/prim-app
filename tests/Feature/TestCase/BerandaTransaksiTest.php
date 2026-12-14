<?php

use App\Enums\BuyerNotificationType;
use App\Enums\TransactionStatus;
use App\Livewire\BuyerNotificationBell;
use App\Models\BuyerNotification;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Voucher;
use App\Services\TransactionService;
use App\Support\PrimAsset;
use Database\Seeders\CatalogSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Catalog\Livewire\ServiceList;
use Modules\Transaction\Livewire\Checkout;
use Modules\Transaction\Livewire\TransactionDetail;
use Modules\Transaction\Livewire\TransactionHistory;
use PHPUnit\Framework\Assert as PhpUnitAssert;

/*
|--------------------------------------------------------------------------
| Test case resmi PRIM — fitur 06 sampai 10
|--------------------------------------------------------------------------
|
| Satu pengujian untuk setiap test case pada dokumen resmi:
|   06 Beranda            — TC_PRIM_BRD_001, 004, 006, 009, 010
|   07 Detail Layanan     — TC_PRIM_DTL_001, 002, 005, 007, 009
|   08 Voucher Pemesanan  — TC_PRIM_VCH_001, 004, 005, 007, 008
|   09 Pembayaran & Struk — TC_PRIM_BYR_001, 005, 006, 007, 008
|   10 Pesanan & Notifikasi — TC_PRIM_PSN_001, 002, 004, 005, 007
|
| Setiap pengujian memeriksa data pada basis data, teks yang tampil, atau
| keadaan komponen sesuai kolom "Harapan" pada dokumen test case, bukan
| sekadar status HTTP 200.
|
*/

beforeEach(function () {
    $this->seed(CatalogSeeder::class);

    $this->pelanggan = User::factory()->create();
});

/**
 * Paket uji berharga tertentu pada layanan Netflix.
 *
 * Dokumen voucher dan pembayaran memakai paket Rp95.000, sehingga paket dibuat
 * eksplisit agar nominal pada pengujian tidak bergantung pada isi seeder.
 */
function brd_paket(int $harga = 95000): Plan
{
    $layanan = Service::query()->where('slug', 'netflix')->firstOrFail();

    return Plan::factory()->create([
        'service_id' => $layanan->id,
        'name' => 'Paket Uji',
        'variant_group' => 'Paket Uji',
        'price' => $harga,
        'compare_at_price' => null,
        'discount_percent' => 0,
        'duration_days' => 30,
        'periods_label' => '1 bln',
        'max_devices' => 2,
        'features' => ['Akun legal bergaransi', 'Dukungan melalui WhatsApp'],
        'is_active' => true,
        'is_preorder' => false,
        'stock' => 0,
    ]);
}

/**
 * Pesanan milik seorang pelanggan pada status tertentu.
 *
 * @param  array<string, mixed>  $atribut
 */
function brd_pesanan(User $user, Plan $plan, TransactionStatus $status, array $atribut = []): Transaction
{
    return Transaction::factory()->create(array_merge([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'subtotal_amount' => $plan->price,
        'discount_amount' => 0,
        'amount' => $plan->price,
        'status' => $status,
        'payment_method' => 'qris',
        'payment_method_label' => 'QRIS (semua aplikasi)',
        'paid_at' => $status->isSuccessful() ? now()->subHour() : null,
    ], $atribut));
}

/**
 * Pastikan sebuah nilai tampil berdekatan dengan labelnya pada HTML halaman.
 */
function brd_dekat(string $html, string $penanda, string $harapan, int $radius = 300): void
{
    $posisi = mb_strpos($html, $penanda);

    PhpUnitAssert::assertNotFalse($posisi, "Teks '{$penanda}' tidak ditemukan pada halaman.");

    $sekitar = mb_substr($html, max(0, $posisi - $radius), $radius * 2);

    expect($sekitar)->toContain($harapan);
}

/**
 * Pastikan teks tertentu berada di dalam elemen yang memakai kelas CSS tertentu.
 *
 * Dipakai untuk membuktikan warna lencana status dan pesan kesalahan (merah,
 * kuning, hijau), bukan hanya keberadaan kelas itu di suatu tempat pada halaman.
 */
function brd_kelas(string $html, string $penanda, string $kelas): void
{
    $posisi = mb_strpos($html, $penanda);

    PhpUnitAssert::assertNotFalse($posisi, "Teks '{$penanda}' tidak ditemukan pada halaman.");

    // Seluruh tag pembuka sebelum teks; yang terakhir adalah elemen pembungkusnya.
    preg_match_all('/<([a-zA-Z][a-zA-Z0-9-]*)(\s[^>]*)?>/s', mb_substr($html, 0, $posisi), $cocok, PREG_SET_ORDER);

    $pembungkus = null;

    foreach (array_reverse($cocok) as $tag) {
        $nama = strtolower($tag[1]);
        $atribut = $tag[2] ?? '';

        // Lewati elemen gambar di dalam ikon dan tag mandiri.
        if (in_array($nama, [
            'svg', 'path', 'g', 'defs', 'rect', 'circle', 'line', 'polyline',
            'polygon', 'use', 'img', 'input', 'br', 'hr', 'meta', 'link',
        ], true)) {
            continue;
        }

        if (str_ends_with(rtrim($atribut), '/')) {
            continue;
        }

        $pembungkus = $tag[0];

        break;
    }

    PhpUnitAssert::assertNotNull($pembungkus, "Elemen pembungkus untuk '{$penanda}' tidak ditemukan.");

    expect($pembungkus)->toContain($kelas);
}

// ===========================================================================
// 06 — Beranda
// ===========================================================================

test('TC_PRIM_BRD_001 beranda menampilkan navigasi dan hero', function () {
    $halaman = $this->get(route('home'))->assertOk();
    $html = $halaman->getContent();

    // --- Bilah navigasi: menu Beranda, Layanan, Cara Berlangganan, Laporan
    // Kendala, dan tombol Login.
    $header = Str::between($html, '<header', '</header>');

    expect($header)->not->toBe('')
        ->and($header)->toContain('>Beranda</a>')
        ->and($header)->toContain('>Layanan</a>')
        ->and($header)->toContain('>Cara Berlangganan</a>')
        ->and($header)->toContain('>Laporan Kendala</a>')
        ->and($header)->toContain(route('home'))
        ->and($header)->toContain(route('catalog.index'))
        ->and($header)->toContain(route('catalog.how-to-subscribe'))
        ->and($header)->toContain(route('support.report'))
        ->and($header)->toContain(route('login'));

    $halaman->assertSee('Login');

    // --- Bagian hero.
    $halaman->assertSee('Satu Platform, Semua Layanan Premium Favoritmu')
        ->assertSee('Langsung cek pilihan layanan di PRIM sekarang juga!')
        ->assertSee('Lihat Layanan')
        ->assertSee('Cara berlangganan')
        ->assertSee('Ilustrasi pengguna layanan premium PRIM');

    $hero = Str::between($html, 'Satu Platform, Semua Layanan Premium Favoritmu', 'Layanan Populer');

    expect($hero)
        ->toContain(route('catalog.index'))              // tombol "Lihat Layanan"
        ->toContain(route('catalog.how-to-subscribe'))   // tautan "Cara berlangganan"
        ->toContain('Lihat Layanan')
        ->toContain('Cara berlangganan');

    // Ilustrasi hero benar-benar tertaut pada berkas asetnya.
    $ilustrasi = PrimAsset::figma('hero-beranda');

    expect($ilustrasi)->not->toBeNull()
        ->and($hero)->toContain($ilustrasi);
});

test('TC_PRIM_BRD_004 beranda menampilkan delapan kartu layanan populer', function () {
    $halaman = $this->get(route('home'))->assertOk();
    $html = $halaman->getContent();

    $halaman->assertSee('Layanan Populer');

    // Tepat delapan kartu pada bagian "Layanan Populer".
    expect(substr_count($html, 'prim-service-card'))->toBe(8);

    $kartu = collect(explode('prim-service-card', $html))->skip(1)->values();

    // Nama layanan pada setiap kartu, diambil dari judul kartunya.
    $nama = $kartu->map(function (string $isi) {
        preg_match('/<h3[^>]*>\s*(.*?)\s*<\/h3>/s', $isi, $cocok);

        return $cocok[1] ?? '';
    });

    expect($nama)->toHaveCount(8)
        ->and($nama->filter()->unique())->toHaveCount(8); // delapan layanan berbeda

    foreach ($nama as $index => $judul) {
        $layanan = Service::query()->where('name', $judul)->firstOrFail();
        $termurah = $layanan->plans()->where('is_active', true)->min('price');

        expect($termurah)->not->toBeNull();

        // Setiap kartu memuat lambang merek, nama, kategori, dan harga termurah.
        $isi = $kartu[$index];

        expect($isi)
            ->toContain(e($layanan->name))
            ->toContain(e($layanan->category->name))
            ->toContain('Mulai')
            ->toContain('Rp'.Number::format($termurah, locale: 'id'))
            ->toContain('/ bln');

        $logo = PrimAsset::brandLogo($layanan->slug);

        if ($logo !== null) {
            expect($isi)->toContain($logo);
        }
    }

    // Tautan menuju katalog lengkap.
    $halaman->assertSee('Lihat semua layanan')
        ->assertSee('href="'.route('catalog.index').'"', false);

    $this->get(route('catalog.index'))->assertOk();
});

test('TC_PRIM_BRD_006 beranda menampilkan empat keunggulan PRIM', function () {
    $halaman = $this->get(route('home'))->assertOk();
    $html = $halaman->getContent();

    $halaman->assertSee('Kenapa memakai PRIM?');

    $keunggulan = [
        'Pencarian Terpusat' => 'Satu katalog untuk seluruh layanan premium',
        'Skema Harga Transparan' => 'tanpa biaya tersembunyi',
        'Pembayaran Fleksibel' => 'Virtual Account, e-wallet, QRIS',
        'Riwayat Lengkap' => 'Seluruh pesanan dan masa aktif langganan',
    ];

    foreach ($keunggulan as $judul => $keterangan) {
        $halaman->assertSee($judul)->assertSee($keterangan);
    }

    // Empat kartu pada bagian keunggulan, tidak kurang dan tidak lebih.
    $bagian = Str::between($html, 'Kenapa memakai PRIM?', 'Siap berlangganan?');

    expect(substr_count($bagian, 'prim-card p-6'))->toBe(4);
});

test('TC_PRIM_BRD_009 panduan menampilkan lima langkah berlangganan', function () {
    $halaman = $this->get(route('catalog.how-to-subscribe'))->assertOk();
    $html = $halaman->getContent();

    $halaman->assertSee('Cara Berlangganan');

    // Lima kartu langkah; kelas prim-step-card memberi bentuk setengah lingkaran
    // (radius atas 117px pada resources/css/app.css).
    expect(substr_count($html, 'prim-step-card'))->toBe(5);

    $langkah = [1 => 'Pesan Layanan', 2 => 'Pembayaran', 3 => 'Menunggu Proses', 4 => 'Pesanan Diterima', 5 => 'Selesai'];

    $kartu = explode('prim-step-card', $html);

    foreach ($langkah as $nomor => $judul) {
        $isi = $kartu[$nomor];

        expect($isi)
            ->toContain(e($judul))   // judul langkah
            ->toContain('<img');     // ilustrasi langkah

        // Nomor langkah tampil di dalam kartu.
        expect($isi)->toMatch('/>\s*'.$nomor.'\s*</');
    }
});

test('TC_PRIM_BRD_010 panduan menampilkan sebelas metode pembayaran', function () {
    $halaman = $this->get(route('catalog.how-to-subscribe'))->assertOk();
    $html = $halaman->getContent();

    $halaman->assertSee('Metode Pembayaran');

    $kanal = [
        'PermataBank' => 'permata',
        'BSI' => 'bsi',
        'BCA' => 'bca',
        'BNI' => 'bni',
        'Mandiri' => 'mandiri',
        'OVO' => 'ovo',
        'DANA' => 'dana',
        'ShopeePay' => 'shopeepay',
        'Alfamart' => 'alfamart',
        'Bank BRI' => 'bri',
        'LinkAja' => 'linkaja',
    ];

    $bagian = Str::between($html, 'Metode Pembayaran', 'Rincian tiap langkah');

    // Sebelas kartu kanal pembayaran.
    expect(substr_count($bagian, 'h-[62px]'))->toBe(11);

    $kartu = explode('h-[62px]', $bagian);

    foreach (array_values($kanal) as $index => $slug) {
        $isi = $kartu[$index + 1];

        expect($isi)->toContain('images/payments/'.$slug.'.png')  // lambang kanal
            ->and($isi)->toContain('bg-surface')                   // kartu putih
            ->and($isi)->toContain('rounded-lg');
    }

    // Susunan lima kartu per baris pada layar lebar.
    expect($bagian)->toContain('lg:grid-cols-5');
});

// ===========================================================================
// 07 — Detail Layanan
// ===========================================================================

test('TC_PRIM_DTL_001 tautan lihat skema harga membuka detail layanan', function () {
    // Kartu pada halaman katalog yang benar-benar tampil di halaman pertama.
    $layanan = Livewire::test(ServiceList::class)->viewData('services')->first();

    expect($layanan)->not->toBeNull();

    $katalog = $this->get(route('catalog.index'))->assertOk();

    $katalog->assertSee('Lihat Skema Harga')
        ->assertSee('href="'.route('catalog.show', $layanan->slug).'"', false);

    // Mengikuti tautan tersebut membuka detail layanan yang sesuai.
    $detail = $this->get(route('catalog.show', $layanan->slug))->assertOk();

    $detail->assertSee($layanan->name)
        ->assertSee($layanan->category->name)
        ->assertSee('Pilih paket langganan');
});

test('TC_PRIM_DTL_002 jejak navigasi detail mengarah kembali ke katalog', function () {
    $layanan = Service::query()->where('slug', 'netflix')->firstOrFail();

    $halaman = $this->get(route('catalog.show', $layanan->slug))->assertOk();
    $html = $halaman->getContent();

    $jejak = Str::between($html, '<nav class="flex items-center gap-2 text-sm text-muted">', '</nav>');

    // Jejak memuat nama katalog, kategori, dan nama layanan.
    expect($jejak)->toContain('Katalog')
        ->toContain($layanan->category->name)
        ->toContain($layanan->name)
        ->toContain(route('catalog.index'));   // klik nama katalog kembali ke katalog

    // Tujuan tautan katalog benar-benar halaman katalog.
    $this->get(route('catalog.index'))
        ->assertOk()
        ->assertSee('Semua Kategori');
});

test('TC_PRIM_DTL_005 kartu paket menampilkan rincian varian lengkap', function () {
    // Spotify Premium memiliki tiga paket aktif dengan durasi berbeda, sehingga
    // harga setara per bulan ikut teruji.
    $layanan = Service::query()->where('slug', 'spotify-premium')->firstOrFail();
    $paket = $layanan->plans()->where('is_active', true)->orderBy('price')->get();

    expect($paket)->toHaveCount(3);

    $halaman = $this->get(route('catalog.show', $layanan->slug))->assertOk();
    $html = $halaman->getContent();

    $halaman->assertSee('Pilih paket langganan');

    // Tiga kartu paket, satu per varian aktif.
    $kartu = explode('flex flex-col rounded-xl bg-canvas p-5', $html);

    expect($kartu)->toHaveCount(4);   // bagian sebelum kartu + tiga kartu

    foreach ($paket->values() as $index => $item) {
        $isi = $kartu[$index + 1];

        expect($isi)
            ->toContain(e($item->groupLabel()))                    // nama kelompok varian
            ->toContain(e($item->formattedPrice()))                // harga
            ->toContain(e($item->durationLabel()))                 // durasi
            ->toContain($item->max_devices.' bersamaan')           // perangkat bersamaan
            ->toContain('Berlangganan')                            // tombol pesan
            ->toContain(route('transaction.checkout', $item->id)); // menuju checkout paket ini

        // Harga setara per bulan.
        expect($isi)->toContain('setara Rp'.Number::format($item->monthlyPrice(), locale: 'id').'/bulan');

        // Seluruh fitur paket ikut tampil.
        foreach ($item->features as $fitur) {
            expect($isi)->toContain(e($fitur));
        }
    }
});

test('TC_PRIM_DTL_007 tombol berlangganan membuka konfirmasi dengan paket terpilih', function () {
    $layanan = Service::query()->where('slug', 'netflix')->firstOrFail();
    $paket = $layanan->plans()->where('is_active', true)->orderBy('price')->get()->last();

    expect($paket)->not->toBeNull();

    // Tombol "Berlangganan" pada kartu paket menuju halaman konfirmasi paket itu.
    $this->actingAs($this->pelanggan)
        ->get(route('catalog.show', $layanan->slug))
        ->assertOk()
        ->assertSee('href="'.route('transaction.checkout', $paket->id).'"', false);

    $checkout = Livewire::actingAs($this->pelanggan)->test(Checkout::class, ['plan' => $paket->id]);

    $checkout->assertSet('planId', $paket->id)
        ->assertSee('Konfirmasi Pemesanan')
        ->assertSee('Paket yang Dipilih')
        ->assertSee($paket->groupLabel())
        ->assertSee($paket->formattedPrice());

    // Halaman konfirmasi dapat dibuka langsung dan memuat paket yang sama.
    $this->actingAs($this->pelanggan)
        ->get(route('transaction.checkout', $paket->id))
        ->assertOk()
        ->assertSee('Konfirmasi Pemesanan')
        ->assertSee($paket->groupLabel());
});

test('TC_PRIM_DTL_009 layanan nonaktif tidak dapat dibuka lewat alamat', function () {
    $nonaktif = Service::factory()->inactive()->create([
        'name' => 'Layanan Nonaktif Uji',
        'slug' => 'layanan-nonaktif-uji',
    ]);

    $this->get(route('catalog.show', $nonaktif->slug))->assertNotFound();

    // Katalog juga tidak menampilkan layanan tersebut.
    $this->get(route('catalog.index'))
        ->assertOk()
        ->assertDontSee($nonaktif->name);
});

// ===========================================================================
// 08 — Voucher Pemesanan
// ===========================================================================

test('TC_PRIM_VCH_001 voucher valid memotong total menjadi Rp76.000', function () {
    $paket = brd_paket(95000);

    Voucher::factory()->fixed(19000)->create([
        'code' => 'PRIM19000',
        'description' => 'Potongan Rp19.000',
        'usage_limit' => 10,
    ]);

    $komponen = Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('voucherCode', 'PRIM19000')
        ->call('terapkanVoucher')
        ->assertHasNoErrors()
        ->assertSet('voucherValid', true)
        ->assertSet('appliedVoucher', 'PRIM19000')
        ->assertSet('appliedDiscount', 19000);

    $komponen->assertSee('PRIM19000')       // kode yang dipakai
        ->assertSee('Kamu hemat')           // keterangan potongan
        ->assertSee('berhasil dipakai');    // pesan berhasil

    $html = $komponen->html();

    // Baris potongan voucher pada Ringkasan Biaya.
    brd_dekat($html, 'Voucher PRIM19000', 'Rp19.000');
    brd_dekat($html, 'Voucher PRIM19000', '− Rp19.000');

    // Total turun dari Rp95.000 menjadi Rp76.000.
    brd_dekat($html, 'Total Pembayaran', 'Rp76.000', 600);

    // Pemakaian voucher tidak dicatat sebelum pesanan dibuat.
    expect(Voucher::query()->where('code', 'PRIM19000')->value('used_count'))->toBe(0);
});

test('TC_PRIM_VCH_004 kode voucher tidak dikenal ditolak', function () {
    $paket = brd_paket(95000);

    $komponen = Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('voucherCode', 'SALAH123')
        ->call('terapkanVoucher')
        ->assertSet('voucherValid', false)
        ->assertSet('appliedVoucher', null)
        ->assertSet('appliedDiscount', 0)
        ->assertSee('tidak ditemukan');

    $html = $komponen->html();

    // Pesan kesalahan tampil merah, tepat di bawah kolom kode voucher.
    brd_kelas($html, 'tidak ditemukan', 'text-status-cancel-fg');

    // Potongan tidak diterapkan dan total tetap Rp95.000.
    brd_dekat($html, 'Total Pembayaran', 'Rp95.000', 600);

    expect($html)->not->toContain('Kamu hemat')
        ->and($html)->not->toContain('Voucher SALAH123');
});

test('TC_PRIM_VCH_005 voucher yang sudah dipakai pelanggan ditolak', function () {
    $paket = brd_paket(95000);

    Voucher::factory()->fixed(19000)->create([
        'code' => 'SEKALI',
        'usage_limit_per_user' => 1,
    ]);

    // Pelanggan ini sudah memakai voucher tersebut sampai batas pemakaiannya.
    app(TransactionService::class)->checkout($this->pelanggan, $paket, 'qris', 'SEKALI');

    $komponen = Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('voucherCode', 'SEKALI')
        ->call('terapkanVoucher')
        ->assertSet('voucherValid', false)
        ->assertSet('appliedDiscount', 0)
        ->assertSee('sudah pernah');

    $html = $komponen->html();

    brd_kelas($html, 'sudah pernah', 'text-status-cancel-fg');
    brd_dekat($html, 'Total Pembayaran', 'Rp95.000', 600);
});

test('TC_PRIM_VCH_007 belanja di bawah minimum ditolak', function () {
    $paket = brd_paket(95000);

    Voucher::factory()->fixed(50000)->create([
        'code' => 'BESAR',
        'min_purchase' => 200000,   // syarat minimum di atas Rp95.000
    ]);

    $komponen = Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('voucherCode', 'BESAR')
        ->call('terapkanVoucher')
        ->assertSet('voucherValid', false)
        ->assertSet('appliedDiscount', 0)
        ->assertSee('minimal');

    $html = $komponen->html();

    // Alasan penolakan menyebut nominal minimum belanja.
    brd_kelas($html, 'minimal', 'text-status-cancel-fg');
    brd_dekat($html, 'minimal', 'Rp200.000', 100);
    brd_dekat($html, 'Total Pembayaran', 'Rp95.000', 600);
});

test('TC_PRIM_VCH_008 voucher kedaluwarsa dan nonaktif ditolak', function () {
    $paket = brd_paket(95000);

    Voucher::factory()->expired()->create(['code' => 'LEWAT']);
    Voucher::factory()->inactive()->create(['code' => 'MATI']);

    // Voucher kedaluwarsa.
    $kedaluwarsa = Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('voucherCode', 'LEWAT')
        ->call('terapkanVoucher')
        ->assertSet('voucherValid', false)
        ->assertSet('appliedDiscount', 0)
        ->assertSee('tidak berlaku');

    brd_kelas($kedaluwarsa->html(), 'tidak berlaku', 'text-status-cancel-fg');
    brd_dekat($kedaluwarsa->html(), 'Total Pembayaran', 'Rp95.000', 600);

    // Voucher yang dinonaktifkan Admin.
    $nonaktif = Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('voucherCode', 'MATI')
        ->call('terapkanVoucher')
        ->assertSet('voucherValid', false)
        ->assertSet('appliedDiscount', 0)
        ->assertSee('tidak aktif');

    brd_kelas($nonaktif->html(), 'tidak aktif', 'text-status-cancel-fg');
    brd_dekat($nonaktif->html(), 'Total Pembayaran', 'Rp95.000', 600);
});

// ===========================================================================
// 09 — Pembayaran dan Struk
// ===========================================================================

test('TC_PRIM_BYR_001 pelanggan membuat pesanan berstatus menunggu pembayaran', function () {
    $paket = brd_paket(95000);

    $komponen = Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->assertSee('Ringkasan Biaya')
        ->assertSee('Rp95.000')
        ->set('paymentMethod', 'qris')
        ->call('checkout')
        ->assertHasNoErrors();

    $pesanan = Transaction::query()->where('user_id', $this->pelanggan->id)->firstOrFail();

    // Kode berpola PRIM-YYYYMMDD-XXXXXX, status menunggu pembayaran.
    expect($pesanan->order_code)->toMatch('/^PRIM-\d{8}-[A-Z0-9]{6}$/')
        ->and($pesanan->status)->toBe(TransactionStatus::Pending)
        ->and($pesanan->payment_method)->toBe('qris')
        ->and($pesanan->amount)->toBe(95000)
        ->and($pesanan->expires_at)->not->toBeNull();

    // Pelanggan diarahkan ke halaman detail pesanan.
    $komponen->assertRedirect(route('transaction.show', $pesanan->order_code));

    $detail = $this->actingAs($this->pelanggan)
        ->get(route('transaction.show', $pesanan->order_code))
        ->assertOk();

    $detail->assertSee('Detail Pesanan')
        ->assertSee($pesanan->order_code)
        ->assertSee('Menunggu Pembayaran');

    // Lencana kuning untuk status menunggu pembayaran.
    brd_kelas($detail->getContent(), 'Menunggu Pembayaran', 'bg-status-wait-bg');
});

test('TC_PRIM_BYR_005 simulasi berhasil mengaktifkan langganan dan tombol struk', function () {
    $paket = brd_paket(95000);
    $pesanan = brd_pesanan($this->pelanggan, $paket, TransactionStatus::Pending);

    $komponen = Livewire::actingAs($this->pelanggan)
        ->test(TransactionDetail::class, ['order' => $pesanan->order_code])
        ->assertSee('Mode Simulasi')
        ->call('pay', true);

    $komponen->assertRedirect(route('transaction.receipt', $pesanan->order_code));

    $pesanan->refresh();

    $langganan = Subscription::query()->where('transaction_id', $pesanan->id)->first();

    // Status selesai dan langganan aktif terbentuk.
    expect($pesanan->status)->toBe(TransactionStatus::Paid)
        ->and($pesanan->paid_at)->not->toBeNull()
        ->and($langganan)->not->toBeNull()
        ->and($langganan->user_id)->toBe($this->pelanggan->id)
        ->and($langganan->status->value)->toBe('active');

    $detail = $this->actingAs($this->pelanggan)
        ->get(route('transaction.show', $pesanan->order_code))
        ->assertOk();

    $html = $detail->getContent();

    $detail->assertSee('Pembayaran Berhasil')
        ->assertSee('Selesai')
        ->assertSee('Cetak Struk')
        ->assertSee('Langgananmu aktif hingga')
        ->assertSee($langganan->ends_at->translatedFormat('d F Y'));

    // Lencana hijau untuk status selesai.
    brd_kelas($html, 'Selesai', 'bg-status-done-bg');
});

test('TC_PRIM_BYR_006 simulasi gagal tidak membuat langganan', function () {
    $paket = brd_paket(95000);
    $pesanan = brd_pesanan($this->pelanggan, $paket, TransactionStatus::Pending);

    Livewire::actingAs($this->pelanggan)
        ->test(TransactionDetail::class, ['order' => $pesanan->order_code])
        ->call('pay', false);

    $pesanan->refresh();

    expect($pesanan->status)->toBe(TransactionStatus::Failed)
        ->and($pesanan->paid_at)->toBeNull()
        ->and(Subscription::query()->where('transaction_id', $pesanan->id)->exists())->toBeFalse();

    $detail = $this->actingAs($this->pelanggan)
        ->get(route('transaction.show', $pesanan->order_code))
        ->assertOk();

    $html = $detail->getContent();

    $detail->assertSee('Gagal')
        ->assertSee('Pesanan Tidak Dapat Dilanjutkan')
        ->assertDontSee('Cetak Struk');

    // Lencana merah untuk status gagal.
    brd_kelas($html, 'Gagal', 'bg-status-cancel-bg');
});

test('TC_PRIM_BYR_007 pembayaran lewat batas waktu ditolak dan pesanan kedaluwarsa', function () {
    $paket = brd_paket(95000);

    // Pesanan menunggu pembayaran yang batas 24 jamnya sudah terlewati.
    $pesanan = brd_pesanan($this->pelanggan, $paket, TransactionStatus::Pending, [
        'expires_at' => now()->subHour(),
    ]);

    $detail = $this->actingAs($this->pelanggan)
        ->get(route('transaction.show', $pesanan->order_code))
        ->assertOk();

    // Pesan bahwa batas waktu pembayaran telah habis, dan MODE SIMULASI tidak
    // lagi ditawarkan.
    $detail->assertSee('Batas Pembayaran Sudah Lewat')
        ->assertSee('melewati batas waktu pembayaran')
        ->assertDontSee('Simulasikan Berhasil');

    // Pembayaran ditolak: kebijakan menolak aksi bayar dan layanan transaksi
    // mengembalikan kegagalan tanpa mengubah status.
    expect(Gate::forUser($this->pelanggan)->allows('pay', $pesanan))->toBeFalse();

    $hasil = app(TransactionService::class)->pay($pesanan, $this->pelanggan, 'qris', true);

    expect($hasil->successful)->toBeFalse()
        ->and($pesanan->fresh()->status)->toBe(TransactionStatus::Pending)
        ->and(Subscription::query()->where('transaction_id', $pesanan->id)->exists())->toBeFalse();

    // Penjadwal prim:expire-transactions menandai pesanan sebagai kedaluwarsa.
    $this->artisan('prim:expire-transactions')->assertSuccessful();

    expect($pesanan->fresh()->status)->toBe(TransactionStatus::Expired);

    $kedaluwarsa = $this->actingAs($this->pelanggan)
        ->get(route('transaction.show', $pesanan->order_code))
        ->assertOk();

    $kedaluwarsa->assertSee('Kedaluwarsa')
        ->assertSee('Pesanan Tidak Dapat Dilanjutkan')
        ->assertSee('melewati batas waktu pembayaran')
        ->assertDontSee('Cetak Struk');

    // Lencana merah untuk status kedaluwarsa.
    brd_kelas($kedaluwarsa->getContent(), 'Kedaluwarsa', 'bg-status-cancel-bg');
});

test('TC_PRIM_BYR_008 struk digital memuat seluruh rincian pembayaran', function () {
    $paket = brd_paket(95000);

    Voucher::factory()->fixed(15000)->create(['code' => 'STRUK15']);

    $pesanan = app(TransactionService::class)->checkout($this->pelanggan, $paket, 'qris', 'STRUK15');

    expect(app(TransactionService::class)->pay($pesanan, $this->pelanggan, 'qris', true)->successful)->toBeTrue();

    $pesanan->refresh()->load('subscription');

    expect($pesanan->status)->toBe(TransactionStatus::Paid)
        ->and($pesanan->hasDiscount())->toBeTrue()
        ->and($pesanan->subscription)->not->toBeNull();

    $struk = $this->actingAs($this->pelanggan)
        ->get(route('transaction.receipt', $pesanan->order_code))
        ->assertOk();

    $html = $struk->getContent();

    $nomorStruk = 'STR-'.$pesanan->created_at->format('Ymd').'-'
        .str_pad((string) $pesanan->id, 5, '0', STR_PAD_LEFT);

    // Identitas PRIM, nomor struk, dan tanggal terbit.
    expect($html)->toContain(PrimAsset::figma('logo-prim'));

    $struk->assertSee('STRUK DIGITAL')
        ->assertSee('Platform Digital Aggregator Layanan Premium')
        ->assertSee('prim.kelompok7@example.id')
        ->assertSee($nomorStruk)
        ->assertSee($pesanan->created_at->translatedFormat('d F Y, H:i'));

    // Status dan waktu bayar.
    $struk->assertSee($pesanan->status->label())
        ->assertSee($pesanan->paid_at->translatedFormat('d M Y, H:i'));

    // Data pelanggan, kode pesanan, metode pembayaran, dan nomor referensi.
    $struk->assertSee($this->pelanggan->name)
        ->assertSee($this->pelanggan->email)
        ->assertSee($pesanan->order_code)
        ->assertSee($pesanan->paymentLabel())
        ->assertSee($pesanan->payment_reference);

    // Subtotal, biaya layanan, potongan voucher, dan total.
    $struk->assertSee('Subtotal')
        ->assertSee('Rp'.number_format($pesanan->subtotal(), 0, ',', '.'))
        ->assertSee('Biaya layanan')
        ->assertSee('Rp0')
        ->assertSee('Voucher STRUK15');

    brd_dekat($html, 'Voucher STRUK15', 'Rp15.000');
    brd_dekat($html, 'Total Dibayar', $pesanan->formattedAmount(), 300);

    // Masa aktif langganan.
    $struk->assertSee('Masa Aktif Langganan')
        ->assertSee($pesanan->subscription->started_at->translatedFormat('d F Y'))
        ->assertSee($pesanan->subscription->ends_at->translatedFormat('d F Y'));

    // Pernyataan struk elektronik.
    $struk->assertSee('Struk ini diterbitkan secara elektronik oleh sistem PRIM')
        ->assertSee('sah tanpa tanda tangan basah');
});

// ===========================================================================
// 10 — Pesanan dan Notifikasi
// ===========================================================================

test('TC_PRIM_PSN_001 pusat pesanan menampilkan rincian setiap kartu', function () {
    $netflix = Service::query()->where('slug', 'netflix')->firstOrFail();
    $spotify = Service::query()->where('slug', 'spotify-premium')->firstOrFail();
    $iqiyi = Service::query()->where('slug', 'iqiyi')->firstOrFail();

    $pesanan = [
        brd_pesanan($this->pelanggan, $netflix->plans()->where('is_active', true)->orderBy('price')->firstOrFail(), TransactionStatus::Pending),
        brd_pesanan($this->pelanggan, $spotify->plans()->where('is_active', true)->orderBy('price')->firstOrFail(), TransactionStatus::Paid),
        brd_pesanan($this->pelanggan, $iqiyi->plans()->where('is_active', true)->firstOrFail(), TransactionStatus::Cancelled),
    ];

    $halaman = $this->actingAs($this->pelanggan)->get(route('profile.orders'))->assertOk();
    $html = $halaman->getContent();

    $halaman->assertSee('Pesanan Saya');

    // Tiga kartu pesanan dengan status berbeda.
    expect(substr_count($html, 'rounded-xl bg-surface p-5 shadow-brand-xs'))->toBe(3);

    $kartu = collect(explode('rounded-xl bg-surface p-5 shadow-brand-xs', $html))->skip(1);

    foreach ($pesanan as $item) {
        $isi = $kartu->first(fn (string $potongan) => str_contains($potongan, $item->order_code));

        expect($isi)->not->toBeNull("Kartu pesanan {$item->order_code} tidak ditemukan.");

        $logo = PrimAsset::brandLogo($item->plan->service->slug);

        if ($logo !== null) {
            expect($isi)->toContain($logo);   // lambang merek
        }

        expect($isi)
            ->toContain(e($item->plan->service->name))                    // nama layanan
            ->toContain(e($item->plan->groupLabel()))                     // varian paket
            ->toContain($item->order_code)                                // kode pesanan
            ->toContain(e($item->status->label()))                        // lencana status
            ->toContain(e($item->formattedAmount()))                      // nominal
            ->toContain(e($item->created_at->translatedFormat('d M Y, H:i'))) // waktu pesanan
            ->toContain(e($item->paymentLabel()))                         // metode pembayaran
            ->toContain(e($item->plan->durationLabel()))                  // masa aktif
            ->toContain($item->plan->max_devices.' perangkat');           // jumlah perangkat
    }
});

test('TC_PRIM_PSN_002 tab menunggu pembayaran menyaring pesanan', function () {
    $paket = brd_paket(95000);

    $menunggu = brd_pesanan($this->pelanggan, $paket, TransactionStatus::Pending);
    $lunas = brd_pesanan($this->pelanggan, $paket, TransactionStatus::Paid);
    $batal = brd_pesanan($this->pelanggan, $paket, TransactionStatus::Cancelled);

    // Angka pada tab mengikuti jumlah pesanan per status.
    Livewire::actingAs($this->pelanggan)
        ->test('profile.orders')
        ->assertSee('Menunggu Pembayaran (1)')
        ->assertSee('Dibatalkan (1)')
        ->assertSee('Semua (3)');

    $komponen = Livewire::actingAs($this->pelanggan)
        ->test('profile.orders')
        ->set('status', 'pending');

    $tampil = $komponen->viewData('transactions');

    // Hanya pesanan menunggu pembayaran yang tampil.
    expect($tampil->pluck('id')->all())->toBe([$menunggu->id]);

    $komponen->assertSee($menunggu->order_code)
        ->assertDontSee($lunas->order_code)
        ->assertDontSee($batal->order_code);

    // Jumlah kartu pada tab sesuai angkanya.
    expect(substr_count($komponen->html(), 'rounded-xl bg-surface p-5 shadow-brand-xs'))->toBe(1);
});

test('TC_PRIM_PSN_004 pelanggan membatalkan pesanan yang belum dibayar', function () {
    $paket = brd_paket(95000);
    $pesanan = brd_pesanan($this->pelanggan, $paket, TransactionStatus::Pending);

    $komponen = Livewire::actingAs($this->pelanggan)->test('profile.orders');

    // Sebelum dibatalkan: tombol Bayar Sekarang tersedia dan pembatalan meminta
    // konfirmasi lebih dahulu.
    $komponen->assertSee('Bayar Sekarang')
        ->assertSee('wire:confirm', false)
        ->assertSee('Batalkan');

    $komponen->call('batalkan', $pesanan->id);

    expect($pesanan->fresh()->status)->toBe(TransactionStatus::Cancelled);

    $html = $komponen->html();

    // Status berubah menjadi dibatalkan (lencana merah) dan tombol Bayar
    // Sekarang tidak tersedia lagi.
    $komponen->assertSee('Dibatalkan (1)')
        ->assertDontSee('Bayar Sekarang')
        ->assertDontSee('wire:confirm', false);

    // Lencana merah pada kartu pesanan yang dibatalkan.
    $kartu = Str::between($html, $pesanan->order_code, '</article>');

    expect($kartu)->toContain('Dibatalkan')
        ->and($kartu)->toContain('bg-status-cancel-bg');
});

test('TC_PRIM_PSN_005 riwayat transaksi tersaring dan membuka detail', function () {
    $paket = brd_paket(95000);

    $lama = brd_pesanan($this->pelanggan, $paket, TransactionStatus::Paid);
    $lama->forceFill(['created_at' => now()->subDays(2)])->save();

    $baru = brd_pesanan($this->pelanggan, $paket, TransactionStatus::Paid);
    $baru->forceFill(['created_at' => now()->subDay()])->save();

    $menunggu = brd_pesanan($this->pelanggan, $paket, TransactionStatus::Pending);

    $milikOrangLain = brd_pesanan(User::factory()->create(), $paket, TransactionStatus::Paid);

    $komponen = Livewire::actingAs($this->pelanggan)
        ->test(TransactionHistory::class)
        ->set('status', TransactionStatus::Paid->value);

    $daftar = $komponen->viewData('transactions');

    // Tersaring sesuai status dan hanya milik pelanggan yang masuk.
    expect($daftar->pluck('id')->all())->toBe([$baru->id, $lama->id]);

    // Urutan kronologis terbaru lebih dulu.
    expect($daftar->first()->created_at->greaterThan($daftar->last()->created_at))->toBeTrue();

    $komponen->assertSee($baru->order_code)
        ->assertSee($lama->order_code)
        ->assertDontSee($menunggu->order_code)
        ->assertDontSee($milikOrangLain->order_code)
        ->assertSee('Lihat Detail');

    // "Lihat Detail" membuka rincian pesanan yang benar.
    $komponen->assertSee('href="'.route('transaction.show', $baru->order_code).'"', false);

    $this->actingAs($this->pelanggan)
        ->get(route('transaction.show', $baru->order_code))
        ->assertOk()
        ->assertSee('Detail Pesanan')
        ->assertSee($baru->order_code);
});

test('TC_PRIM_PSN_007 lonceng notifikasi bertambah setelah pembayaran', function () {
    $paket = brd_paket(95000);
    $pesanan = brd_pesanan($this->pelanggan, $paket, TransactionStatus::Pending);

    // Sebelum pembayaran: lonceng tidak memiliki notifikasi belum dibaca.
    $sebelum = Livewire::actingAs($this->pelanggan)->test(BuyerNotificationBell::class);

    $sebelum->assertViewHas('unreadCount', 0)
        ->assertSee('Belum ada notifikasi')
        ->assertDontSee('bg-status-cancel-fg', false);

    // Pembayaran disimulasikan berhasil.
    Livewire::actingAs($this->pelanggan)
        ->test(TransactionDetail::class, ['order' => $pesanan->order_code])
        ->call('pay', true);

    // Lencana angka pada lonceng bertambah.
    $sesudah = Livewire::actingAs($this->pelanggan)->test(BuyerNotificationBell::class);

    $sesudah->assertViewHas('unreadCount', 1)
        ->assertSee('1 belum dibaca')
        ->assertSee('bg-status-cancel-fg', false);   // lencana angka

    $html = $sesudah->html();

    $judul = BuyerNotificationType::OrderPaid->title();

    // Notifikasi pembayaran diterima tampil dengan judul tebal dan titik
    // penanda belum dibaca.
    $sesudah->assertSee($judul);

    brd_kelas($html, $judul, 'font-semibold text-ink-strong');

    // Titik penanda belum dibaca tampil tepat setelah judul notifikasi.
    $setelahJudul = mb_substr($html, mb_strpos($html, $judul), 500);

    expect($setelahJudul)->toContain('rounded-full bg-brand-fill');

    // Notifikasi tersimpan untuk pelanggan ini dan menautkan pesanannya.
    expect(BuyerNotification::query()
        ->where('user_id', $this->pelanggan->id)
        ->where('transaction_id', $pesanan->id)
        ->whereNull('read_at')
        ->exists())->toBeTrue();
});
