<?php

use Database\Seeders\CatalogSeeder;
use Livewire\Livewire;
use Modules\Catalog\Livewire\ServiceList;

/*
|--------------------------------------------------------------------------
| Paginasi
|--------------------------------------------------------------------------
|
| Nomor halaman pernah tidak terbaca karena tampilan paginasi bawaan Laravel
| memakai warna gelap di atas latar putih, lalu ditimpa warna putih oleh
| pembungkus halaman. Pengujian ini menjaga agar tampilan PRIM tetap dipakai
| dan nomor halaman tetap dapat diklik.
|
*/

beforeEach(function () {
    $this->seed(CatalogSeeder::class);
});

test('katalog memakai tampilan paginasi PRIM dengan nomor halaman', function () {
    $html = $this->get(route('catalog.index'))->assertOk()->getContent();

    // Keterangan rentang data dalam Bahasa Indonesia hanya ada pada tampilan PRIM.
    expect($html)->toContain('Menampilkan')
        ->and($html)->toContain('hasil')
        // Nomor halaman harus dapat diklik, bukan sekadar teks.
        ->and($html)->toContain('gotoPage')
        // Tampilan bawaan Laravel berbahasa Inggris, tidak boleh muncul lagi.
        ->and($html)->not->toContain('Showing');
});

test('paginasi katalog menggunakan warna terang pada latar ungu', function () {
    $html = $this->get(route('catalog.index'))->assertOk()->getContent();

    // Parameter onDark wajib diteruskan agar keterangan terbaca di atas ungu.
    expect($html)->toContain('text-white/85');
});

test('perpindahan halaman katalog berjalan', function () {
    Livewire::test(ServiceList::class)
        ->call('gotoPage', 2)
        ->assertHasNoErrors()
        ->assertSet('paginators.page', 2);

    Livewire::test(ServiceList::class)
        ->call('gotoPage', 2)
        ->call('gotoPage', 1)
        ->assertHasNoErrors()
        ->assertSet('paginators.page', 1);
});
