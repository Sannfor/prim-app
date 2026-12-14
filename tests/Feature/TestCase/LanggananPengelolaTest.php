<?php

use App\Enums\BuyerNotificationType;
use App\Enums\SubscriptionStatus;
use App\Enums\TransactionStatus;
use App\Livewire\BuyerNotificationBell;
use App\Models\BuyerNotification;
use App\Models\Category;
use App\Models\Plan;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceCredential;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BuyerNotificationService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Admin\Livewire\CategoryManager;
use Modules\Admin\Livewire\Dashboard;
use Modules\Admin\Livewire\PaymentManager;
use Modules\Admin\Livewire\PlanManager;
use Modules\Admin\Livewire\Report;
use Modules\Admin\Livewire\ServiceManager;
use Modules\Admin\Livewire\TransactionManager;
use Modules\Catalog\Livewire\ServiceList;
use Modules\Subscription\Livewire\SubscriptionList;
use Modules\Transaction\Livewire\Checkout;
use Modules\Transaction\Livewire\TransactionDetail;

/*
|--------------------------------------------------------------------------
| Test case fitur 11-15 (Kode Login, Langganan, Dashboard, Pesanan, Layanan)
|--------------------------------------------------------------------------
|
| Satu pengujian untuk setiap test case pada storage/app/tc/11.txt sampai
| 15.txt (25 test case). Setiap pengujian memeriksa isi basis data, teks yang
| tampil, atau keadaan komponen sesuai kolom "Harapan" pada dokumen, bukan
| sekadar status HTTP 200.
|
| Data dibuat eksplisit per pengujian (tanpa CatalogSeeder) agar nilai pada
| kartu ringkasan, tanggal masa aktif, dan kode pesanan dapat dipastikan.
|
*/

beforeEach(function () {
    $this->pelanggan = User::factory()->create(['name' => 'Pelanggan Uji LGN']);
    $this->admin = User::factory()->admin()->create(['name' => 'Admin Uji LGN']);
});

/*
|--------------------------------------------------------------------------
| Pembantu khusus berkas ini (awalan lgn_ agar tidak bentrok)
|--------------------------------------------------------------------------
*/

/**
 * Penyedia layanan untuk data uji.
 */
function lgn_penyedia(string $nama): Provider
{
    return Provider::factory()->create([
        'name' => $nama,
        'slug' => Str::slug($nama),
    ]);
}

/**
 * Layanan premium beserta penyedia dan kategorinya.
 */
function lgn_layanan(string $nama, ?Category $kategori = null, ?Provider $penyedia = null, bool $aktif = true): Service
{
    return Service::factory()->create([
        'name' => $nama,
        'slug' => Str::slug($nama),
        'tagline' => 'Tagline '.$nama,
        'provider_id' => ($penyedia ?? lgn_penyedia('Penyedia '.$nama))->id,
        'category_id' => ($kategori ?? Category::factory()->create(['name' => 'Kategori '.$nama]))->id,
        'is_active' => $aktif,
    ]);
}

/**
 * Paket langganan pada sebuah layanan.
 */
function lgn_paket(
    Service $layanan,
    int $harga = 50000,
    int $durasi = 30,
    string $nama = 'Paket Uji LGN',
    bool $aktif = true,
): Plan {
    return Plan::factory()->create([
        'service_id' => $layanan->id,
        'name' => $nama,
        'variant_group' => $nama,
        'price' => $harga,
        'compare_at_price' => null,
        'discount_percent' => 0,
        'duration_days' => $durasi,
        'max_devices' => 1,
        'is_active' => $aktif,
        'is_preorder' => false,
        'stock' => 10,
    ]);
}

/**
 * Pesanan atas sebuah paket.
 *
 * @param  array<string, mixed>  $tambahan
 */
function lgn_pesanan(
    User $user,
    Plan $paket,
    TransactionStatus $status = TransactionStatus::Pending,
    array $tambahan = [],
): Transaction {
    $atribut = [
        'user_id' => $user->id,
        'plan_id' => $paket->id,
        'amount' => $paket->price,
        'status' => $status,
        'paid_at' => $status === TransactionStatus::Paid ? now()->subDay() : null,
        'payment_method' => 'qris',
        'payment_method_label' => 'QRIS',
        'expires_at' => now()->addHours(Transaction::PAYMENT_WINDOW_HOURS),
    ];

    return Transaction::factory()->create(array_merge($atribut, $tambahan));
}

/**
 * Langganan milik pengguna, lengkap dengan transaksi sumbernya.
 *
 * @param  array<string, mixed>  $tambahan
 */
function lgn_langganan(
    User $user,
    Plan $paket,
    CarbonInterface $mulai,
    CarbonInterface $akhir,
    SubscriptionStatus $status = SubscriptionStatus::Active,
    bool $autoRenew = false,
    array $tambahan = [],
): Subscription {
    $transaksi = lgn_pesanan($user, $paket, TransactionStatus::Paid, [
        'amount' => $paket->price,
        'paid_at' => $mulai->copy(),
    ]);

    return Subscription::factory()->create(array_merge([
        'user_id' => $user->id,
        'plan_id' => $paket->id,
        'transaction_id' => $transaksi->id,
        'status' => $status,
        'started_at' => $mulai,
        'ends_at' => $akhir,
        'auto_renew' => $autoRenew,
        'cancelled_at' => null,
    ], $tambahan));
}

/**
 * Kredensial layanan yang dibagikan untuk sebuah pesanan.
 *
 * @param  array<string, mixed>  $tambahan
 */
function lgn_kredensial(Transaction $transaksi, array $tambahan = []): ServiceCredential
{
    return $transaksi->serviceCredentials()->create(array_merge([
        'user_id' => $transaksi->user_id,
        'label' => 'Akun '.$transaksi->order_code,
        'login_code' => 'akun.'.Str::lower(Str::random(8)).'@mail.test',
        'password_code' => 'Sandi#123',
        'profile_name' => 'Profil 1',
        'pin_code' => '1234',
        'notes' => 'Jangan ubah sandi',
        'delivered_at' => now(),
    ], $tambahan));
}

/**
 * Nilai sebuah kartu ringkasan berdasarkan labelnya.
 *
 * Menelusuri pasangan markup panel PRIM: label berada di dalam <p> yang
 * seluruh isinya adalah label tersebut, lalu elemen <p> berikutnya memuat
 * nilainya (mis. "3", "Rp55.000", atau "1 · 50%").
 */
function lgn_nilai_kartu(string $html, string $label): ?string
{
    $pola = '#<p[^>]*>\s*'.preg_quote($label, '#').'\s*</p>\s*.*?<p[^>]*>\s*(.*?)\s*</p>#su';

    if (! preg_match($pola, $html, $cocok)) {
        return null;
    }

    return trim(strip_tags($cocok[1]));
}

/**
 * Mundurkan waktu pembuatan record agar masuk bulan sebelumnya.
 */
function lgn_mundurkan(Model $model, CarbonInterface $waktu): Model
{
    $model->forceFill(['created_at' => $waktu, 'updated_at' => $waktu])->saveQuietly();

    return $model;
}

/**
 * Nominal rupiah dengan pemisah ribuan gaya Indonesia.
 */
function lgn_rupiah(int $nilai): string
{
    return 'Rp'.Number::format($nilai, locale: 'id');
}

/*
|--------------------------------------------------------------------------
| 11 Kode Login — TC_PRIM_KDL_001..006
|--------------------------------------------------------------------------
*/

test('TC_PRIM_KDL_001 halaman kode login menampilkan kredensial pesanan lunas', function () {
    $layanan = lgn_layanan('Layanan Kode Login LGN');
    $paket = lgn_paket($layanan);
    $pesanan = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid);
    $kredensial = lgn_kredensial($pesanan, [
        'label' => 'Akun Utama KDL',
        'login_code' => 'akun.kdl001@mail.test',
    ]);

    $halaman = $this->actingAs($this->pelanggan)->get(route('profile.login-code'))->assertOk();

    // Kredensial pesanan yang sudah dibagikan tampil pada halaman Kode Login.
    $halaman->assertSee('Kode Login')
        ->assertSee('1 akun tersedia')
        ->assertSee($layanan->name)
        ->assertSee('Akun Utama KDL')
        ->assertSee($pesanan->order_code)
        ->assertDontSee('Belum ada kode login');

    // Nilai kredensial benar-benar berasal dari data yang dibagikan Admin.
    Livewire::actingAs($this->pelanggan)
        ->test('profile.login-code')
        ->assertViewHas('credentials', fn ($credentials) => $credentials->count() === 1)
        ->call('toggle', $kredensial->id)
        ->assertSee('akun.kdl001@mail.test');

    expect(ServiceCredential::query()->where('user_id', $this->pelanggan->id)->count())->toBe(1);
});

test('TC_PRIM_KDL_002 kredensial lengkap tampil sesuai yang disimpan Admin', function () {
    $layanan = lgn_layanan('Layanan Kredensial LGN');
    $paket = lgn_paket($layanan);
    $pesanan = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid);

    $kredensial = lgn_kredensial($pesanan, [
        'label' => 'Profil Utama',
        'login_code' => 'akun.contoh@mail.com',
        'password_code' => 'Contoh#123',
        'profile_name' => 'Profil 1',
        'pin_code' => '1234',
        'notes' => 'Jangan ubah sandi',
    ]);

    // Sebelum dibuka, nilai sensitif disamarkan; profil dan catatan tetap tampil.
    $halaman = $this->actingAs($this->pelanggan)->get(route('profile.login-code'))->assertOk();
    $halaman->assertSee('Profil 1')
        ->assertSee('Jangan ubah sandi')
        ->assertDontSee('akun.contoh@mail.com')
        ->assertDontSee('Contoh#123');

    // Seluruh kredensial tampil setelah permintaan menampilkan nilai.
    Livewire::actingAs($this->pelanggan)
        ->test('profile.login-code')
        ->call('toggle', $kredensial->id)
        ->assertSee('akun.contoh@mail.com')
        ->assertSee('Contoh#123')
        ->assertSee('Profil 1')
        ->assertSee('1234')
        ->assertSee('Jangan ubah sandi');

    $kredensial->refresh();

    expect($kredensial->login_code)->toBe('akun.contoh@mail.com')
        ->and($kredensial->password_code)->toBe('Contoh#123')
        ->and($kredensial->profile_name)->toBe('Profil 1')
        ->and($kredensial->pin_code)->toBe('1234')
        ->and($kredensial->notes)->toBe('Jangan ubah sandi')
        ->and($kredensial->delivered_at)->not->toBeNull();
});

test('TC_PRIM_KDL_003 pesanan lunas tanpa kredensial ditandai belum tersedia', function () {
    $layanan = lgn_layanan('Layanan Tanpa Kode LGN');
    $paket = lgn_paket($layanan);
    $lunas = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid);

    // Pusat Pesanan: kartu pesanan tampil, tetapi tanpa penanda kode login.
    $this->actingAs($this->pelanggan)
        ->get(route('profile.orders'))
        ->assertOk()
        ->assertSee($lunas->order_code)
        ->assertSee($layanan->name)
        ->assertDontSee('Kode Login Tersedia');

    // Halaman Kode Login tidak menampilkan kredensial apa pun.
    $this->actingAs($this->pelanggan)
        ->get(route('profile.login-code'))
        ->assertOk()
        ->assertSee('Belum ada kode login')
        ->assertSee('0 akun tersedia')
        ->assertDontSee($lunas->order_code);

    expect(ServiceCredential::query()->where('transaction_id', $lunas->id)->count())->toBe(0);
});

test('TC_PRIM_KDL_005 notifikasi kode login siap ditandai dibaca dan mengarah ke halaman kode login', function () {
    $layanan = lgn_layanan('Layanan Notifikasi LGN');
    $paket = lgn_paket($layanan);
    $pesanan = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid);
    lgn_kredensial($pesanan);

    $notifikasi = app(BuyerNotificationService::class)->kodeLoginSiap($pesanan, 1);

    expect($notifikasi->isUnread())->toBeTrue();

    // Lonceng menampilkan notifikasi "kode login siap dipakai" yang belum dibaca.
    $lonceng = Livewire::actingAs($this->pelanggan)->test(BuyerNotificationBell::class);
    $lonceng->assertSee('Kode login siap dipakai')
        ->assertSee('1 belum dibaca')
        ->assertViewHas('unreadCount', 1);

    // Klik notifikasi: ditandai dibaca dan mengarahkan ke halaman Kode Login.
    $lonceng->call('buka', $notifikasi->id)
        ->assertReturned(route('profile.login-code'));

    expect($notifikasi->fresh()->read_at)->not->toBeNull()
        ->and($notifikasi->fresh()->isUnread())->toBeFalse();

    // Tujuan notifikasi benar-benar halaman Kode Login pelanggan.
    $this->actingAs($this->pelanggan)
        ->get(route('profile.login-code'))
        ->assertOk()
        ->assertSee('1 akun tersedia');

    Livewire::actingAs($this->pelanggan)
        ->test(BuyerNotificationBell::class)
        ->assertSee('Semua sudah dibaca')
        ->assertViewHas('unreadCount', 0);
});

test('TC_PRIM_KDL_006 kredensial pelanggan lain tidak terlihat', function () {
    $pelangganB = User::factory()->create(['name' => 'Pelanggan B LGN']);

    $layananA = lgn_layanan('Layanan Milik A LGN');
    $layananB = lgn_layanan('Layanan Milik B LGN');

    $pesananA = lgn_pesanan($this->pelanggan, lgn_paket($layananA), TransactionStatus::Paid);
    $pesananB = lgn_pesanan($pelangganB, lgn_paket($layananB), TransactionStatus::Paid);

    $kredensialA = lgn_kredensial($pesananA, ['label' => 'Akun A LGN', 'login_code' => 'akun.a@mail.test']);
    lgn_kredensial($pesananB, ['label' => 'Akun B LGN', 'login_code' => 'akun.b@mail.test']);

    $halaman = $this->actingAs($this->pelanggan)->get(route('profile.login-code'))->assertOk();

    $halaman->assertSee('1 akun tersedia')
        ->assertSee('Akun A LGN')
        ->assertSee('Layanan Milik A LGN')
        ->assertDontSee('akun.b@mail.test')
        ->assertDontSee('Akun B LGN')
        ->assertDontSee('Layanan Milik B LGN');

    Livewire::actingAs($this->pelanggan)
        ->test('profile.login-code')
        ->call('toggle', $kredensialA->id)
        ->assertSee('akun.a@mail.test')
        ->assertDontSee('akun.b@mail.test');

    expect(ServiceCredential::query()->where('user_id', $this->pelanggan->id)->count())->toBe(1)
        ->and(ServiceCredential::query()->where('user_id', $pelangganB->id)->count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| 12 Langganan — TC_PRIM_LGN_001..009
|--------------------------------------------------------------------------
*/

test('TC_PRIM_LGN_001 ringkasan dan kartu langganan tampil sesuai data', function () {
    $penyedia = lgn_penyedia('Penyedia Langganan LGN');
    $layanan = lgn_layanan('Layanan Langganan LGN', null, $penyedia);
    $paket = lgn_paket($layanan, 90000, 30, 'Premium Bulanan');

    // Tiga kondisi: aktif, akan berakhir dalam 7 hari, dan sudah berakhir.
    $aktif = lgn_langganan($this->pelanggan, $paket, now()->subDays(10), now()->addDays(20));
    $segera = lgn_langganan($this->pelanggan, $paket, now()->subDays(27), now()->addDays(3));
    $berakhir = lgn_langganan(
        $this->pelanggan,
        $paket,
        now()->subDays(60),
        now()->subDays(30),
        SubscriptionStatus::Expired,
    );

    $komponen = Livewire::actingAs($this->pelanggan)->test(SubscriptionList::class);

    expect($komponen->viewData('activeCount'))->toBe(2)
        ->and($komponen->viewData('expiringSoonCount'))->toBe(1);

    $html = $komponen->html();

    expect(lgn_nilai_kartu($html, 'Langganan Aktif'))->toBe('2')
        ->and(lgn_nilai_kartu($html, 'Akan Berakhir'))->toBe('1')
        ->and($html)->toContain('Dalam 7 hari ke depan');

    // Isi tiap kartu: layanan (merek), varian paket, penyedia, lencana status,
    // sisa hari, serta bilah kemajuan dengan persentase masa aktif terpakai.
    $komponen->assertSee($layanan->name)
        ->assertSee($paket->groupLabel())
        ->assertSee($paket->durationLabel())
        ->assertSee($penyedia->name)
        ->assertSee('20 hari lagi')
        ->assertSee('3 hari lagi')
        ->assertSee('Masa aktif terpakai')
        ->assertSee('33%')
        ->assertSee('style="width: 33%"', false)
        ->assertSee('bg-status-done-bg', false)
        ->assertSee('Langganan ini akan berakhir pada');

    // "Total Langganan" mengikuti daftar yang sedang disaring (bawaan: aktif).
    expect(lgn_nilai_kartu($html, 'Total Langganan'))->toBe('2');

    // Pada tab "Semua" seluruh langganan pelanggan ikut terhitung dan tampil.
    $semua = Livewire::actingAs($this->pelanggan)->test(SubscriptionList::class)->set('filter', 'semua');

    expect(lgn_nilai_kartu($semua->html(), 'Total Langganan'))->toBe('3');

    $semua->assertSee($layanan->name)
        ->assertSee('Kedaluwarsa')
        ->assertSee('bg-status-cancel-bg', false)
        ->assertSee($berakhir->transaction->order_code);

    expect($aktif->fresh()->isActive())->toBeTrue()
        ->and($segera->fresh()->isExpiringSoon())->toBeTrue()
        ->and($berakhir->fresh()->isActive())->toBeFalse();
});

test('TC_PRIM_LGN_002 tab penyaring hanya menampilkan langganan sesuai kondisinya', function () {
    $layanan = lgn_layanan('Layanan Filter LGN');
    $paket = lgn_paket($layanan);

    $aktif = lgn_langganan($this->pelanggan, $paket, now()->subDays(5), now()->addDays(25));
    $segera = lgn_langganan($this->pelanggan, $paket, now()->subDays(27), now()->addDays(3));
    $lewat = lgn_langganan(
        $this->pelanggan,
        $paket,
        now()->subDays(90),
        now()->subDays(60),
        SubscriptionStatus::Expired,
    );

    $daftar = fn () => Livewire::actingAs($this->pelanggan)->test(SubscriptionList::class);
    $ids = fn ($komponen) => $komponen->viewData('subscriptions')->pluck('id')->all();

    // Ketiga tab tersedia pada halaman.
    $daftar()->assertSee('Akan Berakhir')->assertSee('Sudah Berakhir')->assertSee('Semua');

    expect($ids($daftar()->set('filter', 'berakhir')))->toBe([$segera->id])
        ->and($ids($daftar()->set('filter', 'kedaluwarsa')))->toBe([$lewat->id])
        ->and($ids($daftar()->set('filter', 'aktif')))->toEqualCanonicalizing([$aktif->id, $segera->id])
        ->and($ids($daftar()->set('filter', 'semua')))
        ->toEqualCanonicalizing([$aktif->id, $segera->id, $lewat->id]);

    // Isi tab benar-benar berbeda: kartu yang tidak sesuai kondisi tidak tampil.
    $daftar()->set('filter', 'kedaluwarsa')
        ->assertSee('Kedaluwarsa')
        ->assertDontSee('20 hari lagi')
        ->assertDontSee('3 hari lagi');

    $daftar()->set('filter', 'berakhir')
        ->assertSee('3 hari lagi')
        ->assertDontSee('20 hari lagi')
        ->assertDontSee('Kedaluwarsa');
});

test('TC_PRIM_LGN_006 perpanjangan menyambung masa aktif sebelumnya', function () {
    $this->travelTo(Carbon::parse('2026-12-10 09:00:00'));

    $layanan = lgn_layanan('Layanan Perpanjang LGN');
    $paket = lgn_paket($layanan, 75000, 30, 'Paket 30 Hari');
    $berakhirLama = Carbon::parse('2026-12-30 00:00:00');

    $langganan = lgn_langganan(
        $this->pelanggan,
        $paket,
        Carbon::parse('2026-11-30 00:00:00'),
        $berakhirLama,
    );

    // Halaman perpanjangan menawarkan paket yang sama sebagai paket saat ini.
    $this->actingAs($this->pelanggan)
        ->get(route('subscription.renew', $langganan->id))
        ->assertOk()
        ->assertSee('Pilih Paket Ini')
        ->assertSee('Paket Anda saat ini')
        ->assertSee('Masa aktif baru akan disambung')
        ->assertSee($berakhirLama->copy()->translatedFormat('d F Y'));

    // Pilih paket -> buat pesanan -> simulasikan pembayaran berhasil.
    Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('paymentMethod', 'qris')
        ->call('checkout');

    $pesanan = Transaction::query()
        ->where('user_id', $this->pelanggan->id)
        ->where('plan_id', $paket->id)
        ->latest('id')
        ->firstOrFail();

    Livewire::actingAs($this->pelanggan)
        ->test(TransactionDetail::class, ['order' => $pesanan->order_code])
        ->call('pay', true)
        ->assertRedirect(route('transaction.receipt', $pesanan->order_code));

    $baru = Subscription::query()->where('transaction_id', $pesanan->id)->firstOrFail();

    // Masa aktif baru dimulai pada tanggal berakhir lama, bukan tanggal bayar.
    expect($baru->started_at->toDateString())->toBe('2026-12-30')
        ->and($baru->ends_at->toDateString())->toBe('2027-01-29')
        ->and($baru->status)->toBe(SubscriptionStatus::Active)
        ->and($baru->isActive())->toBeTrue()
        ->and($langganan->fresh()->ends_at->toDateString())->toBe('2026-12-30');

    // Kembali ke "Langganan Saya": tanggal berakhir hasil sambungan tampil.
    $this->actingAs($this->pelanggan)
        ->get(route('subscription.index'))
        ->assertOk()
        ->assertSee('Berakhir '.$baru->ends_at->copy()->translatedFormat('d M Y'));
});

test('TC_PRIM_LGN_008 memperpanjang langganan berakhir dimulai dari tanggal pembayaran', function () {
    $this->travelTo(Carbon::parse('2026-12-14 10:00:00'));

    $layanan = lgn_layanan('Layanan Berakhir LGN');
    $paket = lgn_paket($layanan, 60000, 30, 'Paket 30 Hari');

    $langganan = lgn_langganan(
        $this->pelanggan,
        $paket,
        Carbon::parse('2026-09-01 00:00:00'),
        Carbon::parse('2026-10-01 00:00:00'),
        SubscriptionStatus::Expired,
    );

    // Tab "Sudah Berakhir" memuat langganan tersebut.
    Livewire::actingAs($this->pelanggan)
        ->test(SubscriptionList::class)
        ->set('filter', 'kedaluwarsa')
        ->assertSee($layanan->name)
        ->assertSee('Kedaluwarsa');

    /*
     * Halaman perpanjangan langganan yang sudah berakhir dibuka lewat rutenya:
     * kartu langganan berakhir tidak merender tombol "Perpanjang" pada
     * subscription-list.blade.php (tombol itu hanya untuk langganan aktif).
     */
    $this->actingAs($this->pelanggan)
        ->get(route('subscription.renew', $langganan->id))
        ->assertOk()
        ->assertSee('sudah berakhir pada')
        ->assertSee('Masa aktif baru akan dimulai sejak pembayaran berhasil');

    // Selesaikan pembayaran simulasi atas paket yang sama.
    Livewire::actingAs($this->pelanggan)
        ->test(Checkout::class, ['plan' => $paket->id])
        ->set('paymentMethod', 'qris')
        ->call('checkout');

    $pesanan = Transaction::query()
        ->where('user_id', $this->pelanggan->id)
        ->where('plan_id', $paket->id)
        ->latest('id')
        ->firstOrFail();

    Livewire::actingAs($this->pelanggan)
        ->test(TransactionDetail::class, ['order' => $pesanan->order_code])
        ->call('pay', true);

    $baru = Subscription::query()->where('transaction_id', $pesanan->id)->firstOrFail();

    // Masa aktif baru dihitung mulai tanggal pembayaran dan langganan aktif kembali.
    expect($baru->started_at->toDateString())->toBe('2026-12-14')
        ->and($baru->ends_at->toDateString())->toBe('2027-01-13')
        ->and($baru->status)->toBe(SubscriptionStatus::Active)
        ->and($baru->isActive())->toBeTrue()
        ->and(Subscription::query()
            ->where('user_id', $this->pelanggan->id)
            ->active()
            ->whereHas('plan', fn ($q) => $q->where('service_id', $layanan->id))
            ->count())->toBe(1);

    $this->actingAs($this->pelanggan)
        ->get(route('subscription.index'))
        ->assertOk()
        ->assertSee('Berakhir '.$baru->ends_at->copy()->translatedFormat('d M Y'));
});

test('TC_PRIM_LGN_009 mengaktifkan perpanjangan otomatis pada kartu langganan', function () {
    $layanan = lgn_layanan('Layanan Auto Renew LGN');
    $paket = lgn_paket($layanan);

    $langganan = lgn_langganan(
        $this->pelanggan,
        $paket,
        now()->subDays(5),
        now()->addDays(25),
        SubscriptionStatus::Active,
        false,
    );

    // Keadaan awal: perpanjangan otomatis mati.
    Livewire::actingAs($this->pelanggan)
        ->test(SubscriptionList::class)
        ->assertSee('Perpanjangan Otomatis: Mati');

    // Nyalakan saklar perpanjangan otomatis.
    Livewire::actingAs($this->pelanggan)
        ->test(SubscriptionList::class)
        ->call('toggleAutoRenew', $langganan->id);

    expect($langganan->fresh()->auto_renew)->toBeTrue();

    // Kartu langganan menampilkan penanda perpanjangan otomatis aktif.
    Livewire::actingAs($this->pelanggan)
        ->test(SubscriptionList::class)
        ->assertSee('Perpanjangan Otomatis: Aktif')
        ->assertDontSee('Perpanjangan Otomatis: Mati');
});

/*
|--------------------------------------------------------------------------
| 13 Dashboard dan Laporan — TC_PRIM_DSH_001..007
|--------------------------------------------------------------------------
*/

test('TC_PRIM_DSH_001 kartu metrik dashboard menampilkan nilai sesuai data', function () {
    $penyediaA = lgn_penyedia('Penyedia Metrik A LGN');
    $penyediaB = lgn_penyedia('Penyedia Metrik B LGN');
    $kategori = Category::factory()->create(['name' => 'Kategori Metrik LGN']);

    $layananA = lgn_layanan('Layanan Metrik A LGN', $kategori, $penyediaA);
    $layananB = lgn_layanan('Layanan Metrik B LGN', $kategori, $penyediaB);

    $paketA = lgn_paket($layananA, 50000, 30, 'Paket Metrik A');
    $paketB = lgn_paket($layananA, 60000, 30, 'Paket Metrik B');
    lgn_paket($layananB, 70000, 30, 'Paket Nonaktif LGN', false);

    $pelangganDua = User::factory()->create(['name' => 'Pelanggan Dua LGN']);

    lgn_langganan($this->pelanggan, $paketA, now()->subDays(5), now()->addDays(25));
    $menunggu = lgn_pesanan($pelangganDua, $paketB, TransactionStatus::Pending);

    $komponen = Livewire::actingAs($this->admin)->test(Dashboard::class);
    $metrik = $komponen->viewData('metrics');

    expect($metrik['services']['value'])->toBe(2)
        ->and($metrik['plans']['value'])->toBe(3)
        ->and($metrik['providers']['value'])->toBe(2)
        ->and($metrik['users']['value'])->toBe(3) // admin + dua pelanggan
        ->and($metrik['active_subscriptions']['value'])->toBe(1)
        ->and($metrik['pending_transactions']['value'])->toBe(1)
        ->and($metrik['services']['hint'])->toBe('2 layanan aktif')
        ->and($metrik['plans']['hint'])->toBe('2 paket aktif')
        ->and($metrik['users']['hint'])->toBe('2 pelanggan')
        ->and($metrik['pending_transactions']['hint'])->toBe(Transaction::query()->count().' total transaksi');

    // Nilai dan keterangan pendukung benar-benar dirender pada kartu.
    $html = $komponen->html();

    expect(lgn_nilai_kartu($html, 'Layanan Terdaftar'))->toBe('2')
        ->and(lgn_nilai_kartu($html, 'Paket Langganan'))->toBe('3')
        ->and(lgn_nilai_kartu($html, 'Penyedia Layanan'))->toBe('2')
        ->and(lgn_nilai_kartu($html, 'Pengguna Terdaftar'))->toBe('3')
        ->and(lgn_nilai_kartu($html, 'Langganan Aktif'))->toBe('1')
        ->and(lgn_nilai_kartu($html, 'Transaksi Menunggu'))->toBe('1')
        ->and($html)->toContain('2 layanan aktif')
        ->and($html)->toContain('2 paket aktif')
        ->and($html)->toContain('2 pelanggan');

    // Administrator melihat angka yang sama lewat halaman dashboard.
    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Layanan Terdaftar')
        ->assertSee('Transaksi Menunggu')
        ->assertSee('0 akan berakhir');

    expect(Transaction::query()->where('status', TransactionStatus::Pending->value)
        ->whereKey($menunggu->id)->exists())->toBeTrue();
});

test('TC_PRIM_DSH_002 pendapatan bulan berjalan dan diagram pesanan 14 hari tampil', function () {
    $layanan = lgn_layanan('Layanan Pendapatan LGN');
    $paket = lgn_paket($layanan, 200000, 30, 'Paket Pendapatan');

    $awalBulanIni = now()->startOfMonth();
    $awalBulanLalu = now()->subMonthNoOverflow()->startOfMonth();

    lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid, [
        'amount' => 200000,
        'paid_at' => $awalBulanIni->copy()->addHours(2),
    ]);

    lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid, [
        'amount' => 50000,
        'paid_at' => $awalBulanLalu->copy()->addHours(2),
    ]);

    $komponen = Livewire::actingAs($this->admin)->test(Dashboard::class);
    $pendapatan = $komponen->viewData('revenue');

    expect($pendapatan['this_month'])->toBe(200000)
        ->and($pendapatan['last_month'])->toBe(50000)
        ->and($pendapatan['growth'])->toBe(300.0);

    $html = $komponen->html();

    // Pendapatan bulan berjalan tampil pada blok "Pendapatan Bulan Ini".
    preg_match('#Pendapatan Bulan Ini</h2>.*?<p[^>]*>\s*(Rp[0-9.]+)\s*</p>#su', $html, $cocok);

    expect($cocok[1] ?? null)->toBe(lgn_rupiah(200000))
        ->and($html)->toContain('Bulan lalu: '.lgn_rupiah(50000))
        ->and($html)->toContain('+300% dibanding bulan lalu')
        ->and($html)->toContain('Pesanan 14 Hari Terakhir');

    // Diagram batang memuat tepat 14 hari dan menghitung pesanan hari ini.
    expect(substr_count($html, 'wire:key="day-'))->toBe(14);

    $harian = collect($komponen->viewData('dailyTransactions'));

    expect($harian)->toHaveCount(14)
        ->and($harian->sum('count'))->toBe(2)
        ->and($harian->last()['date']->toDateString())->toBe(now()->toDateString())
        ->and($harian->last()['count'])->toBe(2);
});

test('TC_PRIM_DSH_003 komposisi status, produk terlaris, dan pesanan terbaru tampil', function () {
    $layananLaris = lgn_layanan('Layanan Laris LGN');
    $layananSepi = lgn_layanan('Layanan Sepi LGN');

    $paketLaris = lgn_paket($layananLaris, 80000, 30, 'Paket Laris');
    $paketSepi = lgn_paket($layananSepi, 40000, 30, 'Paket Sepi');

    $lunas = lgn_pesanan($this->pelanggan, $paketLaris, TransactionStatus::Paid);
    $batal = lgn_pesanan($this->pelanggan, $paketSepi, TransactionStatus::Cancelled);

    $komponen = Livewire::actingAs($this->admin)->test(Dashboard::class);

    // Komposisi status tampil sebagai bilah persentase.
    $komponen->assertSee('Komposisi Status Pesanan')
        ->assertSee('1 · 50%')
        ->assertSee('style="width: 50%"', false);

    // Produk terlaris beserta jumlah transaksinya.
    $terlaris = $komponen->viewData('topServices');

    expect($terlaris)->toHaveCount(1)
        ->and($terlaris->first()->name)->toBe($layananLaris->name)
        ->and((int) $terlaris->first()->total_transactions)->toBe(1);

    $komponen->assertSee('Produk Terlaris')->assertSee($layananLaris->name);

    // Tabel pesanan terbaru memuat kode, pelanggan, produk, nominal, dan status.
    $komponen->assertSee('Pesanan Terbaru')
        ->assertSee($lunas->order_code)
        ->assertSee($batal->order_code)
        ->assertSee($this->pelanggan->name)
        ->assertSee($layananLaris->name)
        ->assertSee($paketLaris->groupLabel())
        ->assertSee($lunas->formattedAmount())
        ->assertSee(TransactionStatus::Paid->label())
        ->assertSee(TransactionStatus::Cancelled->label());

    // Tautan "Lihat semua" menuju halaman Pesanan lengkap.
    $komponen->assertSee(route('admin.transactions.index'), false);

    $this->actingAs($this->admin)
        ->get(route('admin.transactions.index'))
        ->assertOk()
        ->assertSee('Manajemen Pesanan')
        ->assertSee($lunas->order_code)
        ->assertSee($batal->order_code);
});

test('TC_PRIM_DSH_006 kartu ringkasan laporan memuat pembanding bulan sebelumnya', function () {
    $layanan = lgn_layanan('Layanan Laporan LGN');
    $paket = lgn_paket($layanan, 150000, 30, 'Paket Laporan');

    $awalBulanIni = now()->startOfMonth();
    $awalBulanLalu = now()->subMonthNoOverflow()->startOfMonth();

    // Pendapatan: 150.000 bulan ini, 100.000 bulan lalu.
    lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid, [
        'amount' => 150000,
        'paid_at' => $awalBulanIni->copy()->addHours(3),
    ]);

    lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid, [
        'amount' => 100000,
        'paid_at' => $awalBulanLalu->copy()->addHours(3),
    ]);

    // Pengguna baru: dua bulan ini, satu bulan lalu (dimundurkan created_at).
    $penggunaAwalBulan = User::query()
        ->whereMonth('created_at', now()->month)
        ->whereYear('created_at', now()->year)
        ->count();

    User::factory()->create();
    User::factory()->create();
    lgn_mundurkan(User::factory()->create(), $awalBulanLalu->copy()->addDay());

    // Pembatalan: satu bulan ini, satu bulan lalu.
    lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Cancelled);
    lgn_mundurkan(
        lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Cancelled),
        $awalBulanLalu->copy()->addDays(2),
    );

    $komponen = Livewire::actingAs($this->admin)->test(Report::class);
    $kartu = collect($komponen->viewData('cards'))->keyBy('label');

    $harapanPengguna = $penggunaAwalBulan + 2;
    $pertumbuhanPengguna = round((($harapanPengguna - 1) / 1) * 100, 1);

    expect($kartu['Total Pesanan']['value'])->toBe(Number::format(Transaction::query()->count(), locale: 'id'))
        ->and($kartu['Pendapatan Bulan Ini']['value'])->toBe(lgn_rupiah(150000))
        ->and($kartu['Pendapatan Bulan Ini']['hint'])->toBe('+50% dibanding bulan lalu')
        ->and($kartu['Pengguna Baru']['value'])->toBe(Number::format($harapanPengguna, locale: 'id'))
        ->and($kartu['Pengguna Baru']['hint'])->toBe('+'.$pertumbuhanPengguna.'% dibanding bulan lalu')
        ->and($kartu['Pembatalan Bulan Ini']['value'])->toBe('1')
        ->and($kartu['Pembatalan Bulan Ini']['hint'])->toBe('+0% dibanding bulan lalu');

    // Keempat kartu benar-benar dirender beserta pembandingnya.
    $html = $komponen->html();

    expect(lgn_nilai_kartu($html, 'Total Pesanan'))->toBe(Number::format(Transaction::query()->count(), locale: 'id'))
        ->and(lgn_nilai_kartu($html, 'Pendapatan Bulan Ini'))->toBe(lgn_rupiah(150000))
        ->and(lgn_nilai_kartu($html, 'Pengguna Baru'))->toBe(Number::format($harapanPengguna, locale: 'id'))
        ->and(lgn_nilai_kartu($html, 'Pembatalan Bulan Ini'))->toBe('1')
        ->and($html)->toContain('+50% dibanding bulan lalu')
        ->and($html)->toContain('+'.$pertumbuhanPengguna.'% dibanding bulan lalu')
        ->and($html)->toContain('+0% dibanding bulan lalu');

    $this->actingAs($this->admin)
        ->get(route('admin.reports.index'))
        ->assertOk()
        ->assertSee('Total Pesanan')
        ->assertSee('Pendapatan Bulan Ini')
        ->assertSee('Pengguna Baru')
        ->assertSee('Pembatalan Bulan Ini');
});

test('TC_PRIM_DSH_007 insight bulan ini menampilkan pertumbuhan dan pembatalan', function () {
    $layanan = lgn_layanan('Layanan Insight LGN');
    $paket = lgn_paket($layanan, 150000, 30, 'Paket Insight');

    $awalBulanIni = now()->startOfMonth();
    $awalBulanLalu = now()->subMonthNoOverflow()->startOfMonth();

    lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid, [
        'amount' => 150000,
        'paid_at' => $awalBulanIni->copy()->addHours(3),
    ]);

    lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid, [
        'amount' => 100000,
        'paid_at' => $awalBulanLalu->copy()->addHours(3),
    ]);

    $penggunaAwalBulan = User::query()
        ->whereMonth('created_at', now()->month)
        ->whereYear('created_at', now()->year)
        ->count();

    User::factory()->create();
    User::factory()->create();
    lgn_mundurkan(User::factory()->create(), $awalBulanLalu->copy()->addDay());

    // Hanya ada pembatalan bulan berjalan, sehingga insight memakai teks jumlah.
    lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Cancelled);

    $komponen = Livewire::actingAs($this->admin)->test(Report::class);
    $insight = collect($komponen->viewData('insights'))->keyBy('label');

    $harapanPengguna = $penggunaAwalBulan + 2;
    $pertumbuhanPengguna = round((($harapanPengguna - 1) / 1) * 100, 1);

    expect($insight['Pendapatan']['value'])->toBe(50.0)
        ->and($insight['Pengguna baru']['value'])->toBe($pertumbuhanPengguna)
        ->and($insight['Pembatalan']['value'])->toBeNull()
        ->and($insight['Pembatalan']['text'])->toBe('1 pembatalan bulan ini');

    // Bagian "Insight Bulan Ini" menampilkan ketiga keterangan tersebut.
    $html = $komponen->html();

    expect($html)->toContain('Insight Bulan Ini')
        ->and($html)->toContain('+50%')
        ->and($html)->toContain('+'.$pertumbuhanPengguna.'%')
        ->and($html)->toContain('1 pembatalan bulan ini')
        ->and($html)->toContain('Dibandingkan bulan lalu');

    $this->actingAs($this->admin)
        ->get(route('admin.reports.index'))
        ->assertOk()
        ->assertSee('Insight Bulan Ini');
});

/*
|--------------------------------------------------------------------------
| 14 Pesanan Admin — TC_PRIM_ORD_001..010
|--------------------------------------------------------------------------
*/

test('TC_PRIM_ORD_001 halaman manajemen pesanan memuat kartu ringkasan dan kolom tabel', function () {
    $layanan = lgn_layanan('Layanan Pesanan LGN');
    $paket = lgn_paket($layanan, 120000, 30, 'Paket Pesanan');

    $menunggu = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Pending);
    $selesai = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid);
    $batal = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Cancelled);

    $komponen = Livewire::actingAs($this->admin)->test(TransactionManager::class);
    $kartu = collect($komponen->viewData('summaryCards'))->keyBy('label');

    expect($kartu['Total Pesanan']['value'])->toBe('3')
        ->and($kartu['Menunggu']['value'])->toBe('1')
        ->and($kartu['Selesai Hari Ini']['value'])->toBe('1')
        ->and($kartu['Dibatalkan']['value'])->toBe('1');

    $html = $komponen->html();

    expect(lgn_nilai_kartu($html, 'Total Pesanan'))->toBe('3')
        ->and(lgn_nilai_kartu($html, 'Menunggu'))->toBe('1')
        ->and(lgn_nilai_kartu($html, 'Selesai Hari Ini'))->toBe('1')
        ->and(lgn_nilai_kartu($html, 'Dibatalkan'))->toBe('1');

    // Kolom tabel pesanan sesuai dokumen.
    $html = $komponen->html();

    expect($html)->toContain('ID Pesanan')
        ->and($html)->toContain('Tanggal')
        ->and($html)->toContain('Pelanggan')
        ->and($html)->toContain('Produk')
        ->and($html)->toContain('Metode Pembayaran')
        ->and($html)->toContain('Total')
        ->and($html)->toContain('Status')
        ->and($html)->toContain('Aksi');

    $komponen->assertSee($menunggu->order_code)
        ->assertSee($selesai->order_code)
        ->assertSee($batal->order_code)
        ->assertSee($this->pelanggan->name)
        ->assertSee($layanan->name)
        ->assertSee($paket->groupLabel())
        ->assertSee($menunggu->formattedAmount())
        ->assertSee(TransactionStatus::Pending->label())
        ->assertSee(TransactionStatus::Paid->label())
        ->assertSee(TransactionStatus::Cancelled->label());

    $this->actingAs($this->admin)
        ->get(route('admin.transactions.index'))
        ->assertOk()
        ->assertSee('Manajemen Pesanan')
        ->assertSee($menunggu->order_code);
});

test('TC_PRIM_ORD_004 menandai pesanan berhasil membentuk langganan', function () {
    $layanan = lgn_layanan('Layanan Tandai LGN');
    $paket = lgn_paket($layanan, 99000, 30, 'Paket Tandai');

    $menunggu = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Pending, [
        'payment_method' => 'transfer',
        'payment_method_label' => 'Transfer Bank Virtual Account',
    ]);

    expect($menunggu->isPayable())->toBeTrue()
        ->and(Subscription::query()->where('transaction_id', $menunggu->id)->exists())->toBeFalse();

    // Tombol tandai berhasil tersedia pada baris pesanan menunggu.
    $this->actingAs($this->admin)
        ->get(route('admin.transactions.index'))
        ->assertOk()
        ->assertSee('markAsPaid('.$menunggu->id.')', false)
        ->assertSee($menunggu->order_code)
        ->assertSee($menunggu->formattedAmount());

    Livewire::actingAs($this->admin)
        ->test(TransactionManager::class)
        ->call('markAsPaid', $menunggu->id);

    $menunggu->refresh();

    expect($menunggu->status)->toBe(TransactionStatus::Paid)
        ->and($menunggu->paid_at)->not->toBeNull()
        ->and($menunggu->payment_reference)->not->toBeNull()
        ->and($menunggu->payment_method)->toBe('transfer');

    // Langganan pelanggan terbentuk otomatis dari pesanan yang ditandai lunas.
    $langganan = Subscription::query()->where('transaction_id', $menunggu->id)->firstOrFail();

    expect($langganan->user_id)->toBe($this->pelanggan->id)
        ->and($langganan->plan_id)->toBe($paket->id)
        ->and($langganan->status)->toBe(SubscriptionStatus::Active)
        ->and($langganan->isActive())->toBeTrue()
        ->and($langganan->started_at->toDateString())->toBe(now()->toDateString());

    // Kartu ringkasan mengikuti perubahan status.
    $setelah = Livewire::actingAs($this->admin)->test(TransactionManager::class);

    expect(lgn_nilai_kartu($setelah->html(), 'Selesai Hari Ini'))->toBe('1')
        ->and(lgn_nilai_kartu($setelah->html(), 'Menunggu'))->toBe('0');
});

test('TC_PRIM_ORD_006 penandaan ulang pesanan berstatus final ditolak sistem', function () {
    $layanan = lgn_layanan('Layanan Final LGN');
    $paket = lgn_paket($layanan, 45000, 30, 'Paket Final');

    $lunas = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid, ['paid_at' => now()]);
    $gagal = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Failed);
    $kedaluwarsa = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Expired, [
        'expires_at' => now()->subDay(),
    ]);

    // Pesanan lunas tidak menawarkan tombol tandai berhasil/gagal lagi.
    $this->actingAs($this->admin)
        ->get(route('admin.transactions.index'))
        ->assertOk()
        ->assertDontSee('markAsPaid('.$lunas->id.')', false)
        ->assertDontSee('markAsFailed('.$lunas->id.')', false)
        ->assertSee('bukaFormKredensial('.$lunas->id.')', false);

    // Bila dipaksa, sistem menolak dengan pesan dan status tidak berubah.
    Livewire::actingAs($this->admin)
        ->test(TransactionManager::class)
        ->call('markAsFailed', $lunas->id)
        ->assertDispatched(
            'toast-show',
            fn ($nama, $params) => str_contains($params['slots']['text'] ?? '', 'tidak dapat ditandai gagal'),
        );

    expect($lunas->fresh()->status)->toBe(TransactionStatus::Paid);

    Livewire::actingAs($this->admin)
        ->test(TransactionManager::class)
        ->call('markAsPaid', $gagal->id)
        ->assertDispatched(
            'toast-show',
            fn ($nama, $params) => str_contains($params['slots']['text'] ?? '', 'tidak dapat dibayar lagi'),
        );

    expect($gagal->fresh()->status)->toBe(TransactionStatus::Failed)
        ->and($gagal->fresh()->paid_at)->toBeNull()
        ->and(Subscription::query()->where('transaction_id', $gagal->id)->exists())->toBeFalse();

    // Pesanan kedaluwarsa pun tidak berubah statusnya.
    Livewire::actingAs($this->admin)
        ->test(TransactionManager::class)
        ->call('markAsPaid', $kedaluwarsa->id);

    expect($kedaluwarsa->fresh()->status)->toBe(TransactionStatus::Expired)
        ->and(Subscription::query()->where('transaction_id', $kedaluwarsa->id)->exists())->toBeFalse();
});

test('TC_PRIM_ORD_007 admin membagikan kode login dan pembeli diberi tahu', function () {
    $layanan = lgn_layanan('Layanan Kode Admin LGN');
    $paket = lgn_paket($layanan, 65000, 30, 'Paket Kode');
    $lunas = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid);

    $komponen = Livewire::actingAs($this->admin)->test(TransactionManager::class);

    $komponen->call('bukaFormKredensial', $lunas->id)
        ->assertSet('kredensialTransaksiId', $lunas->id)
        ->assertSee('Bagikan Kode Login')
        ->set('kredensialLogin', 'akun.contoh@mail.com')
        ->set('kredensialSandi', 'Contoh#123')
        ->set('kredensialProfil', 'Profil 1')
        ->set('kredensialPin', '1234')
        ->set('kredensialCatatan', 'Jangan ubah sandi')
        ->call('simpanKredensial')
        ->assertHasNoErrors()
        ->assertSet('kredensialTransaksiId', null);

    $kredensial = ServiceCredential::query()->where('transaction_id', $lunas->id)->firstOrFail();

    expect($kredensial->user_id)->toBe($this->pelanggan->id)
        ->and($kredensial->login_code)->toBe('akun.contoh@mail.com')
        ->and($kredensial->password_code)->toBe('Contoh#123')
        ->and($kredensial->profile_name)->toBe('Profil 1')
        ->and($kredensial->pin_code)->toBe('1234')
        ->and($kredensial->notes)->toBe('Jangan ubah sandi')
        ->and($kredensial->delivered_at)->not->toBeNull();

    // Notifikasi "kode login siap dipakai" terkirim kepada pembeli.
    $notifikasi = BuyerNotification::query()->where('user_id', $this->pelanggan->id)->firstOrFail();

    expect($notifikasi->type)->toBe(BuyerNotificationType::LoginCodeReady)
        ->and($notifikasi->title)->toBe('Kode login siap dipakai')
        ->and($notifikasi->url)->toBe(route('profile.login-code'))
        ->and($notifikasi->transaction_id)->toBe($lunas->id)
        ->and($notifikasi->isUnread())->toBeTrue();

    // Kredensial tampil pada halaman Kode Login pembeli.
    Livewire::actingAs($this->pelanggan)
        ->test('profile.login-code')
        ->assertSee($layanan->name)
        ->call('toggle', $kredensial->id)
        ->assertSee('akun.contoh@mail.com')
        ->assertSee('Contoh#123')
        ->assertSee('Profil 1')
        ->assertSee('1234')
        ->assertSee('Jangan ubah sandi');

    $this->actingAs($this->pelanggan)
        ->get(route('profile.orders'))
        ->assertOk()
        ->assertSee('Kode Login Tersedia');
});

test('TC_PRIM_ORD_010 halaman pemantauan pembayaran memuat kartu ringkasan dan tabel', function () {
    $layanan = lgn_layanan('Layanan Pembayaran LGN');
    $paket = lgn_paket($layanan, 100000, 30, 'Paket Bayar');

    $lunas = lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Paid, [
        'payment_method' => 'transfer',
        'payment_method_label' => 'Transfer Bank Virtual Account',
    ]);

    lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Pending, [
        'payment_method' => 'qris',
        'payment_method_label' => 'QRIS',
    ]);

    lgn_pesanan($this->pelanggan, $paket, TransactionStatus::Cancelled, [
        'payment_method' => 'ewallet',
        'payment_method_label' => 'Dompet Digital (E-Wallet)',
    ]);

    $komponen = Livewire::actingAs($this->admin)->test(PaymentManager::class);
    $kartu = collect($komponen->viewData('cards'))->keyBy('label');

    expect($kartu['Total Pendapatan']['value'])->toBe(lgn_rupiah(100000))
        ->and($kartu['Transaksi Berhasil']['value'])->toBe('1')
        ->and($kartu['Menunggu Pembayaran']['value'])->toBe('1')
        ->and($kartu['Dibatalkan']['value'])->toBe(lgn_rupiah(100000));

    $html = $komponen->html();

    expect(lgn_nilai_kartu($html, 'Total Pendapatan'))->toBe(lgn_rupiah(100000))
        ->and(lgn_nilai_kartu($html, 'Transaksi Berhasil'))->toBe('1')
        ->and(lgn_nilai_kartu($html, 'Menunggu Pembayaran'))->toBe('1')
        ->and(lgn_nilai_kartu($html, 'Dibatalkan'))->toBe(lgn_rupiah(100000));

    // Kolom tabel pembayaran sesuai dokumen.
    expect($html)->toContain('ID Transaksi')
        ->and($html)->toContain('Pelanggan')
        ->and($html)->toContain('Metode')
        ->and($html)->toContain('Jumlah')
        ->and($html)->toContain('Status');

    $komponen->assertSee('Tanggal & Waktu')
        ->assertSee($lunas->order_code)
        ->assertSee($this->pelanggan->name)
        ->assertSee('Transfer Bank Virtual Account')
        ->assertSee('QRIS')
        ->assertSee('Dompet Digital (E-Wallet)')
        ->assertSee($lunas->formattedAmount())
        ->assertSee($lunas->fresh()->created_at->format('H:i:s'))
        ->assertSee(TransactionStatus::Paid->label())
        ->assertSee(TransactionStatus::Pending->label())
        ->assertSee(TransactionStatus::Cancelled->label());

    $this->actingAs($this->admin)
        ->get(route('admin.payments.index'))
        ->assertOk()
        ->assertSee('Manajemen Pembayaran')
        ->assertSee($lunas->order_code);
});

/*
|--------------------------------------------------------------------------
| 15 Layanan dan Paket — TC_PRIM_LYN_001..012
|--------------------------------------------------------------------------
*/

test('TC_PRIM_LYN_001 admin menambah kategori dan kategori menjadi pilihan filter katalog', function () {
    $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class);

    $komponen->call('create')
        ->assertSet('showModal', true)
        ->set('name', 'Edukasi')
        ->set('icon', 'book-open')
        ->set('description', 'Layanan belajar')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false);

    $kategori = Category::query()->where('name', 'Edukasi')->firstOrFail();

    expect($kategori->slug)->toBe('edukasi')
        ->and($kategori->icon)->toBe('book-open')
        ->and($kategori->description)->toBe('Layanan belajar');

    // Kategori tampil pada tabel kategori beserta slug dan deskripsinya.
    $this->actingAs($this->admin)
        ->get(route('admin.categories.index'))
        ->assertOk()
        ->assertSee('Kelola Kategori')
        ->assertSee('Edukasi')
        ->assertSee('edukasi')
        ->assertSee('Layanan belajar');

    /*
     * Filter katalog publik hanya menawarkan kategori yang memiliki layanan
     * aktif (Category::scopeWithActiveServices), sehingga satu layanan pada
     * kategori baru ditambahkan lebih dulu sebelum filter diperiksa.
     */
    $layanan = lgn_layanan('Kursus Daring LGN', $kategori);

    $this->get(route('catalog.index'))
        ->assertOk()
        ->assertSee('<option value="edukasi">Edukasi</option>', false);

    // Kategori baru benar-benar menyaring katalog sesuai isinya.
    Livewire::test(ServiceList::class)
        ->set('category', 'edukasi')
        ->assertSee('Kursus Daring LGN')
        ->assertViewHas('services', fn ($services) => $services->pluck('id')->all() === [$layanan->id]);
});

test('TC_PRIM_LYN_002 kategori tanpa nama ditolak dengan pesan validasi', function () {
    $jumlahAwal = Category::query()->count();

    $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class);

    $komponen->call('create')
        ->set('name', '')
        ->set('description', 'Kategori tanpa nama')
        ->call('save')
        ->assertHasErrors(['name' => 'required'])
        ->assertSet('showModal', true);

    // Kategori tidak tersimpan.
    expect(Category::query()->count())->toBe($jumlahAwal)
        ->and(Category::query()->where('description', 'Kategori tanpa nama')->exists())->toBeFalse();

    // Pesan validasi tampil pada formulir.
    $komponen->assertSee(__('validation.required', ['attribute' => 'nama kategori']));
});

test('TC_PRIM_LYN_006 admin menambah layanan dan layanan tampil di katalog publik', function () {
    $penyedia = lgn_penyedia('Penyedia Layanan Baru LGN');
    $kategori = Category::factory()->create(['name' => 'Kategori Layanan Baru LGN']);

    Livewire::actingAs($this->admin)
        ->test(ServiceManager::class)
        ->call('create')
        ->set('providerId', $penyedia->id)
        ->set('categoryId', $kategori->id)
        ->set('name', 'Layanan Contoh')
        ->set('tagline', 'Tagline layanan contoh')
        ->set('description', 'Deskripsi layanan contoh untuk pengujian.')
        ->set('website', 'https://layanan-contoh.example.id')
        ->set('isActive', true)
        ->call('save')
        ->assertHasNoErrors();

    $layanan = Service::query()->where('name', 'Layanan Contoh')->firstOrFail();

    expect($layanan->slug)->toBe('layanan-contoh')
        ->and($layanan->provider_id)->toBe($penyedia->id)
        ->and($layanan->category_id)->toBe($kategori->id)
        ->and($layanan->is_active)->toBeTrue()
        ->and($layanan->tagline)->toBe('Tagline layanan contoh')
        ->and($layanan->description)->toBe('Deskripsi layanan contoh untuk pengujian.')
        ->and($layanan->website)->toBe('https://layanan-contoh.example.id');

    // Tampil pada tabel layanan panel pengelola.
    $this->actingAs($this->admin)
        ->get(route('admin.services.index'))
        ->assertOk()
        ->assertSee('Kelola Layanan')
        ->assertSee('Layanan Contoh')
        ->assertSee('layanan-contoh')
        ->assertSee($kategori->name)
        ->assertSee($penyedia->name)
        ->assertSee('Aktif');

    // Tampil pada katalog publik.
    $this->get(route('catalog.index', ['q' => 'Layanan Contoh']))
        ->assertOk()
        ->assertSee('Layanan Contoh');

    expect(Livewire::test(ServiceList::class)
        ->set('search', 'Layanan Contoh')
        ->viewData('services')
        ->pluck('id'))->toContain($layanan->id);
});

test('TC_PRIM_LYN_008 layanan nonaktif tersimpan tetapi tidak tampil di katalog publik', function () {
    $penyedia = lgn_penyedia('Penyedia Nonaktif LGN');
    $kategori = Category::factory()->create(['name' => 'Kategori Nonaktif LGN']);

    Livewire::actingAs($this->admin)
        ->test(ServiceManager::class)
        ->call('create')
        ->set('providerId', $penyedia->id)
        ->set('categoryId', $kategori->id)
        ->set('name', 'Layanan Tidak Aktif LGN')
        ->set('tagline', 'Layanan yang disembunyikan dari katalog')
        ->set('isActive', false)
        ->call('save')
        ->assertHasNoErrors();

    $layanan = Service::query()->where('name', 'Layanan Tidak Aktif LGN')->firstOrFail();

    expect($layanan->is_active)->toBeFalse()
        ->and($layanan->provider_id)->toBe($penyedia->id);

    // Tersimpan dan tampil pada tabel layanan, lengkap dengan status Nonaktif.
    $this->actingAs($this->admin)
        ->get(route('admin.services.index'))
        ->assertOk()
        ->assertSee('Layanan Tidak Aktif LGN')
        ->assertSee('Nonaktif');

    /*
     * Tidak tampil pada katalog publik. Kata kunci pencarian tetap muncul pada
     * ringkasan filter, sehingga yang diperiksa adalah kartu layanannya: tautan
     * menuju halaman detail layanan tersebut tidak dirender sama sekali.
     */
    $this->get(route('catalog.index', ['q' => 'Layanan Tidak Aktif LGN']))
        ->assertOk()
        ->assertSee('Tidak ada layanan yang cocok')
        ->assertDontSee(route('catalog.show', $layanan->slug), false);

    expect(Livewire::test(ServiceList::class)
        ->set('search', 'Layanan Tidak Aktif LGN')
        ->viewData('services')
        ->total())->toBe(0);

    // Halaman detailnya pun tidak dapat dibuka pengunjung.
    $this->get(route('catalog.show', $layanan->slug))->assertNotFound();
});

test('TC_PRIM_LYN_012 admin mengubah harga dan menonaktifkan paket', function () {
    $layanan = lgn_layanan('Layanan Paket LGN');
    $tetap = lgn_paket($layanan, 30000, 30, 'Paket Tetap LGN');
    $diubah = lgn_paket($layanan, 60000, 30, 'Paket Diubah LGN');

    Livewire::actingAs($this->admin)
        ->test(PlanManager::class, ['service' => $layanan->slug])
        ->call('edit', $diubah->id)
        ->assertSet('price', 60000)
        ->assertSet('isActive', true)
        ->set('price', 55000)
        ->set('isActive', false)
        ->call('save')
        ->assertHasNoErrors();

    $diubah->refresh();

    expect($diubah->price)->toBe(55000)
        ->and($diubah->is_active)->toBeFalse()
        ->and($tetap->fresh()->is_active)->toBeTrue()
        ->and($tetap->fresh()->price)->toBe(30000);

    // Perubahan tersimpan pada kartu paket di panel pengelola.
    $this->actingAs($this->admin)
        ->get(route('admin.plans.index', $layanan->slug))
        ->assertOk()
        ->assertSee('Paket Diubah LGN')
        ->assertSee(lgn_rupiah(55000))
        ->assertSee('Nonaktif');

    // Paket nonaktif tidak tampil pada halaman detail layanan publik.
    $this->get(route('catalog.show', $layanan->slug))
        ->assertOk()
        ->assertSee('Pilih paket langganan')
        ->assertSee($tetap->name)
        ->assertSee($tetap->formattedPrice())
        ->assertDontSee('Paket Diubah LGN');

    expect($layanan->plans()->where('is_active', true)->pluck('name')->all())->toBe(['Paket Tetap LGN']);
});
