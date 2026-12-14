<?php

use App\Enums\BuyerNotificationType;
use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Enums\TransactionStatus;
use App\Enums\UserStatus;
use App\Models\BuyerNotification;
use App\Models\Category;
use App\Models\Plan;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Voucher;
use Database\Seeders\CatalogSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;
use Modules\Admin\Livewire\Provider\Dashboard as ProviderDashboard;
use Modules\Admin\Livewire\Provider\PlanManager as ProviderPlanManager;
use Modules\Admin\Livewire\Provider\ServiceManager as ProviderServiceManager;
use Modules\Admin\Livewire\SettingsNotification;
use Modules\Admin\Livewire\SettingsProfile;
use Modules\Admin\Livewire\SubscriptionManager;
use Modules\Admin\Livewire\TransactionManager;
use Modules\Admin\Livewire\UserManager;
use Modules\Admin\Livewire\VoucherManager;
use Modules\Subscription\Livewire\SubscriptionList;

/*
|--------------------------------------------------------------------------
| Test Case PRIM — fitur 16 s.d. 21
|--------------------------------------------------------------------------
|
| Satu pengujian untuk setiap test case pada dokumen resmi:
|   16 Pengguna dan Peran        — TC_PRIM_USR_001..009
|   17 Langganan Admin           — TC_PRIM_SUB_001..006
|   18 Voucher dan Refund        — TC_PRIM_ADM_002..011
|   19 Pengaturan Admin          — TC_PRIM_SET_001..008
|   20 Panel Penyedia            — TC_PRIM_PNY_001..011
|   21 Hak Akses                — TC_PRIM_RBC_001..006
|
| Setiap pengujian memeriksa "Harapan" secara nyata: isi basis data, teks yang
| dirender, state komponen, atau status akses halaman — bukan hanya status 200.
|
*/

beforeEach(function () {
    $this->seed(CatalogSeeder::class);
});

/*
|--------------------------------------------------------------------------
| Helper khusus berkas ini (awalan usr_pl_ agar tidak bentrok)
|--------------------------------------------------------------------------
*/

/** Administrator biasa. */
function usr_pl_admin(array $attributes = []): User
{
    return User::factory()->admin()->create($attributes);
}

/** Administrator tingkat Super Admin. */
function usr_pl_super_admin(array $attributes = []): User
{
    return User::factory()->superAdmin()->create($attributes);
}

/** Paket aktif berdurasi 30 hari dari katalog contoh. */
function usr_pl_paket(): Plan
{
    return Plan::query()
        ->where('is_active', true)
        ->where('duration_days', 30)
        ->orderBy('id')
        ->firstOrFail();
}

/** Langganan milik pengguna tertentu pada paket tertentu. */
function usr_pl_langganan(User $user, Plan $plan, array $attributes = []): Subscription
{
    return Subscription::factory()->create(array_merge([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
    ], $attributes));
}

/** Potongan HTML satu baris tabel berdasarkan atribut wire:key. */
function usr_pl_row(string $html, string $key): string
{
    $pattern = '/<tr\b[^>]*wire:key="'.preg_quote($key, '/').'"[^>]*>.*?<\/tr>/s';

    return preg_match($pattern, $html, $cocok) === 1 ? $cocok[0] : '';
}

/** Potongan HTML elemen pertama dengan nama tag tertentu. */
function usr_pl_tag(string $html, string $tag): string
{
    $pattern = '/<'.$tag.'\b[^>]*>.*?<\/'.$tag.'>/s';

    return preg_match($pattern, $html, $cocok) === 1 ? $cocok[0] : '';
}

/**
 * Potongan HTML elemen terakhir dengan nama tag tertentu.
 *
 * Dipakai untuk mengambil kartu identitas pada halaman pengaturan, karena
 * elemen <aside> pertama adalah bilah samping milik tata letak panel.
 */
function usr_pl_last_tag(string $html, string $tag): string
{
    $pattern = '/<'.$tag.'\b[^>]*>.*?<\/'.$tag.'>/s';

    if (preg_match_all($pattern, $html, $semua) === false || $semua[0] === []) {
        return '';
    }

    return $semua[0][count($semua[0]) - 1];
}

/** Predikat untuk memeriksa isi toast Flux yang dikirim komponen. */
function usr_pl_toast(string $teks): Closure
{
    return fn (string $nama, array $params): bool => $nama === 'toast-show'
        && str_contains((string) ($params['slots']['text'] ?? ''), $teks);
}

/*
|--------------------------------------------------------------------------
| 16 — Pengguna dan Peran
|--------------------------------------------------------------------------
*/

test('TC_PRIM_USR_001 halaman pengguna menampilkan kartu ringkasan dan tabel', function () {
    $admin = usr_pl_admin(['name' => 'Admin Pengguna']);

    $aktif = User::factory()->create([
        'name' => 'Pelanggan Aktif',
        'status' => UserStatus::Aktif,
        'last_login_at' => now()->subDays(2),
    ]);
    $nonAktif = User::factory()->create([
        'name' => 'Pelanggan Nonaktif',
        'status' => UserStatus::NonAktif,
    ]);
    $suspend = User::factory()->create([
        'name' => 'Pelanggan Suspend',
        'status' => UserStatus::Suspend,
    ]);

    // Satu pesanan agar kolom jumlah Pesanan berisi angka nyata.
    $paket = usr_pl_paket();

    Transaction::factory()->paid()->create([
        'user_id' => $aktif->id,
        'plan_id' => $paket->id,
        'amount' => $paket->price,
    ]);

    $komponen = Livewire::actingAs($admin)->test(UserManager::class);

    $cards = collect($komponen->viewData('cards'))->keyBy('label');

    expect($cards->keys()->all())->toBe([
        'Total Pengguna',
        'Aktif',
        'Non-aktif',
        'Disuspend',
    ])->and($cards['Total Pengguna']['value'])->toBe((string) User::query()->count())
        ->and($cards['Aktif']['value'])->toBe('2')
        ->and($cards['Non-aktif']['value'])->toBe('1')
        ->and($cards['Disuspend']['value'])->toBe('1')
        ->and($cards['Aktif']['hint'])->toContain('% dari total')
        ->and($cards['Non-aktif']['hint'])->toContain('% dari total')
        ->and($cards['Disuspend']['hint'])->toContain('% dari total');

    $komponen->assertSee('Total Pengguna')
        ->assertSee('Non-aktif')
        ->assertSee('Disuspend')
        ->assertSee('No. Telepon')
        ->assertSee('Role')
        ->assertSee('Status')
        ->assertSee('Tgl. Daftar')
        ->assertSee('Pesanan')
        ->assertSee('Terakhir Login');

    $html = $komponen->html();

    $barisAktif = usr_pl_row($html, 'user-'.$aktif->id);

    expect($barisAktif)->toContain('Pelanggan Aktif')
        ->toContain($aktif->email)
        ->toContain('Pelanggan')
        ->toContain('Aktif')
        ->toContain('>1</td>')
        ->toContain($aktif->fresh()->last_login_at->diffForHumans());

    expect(usr_pl_row($html, 'user-'.$nonAktif->id))->toContain('Non-aktif')
        ->and(usr_pl_row($html, 'user-'.$suspend->id))->toContain('Suspend');
});

test('TC_PRIM_USR_004 admin biasa mengubah peran pelanggan menjadi penyedia', function () {
    $admin = usr_pl_admin();
    $pelanggan = User::factory()->create(['name' => 'Calon Penyedia']);

    // Data penyedia ditautkan ke akun, tetapi perannya masih Pelanggan.
    Provider::factory()->create([
        'user_id' => $pelanggan->id,
        'name' => 'Penyedia Calon',
    ]);

    // Sebelum peran diubah, akun pelanggan belum boleh masuk panel penyedia.
    $this->actingAs($pelanggan)
        ->get(route('provider.dashboard'))
        ->assertForbidden();

    $komponen = Livewire::actingAs($admin)
        ->test(UserManager::class)
        ->call('changeRole', $pelanggan->id, Role::Provider->value);

    expect($pelanggan->fresh()->role)->toBe(Role::Provider);

    // Peran baru langsung tampil pada baris tabel tanpa berpindah halaman.
    $baris = usr_pl_row($komponen->html(), 'user-'.$pelanggan->id);

    expect($baris)->toContain('Calon Penyedia')
        ->toContain('Penyedia Layanan');

    $komponen->assertSee('Calon Penyedia');

    // Kunjungan berikutnya memakai hak akses peran yang baru.
    $this->actingAs($pelanggan->fresh())
        ->get(route('provider.dashboard'))
        ->assertOk();
});

test('TC_PRIM_USR_005 admin biasa hanya mendapat pilihan pelanggan dan penyedia', function () {
    $admin = usr_pl_admin();
    $pengguna = User::factory()->create(['name' => 'Pengguna Pilihan']);

    $komponen = Livewire::actingAs($admin)->test(UserManager::class);

    expect($komponen->viewData('roleOptions'))->toBe([
        Role::User->value => 'Pelanggan',
        Role::Provider->value => 'Penyedia Layanan',
    ])->and($komponen->viewData('isSuperAdmin'))->toBeFalse();

    $html = $komponen->html();

    expect($html)->toContain("changeRole({$pengguna->id}, 'user')")
        ->toContain("changeRole({$pengguna->id}, 'provider')")
        ->not->toContain("changeRole({$pengguna->id}, 'admin')");

    expect(usr_pl_row($html, 'user-'.$pengguna->id))->toContain('Pelanggan');
});

test('TC_PRIM_USR_006 super admin mengangkat pelanggan menjadi administrator', function () {
    $super = usr_pl_super_admin();
    $pelanggan = User::factory()->create(['name' => 'Kandidat Admin']);

    $komponen = Livewire::actingAs($super)->test(UserManager::class);

    expect($komponen->viewData('roleOptions'))->toHaveKey(Role::Admin->value)
        ->and($komponen->html())->toContain("changeRole({$pelanggan->id}, 'admin')");

    $komponen->call('changeRole', $pelanggan->id, Role::Admin->value);

    expect($pelanggan->fresh()->role)->toBe(Role::Admin)
        ->and($pelanggan->fresh()->isAdmin())->toBeTrue();

    // Pengguna tersebut kini dapat membuka panel pengelola.
    $this->actingAs($pelanggan->fresh())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Dashboard');
});

test('TC_PRIM_USR_009 sistem menolak admin mengubah peran atau status akunnya sendiri', function () {
    $admin = usr_pl_admin(['name' => 'Admin Sendiri']);

    $ubahPeran = Livewire::actingAs($admin)
        ->test(UserManager::class)
        ->call('changeRole', $admin->id, Role::User->value)
        ->assertDispatched('toast-show', usr_pl_toast('peran akun Anda sendiri'));

    expect($admin->fresh()->role)->toBe(Role::Admin)
        ->and(usr_pl_row($ubahPeran->html(), 'user-'.$admin->id))->toContain('Administrator');

    $ubahStatus = Livewire::actingAs($admin)
        ->test(UserManager::class)
        ->call('changeStatus', $admin->id, UserStatus::Suspend->value)
        ->assertDispatched('toast-show', usr_pl_toast('status akun Anda sendiri'));

    expect($admin->fresh()->status)->toBe(UserStatus::Aktif)
        ->and(usr_pl_row($ubahStatus->html(), 'user-'.$admin->id))->toContain('Aktif');
});

/*
|--------------------------------------------------------------------------
| 17 — Langganan Admin
|--------------------------------------------------------------------------
*/

test('TC_PRIM_SUB_001 halaman langganan menampilkan kartu ringkasan dan kolom tabel', function () {
    $admin = usr_pl_admin();
    $paket = usr_pl_paket();

    $pemilikJauh = User::factory()->create(['name' => 'Langganan Jauh']);
    $pemilikDekat = User::factory()->create(['name' => 'Langganan Dekat']);
    $pemilikHabis = User::factory()->create(['name' => 'Langganan Habis']);

    $jauh = usr_pl_langganan($pemilikJauh, $paket, [
        'started_at' => now()->subDays(10),
        'ends_at' => now()->addDays(20),
        'auto_renew' => true,
    ]);
    $dekat = usr_pl_langganan($pemilikDekat, $paket, [
        'started_at' => now()->subDays(25),
        'ends_at' => now()->addDays(5),
    ]);
    $habis = usr_pl_langganan($pemilikHabis, $paket, [
        'status' => SubscriptionStatus::Expired,
        'started_at' => now()->subDays(60),
        'ends_at' => now()->subDays(30),
    ]);

    $komponen = Livewire::actingAs($admin)->test(SubscriptionManager::class);

    $cards = collect($komponen->viewData('cards'))->keyBy('label');

    expect($cards->keys()->all())->toBe([
        'Langganan Aktif',
        'Akan Berakhir',
        'Sudah Berakhir',
        'Perpanjangan Otomatis',
    ])->and($cards['Langganan Aktif']['value'])->toBe('2')
        ->and($cards['Akan Berakhir']['value'])->toBe('1')
        ->and($cards['Sudah Berakhir']['value'])->toBe('1')
        ->and($cards['Perpanjangan Otomatis']['value'])->toBe('1');

    // Judul kolom pada tabel langganan.
    $komponen->assertSee('Pelanggan')
        ->assertSee('Layanan')
        ->assertSee('Paket')
        ->assertSee('Mulai')
        ->assertSee('Berakhir')
        ->assertSee('Sisa')
        ->assertSee('Perpanjangan')
        ->assertSee('Status');

    $html = $komponen->html();

    $barisJauh = usr_pl_row($html, 'langganan-'.$jauh->id);
    expect($barisJauh)->toContain('Langganan Jauh')
        ->toContain($paket->service->name)
        ->toContain('20 hari')
        ->toContain('prim-badge bg-status-done-bg text-status-done-fg">Aktif');

    expect(usr_pl_row($html, 'langganan-'.$dekat->id))->toContain('5 hari');

    $barisHabis = usr_pl_row($html, 'langganan-'.$habis->id);
    expect($barisHabis)->toContain('Langganan Habis')
        ->toContain('Berakhir')
        ->toContain('—');
});

test('TC_PRIM_SUB_003 penyaring kondisi langganan menampilkan kelompok yang sesuai', function () {
    $admin = usr_pl_admin();
    $paket = usr_pl_paket();
    $pelanggan = User::factory()->create();

    $aktif = usr_pl_langganan($pelanggan, $paket, [
        'started_at' => now()->subDays(9),
        'ends_at' => now()->addDays(21),
    ]);
    $segera = usr_pl_langganan($pelanggan, $paket, [
        'started_at' => now()->subDays(25),
        'ends_at' => now()->addDays(5),
    ]);
    $habis = usr_pl_langganan($pelanggan, $paket, [
        'status' => SubscriptionStatus::Expired,
        'started_at' => now()->subDays(60),
        'ends_at' => now()->subDays(30),
    ]);

    $komponen = Livewire::actingAs($admin)->test(SubscriptionManager::class);

    $komponen->assertSee('Semua kondisi')
        ->assertSee('Sedang aktif')
        ->assertSee('Akan berakhir (7 hari)')
        ->assertSee('Sudah berakhir');

    expect($komponen->viewData('subscriptions')->pluck('id')->all())->toHaveCount(3);

    // "Sedang aktif" berarti masa aktif masih berjalan; langganan yang akan
    // berakhir tetap memenuhi kondisi itu sampai tanggal berakhirnya lewat.
    $idsAktif = $komponen->set('status', 'aktif')
        ->viewData('subscriptions')
        ->pluck('id')
        ->all();

    expect($idsAktif)->toEqualCanonicalizing([$aktif->id, $segera->id]);

    $idsSegera = $komponen->set('status', 'akan-berakhir')
        ->viewData('subscriptions')
        ->pluck('id')
        ->all();

    expect($idsSegera)->toBe([$segera->id]);

    $idsBerakhir = $komponen->set('status', 'berakhir')
        ->viewData('subscriptions')
        ->pluck('id')
        ->all();

    expect($idsBerakhir)->toBe([$habis->id]);

    $idsSemua = $komponen->set('status', '')
        ->viewData('subscriptions')
        ->pluck('id')
        ->all();

    expect($idsSemua)->toEqualCanonicalizing([$aktif->id, $segera->id, $habis->id]);
});

test('TC_PRIM_SUB_004 sisa hari tujuh hari atau kurang diberi warna peringatan', function () {
    $admin = usr_pl_admin();
    $paket = usr_pl_paket();
    $pelanggan = User::factory()->create();

    $segera = usr_pl_langganan($pelanggan, $paket, [
        'started_at' => now()->subDays(25),
        'ends_at' => now()->addDays(5),
    ]);
    $lama = usr_pl_langganan($pelanggan, $paket, [
        'started_at' => now()->subDays(5),
        'ends_at' => now()->addDays(25),
    ]);

    $html = Livewire::actingAs($admin)->test(SubscriptionManager::class)->html();

    $barisSegera = usr_pl_row($html, 'langganan-'.$segera->id);
    $barisLama = usr_pl_row($html, 'langganan-'.$lama->id);

    expect($barisSegera)->toContain('5 hari')
        ->toContain('text-status-wait-fg');

    expect($barisLama)->toContain('25 hari');
    expect($barisLama)->not->toContain('text-status-wait-fg');
});

test('TC_PRIM_SUB_005 langganan baru muncul setelah pesanan ditandai berhasil', function () {
    $admin = usr_pl_admin();
    $paket = usr_pl_paket();
    $pembeli = User::factory()->create(['name' => 'Pembeli Baru']);

    $pesanan = Transaction::factory()->pending()->create([
        'user_id' => $pembeli->id,
        'plan_id' => $paket->id,
        'amount' => $paket->price,
    ]);

    expect(Subscription::query()->where('user_id', $pembeli->id)->exists())->toBeFalse();

    // Langkah 1: tandai pesanan berhasil melalui menu Pesanan.
    Livewire::actingAs($admin)
        ->test(TransactionManager::class)
        ->call('markAsPaid', $pesanan->id);

    $langganan = Subscription::query()
        ->where('transaction_id', $pesanan->id)
        ->firstOrFail();

    expect($pesanan->fresh()->status)->toBe(TransactionStatus::Paid)
        ->and($langganan->user_id)->toBe($pembeli->id)
        ->and($langganan->plan_id)->toBe($paket->id)
        ->and($langganan->status)->toBe(SubscriptionStatus::Active)
        ->and($langganan->ends_at->toDateTimeString())
        ->toBe($langganan->started_at->copy()->addDays($paket->duration_days)->toDateTimeString());

    // Langkah 2 & 3: buka halaman Langganan dan cari pelanggan tersebut.
    $komponen = Livewire::actingAs($admin)->test(SubscriptionManager::class);

    $komponen->assertSee('Pembeli Baru')->assertSee($paket->service->name);

    expect(usr_pl_row($komponen->html(), 'langganan-'.$langganan->id))
        ->toContain('Pembeli Baru')
        ->toContain('Aktif');
});

test('TC_PRIM_SUB_006 kartu perpanjangan otomatis bertambah setelah pelanggan menyalakannya', function () {
    $admin = usr_pl_admin();
    $paket = usr_pl_paket();
    $pelanggan = User::factory()->create(['name' => 'Pelanggan Auto']);

    $langganan = usr_pl_langganan($pelanggan, $paket, [
        'started_at' => now()->subDays(10),
        'ends_at' => now()->addDays(20),
        'auto_renew' => false,
    ]);

    $sebelum = collect(
        Livewire::actingAs($admin)->test(SubscriptionManager::class)->viewData('cards')
    )->keyBy('label');

    expect($sebelum['Perpanjangan Otomatis']['value'])->toBe('0');

    // Pelanggan menyalakan perpanjangan otomatis pada langganannya.
    Livewire::actingAs($pelanggan)
        ->test(SubscriptionList::class)
        ->call('toggleAutoRenew', $langganan->id);

    expect($langganan->fresh()->auto_renew)->toBeTrue();

    // Muat ulang halaman Langganan sebagai administrator.
    $komponen = Livewire::actingAs($admin)->test(SubscriptionManager::class);

    $sesudah = collect($komponen->viewData('cards'))->keyBy('label');

    expect($sesudah['Perpanjangan Otomatis']['value'])->toBe('1');

    expect(usr_pl_row($komponen->html(), 'langganan-'.$langganan->id))
        ->toContain('prim-badge bg-status-done-bg text-status-done-fg">Aktif');
});

/*
|--------------------------------------------------------------------------
| 18 — Voucher dan Refund
|--------------------------------------------------------------------------
*/

test('TC_PRIM_ADM_002 admin menambah voucher baru', function () {
    $admin = usr_pl_admin();

    $totalAwal = Livewire::actingAs($admin)
        ->test(VoucherManager::class)
        ->viewData('ringkasan')['total'];

    $komponen = Livewire::actingAs($admin)
        ->test(VoucherManager::class)
        ->call('buat')
        ->assertSet('showForm', true)
        ->set('code', 'HEMAT20')
        ->set('description', 'Potongan 20% untuk semua layanan')
        ->set('type', Voucher::TYPE_PERCENT)
        ->set('value', 20)
        ->set('maxDiscount', 25000)
        ->set('minPurchase', 50000)
        ->set('usageLimit', 100)
        ->set('usageLimitPerUser', 1)
        ->set('expiresAt', now()->addMonth()->format('Y-m-d'))
        ->call('simpan')
        ->assertHasNoErrors()
        ->assertSet('showForm', false);

    $voucher = Voucher::query()->where('code', 'HEMAT20')->firstOrFail();

    expect($voucher->type)->toBe(Voucher::TYPE_PERCENT)
        ->and($voucher->value)->toBe(20)
        ->and($voucher->max_discount)->toBe(25000)
        ->and($voucher->min_purchase)->toBe(50000)
        ->and($voucher->usage_limit)->toBe(100)
        ->and($voucher->usage_limit_per_user)->toBe(1)
        ->and($voucher->used_count)->toBe(0)
        ->and($voucher->is_active)->toBeTrue();

    // Voucher tampil pada tabel dan kartu Total Voucher bertambah satu.
    $komponen->assertSee('HEMAT20')->assertSee('20%');

    $totalAkhir = Livewire::actingAs($admin)
        ->test(VoucherManager::class)
        ->viewData('ringkasan')['total'];

    expect($totalAkhir)->toBe($totalAwal + 1);
});

test('TC_PRIM_ADM_003 admin membuat voucher dengan kode ganda', function () {
    $admin = usr_pl_admin();

    Voucher::factory()->create([
        'code' => 'HEMAT20',
        'type' => Voucher::TYPE_PERCENT,
        'value' => 20,
    ]);

    $komponen = Livewire::actingAs($admin)
        ->test(VoucherManager::class)
        ->call('buat')
        ->set('code', 'HEMAT20')
        ->set('type', Voucher::TYPE_PERCENT)
        ->set('value', 15)
        ->call('simpan')
        ->assertHasErrors(['code']);

    expect($komponen->errors()->first('code'))->toContain('sudah dipakai')
        ->and(Voucher::query()->where('code', 'HEMAT20')->count())->toBe(1);
});

test('TC_PRIM_ADM_007 admin menghapus voucher yang sudah dipakai', function () {
    $admin = usr_pl_admin();

    $terpakai = Voucher::factory()->create([
        'code' => 'TERPAKAI',
        'used_count' => 3,
        'is_active' => true,
    ]);

    $komponen = Livewire::actingAs($admin)
        ->test(VoucherManager::class)
        ->call('hapus', $terpakai->id)
        ->assertDispatched('toast-show', usr_pl_toast('dinonaktifkan alih-alih dihapus'));

    // Voucher tidak hilang, hanya dinonaktifkan agar riwayat tetap utuh.
    expect(Voucher::query()->whereKey($terpakai->id)->exists())->toBeTrue()
        ->and($terpakai->fresh()->is_active)->toBeFalse();

    $komponen->assertSee('TERPAKAI')->assertSee('Nonaktif');
});

test('TC_PRIM_ADM_009 admin mengembalikan dana penuh', function () {
    $admin = usr_pl_admin();
    $paket = usr_pl_paket();
    $pembeli = User::factory()->create(['name' => 'Pembeli Refund']);

    $pesanan = Transaction::factory()->paid()->create([
        'user_id' => $pembeli->id,
        'plan_id' => $paket->id,
        'amount' => 95000,
    ]);

    $komponen = Livewire::actingAs($admin)
        ->test(TransactionManager::class)
        ->call('bukaFormRefund', $pesanan->id)
        ->assertSet('refundNominal', '95000')
        ->set('refundNominal', '95000')
        ->set('refundAlasan', 'Layanan tidak dapat dipakai')
        ->call('prosesRefund')
        ->assertHasNoErrors();

    $pesanan->refresh();

    expect($pesanan->isRefunded())->toBeTrue()
        ->and($pesanan->refund_amount)->toBe(95000)
        ->and($pesanan->refund_reason)->toBe('Layanan tidak dapat dipakai')
        ->and($pesanan->refunded_by)->toBe($admin->id)
        ->and($pesanan->status)->toBe(TransactionStatus::Paid);

    // Kolom Status menampilkan nominal dana yang dikembalikan.
    expect($komponen->html())->toContain('Dana dikembalikan Rp95.000');

    // Notifikasi untuk pembeli tercatat.
    $notifikasi = BuyerNotification::query()
        ->where('user_id', $pembeli->id)
        ->where('transaction_id', $pesanan->id)
        ->first();

    expect($notifikasi)->not->toBeNull()
        ->and($notifikasi->type)->toBe(BuyerNotificationType::OrderRefunded)
        ->and($notifikasi->body)->toContain('95.000')
        ->and($notifikasi->body)->toContain('Layanan tidak dapat dipakai');
});

test('TC_PRIM_ADM_011 nominal refund melebihi total atau alasan kosong ditolak', function () {
    $admin = usr_pl_admin();
    $paket = usr_pl_paket();
    $pembeli = User::factory()->create();

    $pesanan = Transaction::factory()->paid()->create([
        'user_id' => $pembeli->id,
        'plan_id' => $paket->id,
        'amount' => 95000,
    ]);

    // Langkah skenario: nominal melebihi total dan alasan dikosongkan.
    $komponen = Livewire::actingAs($admin)
        ->test(TransactionManager::class)
        ->call('bukaFormRefund', $pesanan->id)
        ->set('refundNominal', '120000')
        ->set('refundAlasan', '')
        ->call('prosesRefund')
        ->assertHasErrors(['refundAlasan']);

    expect($komponen->errors()->first('refundAlasan'))->not->toBeEmpty()
        ->and($pesanan->fresh()->isRefunded())->toBeFalse();

    // Dengan alasan terisi, nominal yang melebihi total tetap ditolak.
    $komponen->set('refundAlasan', 'Layanan tidak dapat dipakai')
        ->call('prosesRefund')
        ->assertHasErrors(['refundNominal']);

    // refund_amount memiliki nilai bawaan 0 selama pengembalian belum tercatat.
    expect($komponen->errors()->first('refundNominal'))->toContain('melebihi total')
        ->and($pesanan->fresh()->isRefunded())->toBeFalse()
        ->and($pesanan->fresh()->refund_amount)->toBe(0);

    expect(BuyerNotification::query()
        ->where('transaction_id', $pesanan->id)
        ->where('type', BuyerNotificationType::OrderRefunded->value)
        ->exists())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| 19 — Pengaturan Admin
|--------------------------------------------------------------------------
*/

test('TC_PRIM_SET_001 halaman profile admin menampilkan kartu identitas dan formulir', function () {
    $admin = usr_pl_admin([
        'name' => 'Admin Lanjutan',
        'phone' => '081200001111',
        'address' => 'Makassar',
        'last_login_at' => now()->subHours(2),
    ]);

    $halaman = $this->actingAs($admin)
        ->get(route('admin.settings.profile'))
        ->assertOk();

    // Kartu identitas.
    $halaman->assertSee('Pengaturan Pengelola')
        ->assertSee('Admin Lanjutan')
        ->assertSee($admin->initials())
        ->assertSee($admin->email)
        ->assertSee('Administrator')
        ->assertSee('081200001111')
        ->assertSee('Aktif')
        ->assertSee('Login Terakhir')
        ->assertSee('Akun Dibuat')
        ->assertSee($admin->last_login_at->diffForHumans())
        ->assertSee($admin->created_at->translatedFormat('d M Y'))
        ->assertSee('memengaruhi akun yang sedang Anda pakai');

    // Formulir informasi pribadi.
    $halaman->assertSee('Informasi Pribadi')
        ->assertSee('Nama Lengkap')
        ->assertSee('Email')
        ->assertSee('Nomor Telepon')
        ->assertSee('Alamat')
        ->assertSee('Peran')
        ->assertSee('Simpan Perubahan');

    // Kartu identitas adalah <aside> terakhir; <aside> pertama milik tata letak.
    $kartu = usr_pl_last_tag($halaman->getContent(), 'aside');

    expect($kartu)->toContain($admin->name)
        ->toContain('081200001111')
        ->toContain('Administrator');
});

test('TC_PRIM_SET_002 admin mengubah informasi pribadi', function () {
    $admin = usr_pl_admin(['name' => 'Admin Lama', 'phone' => '080000000000']);

    Livewire::actingAs($admin)
        ->test(SettingsProfile::class)
        ->set('name', 'Admin PRIM Baru')
        ->set('phone', '081234567890')
        ->call('save')
        ->assertHasNoErrors();

    $admin->refresh();

    expect($admin->name)->toBe('Admin PRIM Baru')
        ->and($admin->phone)->toBe('081234567890');

    // Komponen yang dirender ulang langsung memakai data terbaru.
    $komponen = Livewire::actingAs($admin)->test(SettingsProfile::class);

    $komponen->assertSet('name', 'Admin PRIM Baru')
        ->assertSet('phone', '081234567890');

    expect($komponen->html())->toContain('Admin PRIM Baru')
        ->toContain('081234567890')
        ->toContain($admin->initials());

    // Muat ulang halaman: kartu identitas dan kepala area konten ikut berubah.
    $halaman = $this->actingAs($admin)
        ->get(route('admin.settings.profile'))
        ->assertOk()
        ->assertSee('Admin PRIM Baru')
        ->assertSee('081234567890')
        ->assertDontSee('Admin Lama');

    // Kartu identitas adalah <aside> terakhir; <aside> pertama milik tata letak.
    $kartu = usr_pl_last_tag($halaman->getContent(), 'aside');
    $kepala = usr_pl_tag($halaman->getContent(), 'header');

    expect($kartu)->toContain('Admin PRIM Baru')
        ->toContain('081234567890')
        ->and($kepala)->toContain('Admin PRIM Baru');
});

test('TC_PRIM_SET_004 kolom wajib dikosongkan', function () {
    $admin = usr_pl_admin(['name' => 'Admin Tetap']);

    $komponen = Livewire::actingAs($admin)
        ->test(SettingsProfile::class)
        ->set('name', '')
        ->call('save')
        ->assertHasErrors(['name' => 'required']);

    expect($admin->fresh()->name)->toBe('Admin Tetap');

    // Kartu identitas tetap menampilkan nama lama, bukan nilai kosong.
    expect($komponen->html())->toContain('Admin Tetap');
});

test('TC_PRIM_SET_007 tab notifikasi menampilkan seluruh pilihan', function () {
    $admin = usr_pl_admin();

    $komponen = Livewire::actingAs($admin)->test(SettingsNotification::class);

    $komponen->assertSee('Notifikasi Email')
        ->assertSee('Notifikasi Sistem');

    $grup = $komponen->viewData('grouped');

    expect(array_keys($grup))->toBe(['email', 'sistem'])
        ->and($grup['email'])->toHaveCount(4)
        ->and($grup['sistem'])->toHaveCount(4);

    $label = [
        'Laporan Harian',
        'Pesanan Baru',
        'Pembaruan Sistem',
        'Perubahan Kata Sandi',
        'Pop-up Pesanan',
        'Login Perangkat Baru',
        'Pesan Pengguna',
        'Peringatan Stok Rendah',
    ];

    $html = $komponen->html();

    foreach ($label as $teks) {
        $komponen->assertSee($teks);
        expect($html)->toContain($teks);
    }

    // Setiap pilihan memiliki keterangan dan saklar.
    foreach (SettingsNotification::OPTIONS as $kunci => $opsi) {
        $komponen->assertSee($opsi['description']);
        expect($html)->toContain('wire:model="preferences.'.$kunci.'"')
            ->toContain('type="checkbox"');
    }

    expect($grup['email']['daily_report']['label'])->toBe('Laporan Harian')
        ->and($grup['sistem']['low_stock']['label'])->toBe('Peringatan Stok Rendah');
});

test('TC_PRIM_SET_008 admin menyimpan preferensi notifikasi', function () {
    $admin = usr_pl_admin();

    Livewire::actingAs($admin)
        ->test(SettingsNotification::class)
        ->set('preferences.daily_report', false)
        ->set('preferences.new_order_popup', true)
        ->call('save')
        ->assertHasNoErrors();

    $tersimpan = $admin->fresh()->settings['notifications'];

    expect($tersimpan['daily_report'])->toBeFalse()
        ->and($tersimpan['new_order_popup'])->toBeTrue();

    // Muat ulang halaman: saklar tetap pada pilihan terakhir.
    $ulang = Livewire::actingAs($admin->fresh())->test(SettingsNotification::class);

    $ulang->assertSet('preferences.daily_report', false)
        ->assertSet('preferences.new_order_popup', true);

    // Halaman yang dimuat ulang tetap memuat saklar yang sama.
    $this->actingAs($admin->fresh())
        ->get(route('admin.settings.notifications'))
        ->assertOk()
        ->assertSee('Laporan Harian')
        ->assertSee('Pop-up Pesanan');
});

/*
|--------------------------------------------------------------------------
| 20 — Panel Penyedia
|--------------------------------------------------------------------------
*/

test('TC_PRIM_PNY_001 penyedia melihat dashboard hanya untuk layanannya', function () {
    $akun = User::factory()->provider()->create(['name' => 'Akun Penyedia']);
    $penyedia = Provider::factory()->create([
        'user_id' => $akun->id,
        'name' => 'Penyedia Utama',
    ]);
    $kategori = Category::query()->firstOrFail();

    $layananA = Service::factory()->create([
        'provider_id' => $penyedia->id,
        'category_id' => $kategori->id,
        'name' => 'Layanan Milik Sendiri A',
        'slug' => 'layanan-milik-sendiri-a',
    ]);
    $layananB = Service::factory()->create([
        'provider_id' => $penyedia->id,
        'category_id' => $kategori->id,
        'name' => 'Layanan Milik Sendiri B',
        'slug' => 'layanan-milik-sendiri-b',
    ]);

    $paketA1 = Plan::factory()->create(['service_id' => $layananA->id]);
    $paketA2 = Plan::factory()->create(['service_id' => $layananA->id]);
    $paketB = Plan::factory()->create(['service_id' => $layananB->id]);

    $pembeli = User::factory()->create();

    Transaction::factory()->paid()->create([
        'user_id' => $pembeli->id,
        'plan_id' => $paketA1->id,
        'amount' => 120000,
    ]);
    Transaction::factory()->paid()->create([
        'user_id' => $pembeli->id,
        'plan_id' => $paketB->id,
        'amount' => 300000,
    ]);
    Transaction::factory()->pending()->create([
        'user_id' => $pembeli->id,
        'plan_id' => $paketA2->id,
        'amount' => 50000,
    ]);

    // Data penyedia lain tidak boleh ikut terhitung.
    $penyediaLain = Provider::factory()->create(['name' => 'Penyedia Lain']);
    $layananLain = Service::factory()->create([
        'provider_id' => $penyediaLain->id,
        'category_id' => $kategori->id,
        'name' => 'Layanan Penyedia Lain',
        'slug' => 'layanan-penyedia-lain',
    ]);
    $paketLain = Plan::factory()->create(['service_id' => $layananLain->id]);

    Transaction::factory()->paid()->create([
        'user_id' => $pembeli->id,
        'plan_id' => $paketLain->id,
        'amount' => 999000,
    ]);

    $komponen = Livewire::actingAs($akun)->test(ProviderDashboard::class);
    $ringkasan = $komponen->viewData('ringkasan');

    expect($ringkasan['layanan'])->toBe(2)
        ->and($ringkasan['paketAktif'])->toBe(3)
        ->and($ringkasan['pesanan'])->toBe(3)
        ->and($ringkasan['pendapatan'])->toBe(420000);

    $komponen->assertSee('Layanan Saya')
        ->assertSee('Paket Langganan')
        ->assertSee('Pesanan Layanan')
        ->assertSee('Pendapatan')
        ->assertSee('Layanan Anda')
        ->assertSee('Rp420.000')
        ->assertSee('Layanan Milik Sendiri A')
        ->assertSee('Layanan Milik Sendiri B')
        ->assertDontSee('Layanan Penyedia Lain');
});

test('TC_PRIM_PNY_002 penyedia menambah layanan dengan penyedia terkunci', function () {
    $akun = User::factory()->provider()->create();
    $penyedia = Provider::factory()->create([
        'user_id' => $akun->id,
        'name' => 'Penyedia Khusus',
    ]);
    $kategori = Category::query()->firstOrFail();

    $komponen = Livewire::actingAs($akun)
        ->test(ProviderServiceManager::class)
        ->call('create')
        ->assertSet('showModal', true);

    // Kolom penyedia terkunci berisi nama penyedia sendiri.
    $html = $komponen->html();

    expect($html)->toContain('value="Penyedia Khusus"')
        ->toContain('readonly')
        ->toContain('disabled');

    $komponen->assertSee('Penyedia')
        ->assertSee('mengikuti akun yang sedang masuk');

    $komponen->set('categoryId', $kategori->id)
        ->set('name', 'Contoh Premium')
        ->set('tagline', 'Layanan contoh')
        ->set('description', 'Deskripsi layanan contoh untuk pengujian.')
        ->set('website', 'https://contoh-premium.example.id')
        ->set('isActive', true)
        ->call('save')
        ->assertHasNoErrors();

    $layanan = Service::query()->where('name', 'Contoh Premium')->firstOrFail();

    expect($layanan->provider_id)->toBe($penyedia->id)
        ->and($layanan->category_id)->toBe($kategori->id)
        ->and($layanan->tagline)->toBe('Layanan contoh')
        ->and($layanan->is_active)->toBeTrue()
        ->and($layanan->slug)->toBe('contoh-premium');

    // Tampil pada tabel Layanan Saya.
    $komponen->assertSee('Contoh Premium');

    // Dan tampil pada katalog publik.
    $this->get(route('catalog.index'))
        ->assertOk()
        ->assertSee('Contoh Premium');
});

test('TC_PRIM_PNY_008 penyedia menghapus paket yang pernah ditransaksikan', function () {
    $akun = User::factory()->provider()->create();
    $penyedia = Provider::factory()->create(['user_id' => $akun->id]);
    $kategori = Category::query()->firstOrFail();

    $layanan = Service::factory()->create([
        'provider_id' => $penyedia->id,
        'category_id' => $kategori->id,
        'name' => 'Layanan Paket Uji',
        'slug' => 'layanan-paket-uji',
    ]);

    $paket = Plan::factory()->create([
        'service_id' => $layanan->id,
        'name' => 'Paket Bertransaksi',
    ]);

    Transaction::factory()->paid()->create([
        'user_id' => User::factory()->create()->id,
        'plan_id' => $paket->id,
        'amount' => $paket->price,
    ]);

    $komponen = Livewire::actingAs($akun)
        ->test(ProviderPlanManager::class, ['service' => $layanan->slug])
        ->call('confirmDelete', $paket->id)
        ->call('delete')
        ->assertDispatched('toast-show', usr_pl_toast('Nonaktifkan saja'));

    expect(Plan::query()->whereKey($paket->id)->exists())->toBeTrue()
        ->and($komponen->html())->toContain('Paket Bertransaksi');
});

test('TC_PRIM_PNY_010 penyedia menghapus layanan yang pernah ditransaksikan', function () {
    $akun = User::factory()->provider()->create();
    $penyedia = Provider::factory()->create(['user_id' => $akun->id]);
    $kategori = Category::query()->firstOrFail();

    $layanan = Service::factory()->create([
        'provider_id' => $penyedia->id,
        'category_id' => $kategori->id,
        'name' => 'Layanan Bertransaksi',
        'slug' => 'layanan-bertransaksi',
    ]);

    $paket = Plan::factory()->create(['service_id' => $layanan->id]);

    Transaction::factory()->paid()->create([
        'user_id' => User::factory()->create()->id,
        'plan_id' => $paket->id,
        'amount' => $paket->price,
    ]);

    $komponen = Livewire::actingAs($akun)
        ->test(ProviderServiceManager::class)
        ->call('confirmDelete', $layanan->id)
        ->call('delete')
        ->assertDispatched('toast-show', usr_pl_toast('Nonaktifkan saja'));

    expect(Service::query()->whereKey($layanan->id)->exists())->toBeTrue()
        ->and($layanan->fresh()->is_active)->toBeTrue()
        ->and($komponen->html())->toContain('Layanan Bertransaksi');
});

test('TC_PRIM_PNY_011 penyedia tidak dapat membuka layanan penyedia lain lewat URL', function () {
    $akunA = User::factory()->provider()->create();
    $penyediaA = Provider::factory()->create(['user_id' => $akunA->id]);

    $akunB = User::factory()->provider()->create();
    $penyediaB = Provider::factory()->create(['user_id' => $akunB->id]);
    $kategori = Category::query()->firstOrFail();

    $layananA = Service::factory()->create([
        'provider_id' => $penyediaA->id,
        'category_id' => $kategori->id,
        'name' => 'Layanan Sendiri',
        'slug' => 'layanan-sendiri',
    ]);
    $layananB = Service::factory()->create([
        'provider_id' => $penyediaB->id,
        'category_id' => $kategori->id,
        'name' => 'Layanan Milik Penyedia Lain',
        'slug' => 'layanan-milik-penyedia-lain',
    ]);

    // Halaman sendiri tetap dapat dibuka.
    $this->actingAs($akunA)
        ->get(route('provider.plans.index', $layananA->slug))
        ->assertOk();

    // Mengganti slug pada URL ke layanan penyedia lain menghasilkan 404.
    $this->actingAs($akunA)
        ->get(route('provider.plans.index', $layananB->slug))
        ->assertNotFound();

    // Memaksa id layanan penyedia lain pada komponen pun ditolak.
    $komponen = Livewire::actingAs($akunA)->test(ProviderServiceManager::class);

    expect($komponen->html())->not->toContain($layananB->name);

    expect(fn () => $komponen->call('edit', $layananB->id))
        ->toThrow(ModelNotFoundException::class);

    $komponen = Livewire::actingAs($akunA)->test(ProviderServiceManager::class);

    expect(fn () => $komponen->set('editingId', $layananB->id)
        ->set('categoryId', $kategori->id)
        ->set('name', 'Layanan Dibajak')
        ->call('save'))->toThrow(ModelNotFoundException::class);

    expect($layananB->fresh()->name)->toBe('Layanan Milik Penyedia Lain')
        ->and($layananB->fresh()->provider_id)->toBe($penyediaB->id);
});

/*
|--------------------------------------------------------------------------
| 21 — Hak Akses
|--------------------------------------------------------------------------
*/

test('TC_PRIM_RBC_001 pelanggan mencoba membuka panel admin', function () {
    $pelanggan = User::factory()->create();

    $respons = $this->actingAs($pelanggan)->get(route('admin.dashboard'));

    $respons->assertForbidden();

    // Halaman panel pengelola tidak ditampilkan sama sekali.
    expect($respons->getContent())->not->toContain(route('admin.users.index'));

    $this->actingAs($pelanggan)
        ->get(route('admin.users.index'))
        ->assertForbidden()
        ->assertDontSee('Manajemen Pengguna');
});

test('TC_PRIM_RBC_002 pelanggan mencoba membuka panel penyedia', function () {
    $pelanggan = User::factory()->create();

    $respons = $this->actingAs($pelanggan)->get(route('provider.dashboard'));

    $respons->assertForbidden();

    expect($respons->getContent())->not->toContain('Dashboard Penyedia');

    $this->actingAs($pelanggan)
        ->get(route('provider.services.index'))
        ->assertForbidden()
        ->assertDontSee('Layanan Saya');
});

test('TC_PRIM_RBC_004 menu panel penyedia dibatasi', function () {
    $akun = User::factory()->provider()->create();
    Provider::factory()->create(['user_id' => $akun->id]);

    $respons = $this->actingAs($akun)->get(route('provider.dashboard'))->assertOk();
    $html = $respons->getContent();

    $samping = usr_pl_tag($html, 'aside');
    $menu = usr_pl_tag($samping, 'nav');

    // Menu utama hanya Dashboard dan Layanan Saya.
    expect($menu)->toContain('Dashboard')
        ->toContain('Layanan Saya')
        ->and(substr_count($menu, '<a'))->toBe(2);

    // Menu pengelola tidak ikut dirender pada bilah samping penyedia.
    foreach (['Pesanan', 'Langganan', 'Pengguna', 'Produk', 'Pembayaran', 'Voucher', 'Laporan'] as $terlarang) {
        expect($menu)->not->toContain($terlarang);
    }

    expect($samping)->not->toContain('/admin/');

    // Label peran pada kepala halaman.
    $kepala = usr_pl_tag($html, 'header');

    $respons->assertSee('Penyedia Layanan');
    expect($kepala)->toContain('Penyedia Layanan');
});

test('TC_PRIM_RBC_005 menu panel pengelola lengkap', function () {
    $admin = usr_pl_admin();

    $respons = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
    $html = $respons->getContent();

    $samping = usr_pl_tag($html, 'aside');
    $menu = usr_pl_tag($samping, 'nav');

    $wajib = [
        'Dashboard',
        'Pesanan',
        'Langganan',
        'Pengguna',
        'Produk',
        'Pembayaran',
        'Voucher',
        'Laporan',
    ];

    foreach ($wajib as $label) {
        $respons->assertSee($label);
        expect($menu)->toContain($label);
    }

    // Urutan menu pada bilah samping sesuai dokumen.
    $posisi = array_map(fn (string $label): int => (int) strpos($menu, $label), $wajib);

    expect($posisi)->toBe(collect($posisi)->sort()->values()->all());

    // Pengaturan dan Keluar berada di bagian bawah setelah menu.
    $posisiTerakhirMenu = (int) strpos($menu, 'Laporan');

    expect(strpos($samping, 'Pengaturan'))->toBeGreaterThan($posisiTerakhirMenu)
        ->and(strpos($samping, 'Keluar'))->toBeGreaterThan($posisiTerakhirMenu);

    expect($samping)->toContain(route('admin.settings.profile'))
        ->toContain('Keluar');
});

test('TC_PRIM_RBC_006 pelanggan mengakses pesanan milik pelanggan lain', function () {
    $pelangganA = User::factory()->create(['name' => 'Pelanggan A']);
    $pelangganB = User::factory()->create(['name' => 'Pelanggan B']);
    $paket = usr_pl_paket();

    $pesananB = Transaction::factory()->pending()->create([
        'user_id' => $pelangganB->id,
        'plan_id' => $paket->id,
        'amount' => $paket->price,
    ]);

    $respons = $this->actingAs($pelangganA)
        ->get(route('transaction.show', $pesananB->order_code));

    $respons->assertForbidden();

    // Rincian pesanan pelanggan B tidak terbocorkan.
    expect($respons->getContent())
        ->not->toContain($pesananB->order_code)
        ->not->toContain('Pelanggan B');

    // Pesanan sendiri tetap dapat dibuka sebagai pembanding.
    $pesananA = Transaction::factory()->pending()->create([
        'user_id' => $pelangganA->id,
        'plan_id' => $paket->id,
        'amount' => $paket->price,
    ]);

    $this->actingAs($pelangganA)
        ->get(route('transaction.show', $pesananA->order_code))
        ->assertOk();
});
