<?php

/**
 * Audit sambungan antarmuka Livewire.
 *
 * Mencari wire:click, wire:submit, dan wire:model pada blade yang menunjuk
 * metode atau properti yang tidak ada pada komponennya. Tombol seperti itu
 * tampak normal tetapi tidak melakukan apa pun saat ditekan.
 *
 * Jalankan dari folder prim:
 *     php tools/audit-sambungan.php
 */

require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$akar = str_replace('\\', '/', base_path());
$masalah = [];
$diperiksa = 0;
$tanpaView = 0;

$folder = [
    $akar.'/Modules',
    $akar.'/app/Livewire',
];

$berkasKomponen = [];

foreach ($folder as $awal) {
    if (! is_dir($awal)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($awal, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $berkas) {
        $jalan = str_replace('\\', '/', $berkas->getPathname());

        if (! $berkas->isFile() || ! str_ends_with($jalan, '.php')) {
            continue;
        }

        if (! str_contains($jalan, '/app/Livewire/')) {
            continue;
        }

        $berkasKomponen[] = $jalan;
    }
}

$bawaan = [
    'render', 'mount', 'hydrate', 'boot', 'booted', 'reset', 'resetPage',
    'dispatch', 'edit', 'create', '$set', '$toggle', '$refresh', '$parent',
];

foreach ($berkasKomponen as $jalan) {
    $isi = file_get_contents($jalan);

    if (! preg_match('/namespace\s+([^;]+);/', $isi, $ns) || ! preg_match('/class\s+(\w+)/', $isi, $nm)) {
        continue;
    }

    $namaKelas = $ns[1].'\\'.$nm[1];

    if (! class_exists($namaKelas)) {
        continue;
    }

    $kebab = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $nm[1]));

    // Akar modul = bagian sebelum "/app/Livewire/".
    $akarModul = substr($jalan, 0, strpos($jalan, '/app/Livewire/'));

    /*
     * Komponen dapat berada di subfolder (mis. Provider/ServiceManager), dan
     * view-nya mengikuti subfolder tersebut. Tanpa ini, dua kelas bernama sama
     * akan dipasangkan dengan blade yang salah.
     */
    $relatif = substr($jalan, strpos($jalan, '/app/Livewire/') + strlen('/app/Livewire/'));
    $subfolder = dirname($relatif);
    $awalan = '';

    if ($subfolder !== '.' && $subfolder !== '') {
        $kebabSub = array_map(
            fn ($bagian) => strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $bagian)),
            explode('/', $subfolder)
        );

        $awalan = implode('/', $kebabSub).'/';
    }

    $kandidat = [
        $akarModul.'/resources/views/livewire/'.$awalan.$kebab.'.blade.php',
        $akar.'/resources/views/livewire/'.$awalan.$kebab.'.blade.php',
    ];

    /*
     * Sebagian view panel penyedia memakai nama berbeda dari kelasnya,
     * sehingga dipetakan langsung agar tetap ikut diperiksa.
     */
    $petaKhusus = [
        'Modules/Admin/app/Livewire/Provider/ServiceManager.php' => '/Modules/Admin/resources/views/livewire/provider/services.blade.php',
        'Modules/Admin/app/Livewire/Provider/PlanManager.php' => '/Modules/Admin/resources/views/livewire/provider/plans.blade.php',
    ];

    foreach ($petaKhusus as $awal => $tujuan) {
        if (str_ends_with($jalan, $awal)) {
            $kandidat = [$akar.$tujuan];
        }
    }

    $view = null;

    foreach ($kandidat as $pilihan) {
        if (is_file($pilihan)) {
            $view = $pilihan;

            break;
        }
    }

    if ($view === null) {
        $tanpaView++;

        continue;
    }

    $diperiksa++;
    $blade = file_get_contents($view);

    $refleksi = new ReflectionClass($namaKelas);

    $metode = array_map(
        fn (ReflectionMethod $m) => $m->getName(),
        $refleksi->getMethods(ReflectionMethod::IS_PUBLIC)
    );

    $properti = array_map(
        fn (ReflectionProperty $p) => $p->getName(),
        $refleksi->getProperties(ReflectionProperty::IS_PUBLIC)
    );

    preg_match_all('/wire:(?:click|submit)(?:\.\w+)*="\s*([A-Za-z_$][\w$]*)/', $blade, $klik);
    preg_match_all('/wire:model(?:\.\w+)*="([^"]+)"/', $blade, $model);

    foreach (array_unique($klik[1]) as $nama) {
        if (in_array($nama, $bawaan, true) || str_starts_with($nama, '$')) {
            continue;
        }

        if (! in_array($nama, $metode, true)) {
            $masalah[] = [basename($view), 'metode', $nama];
        }
    }

    foreach (array_unique($model[1]) as $nama) {
        $utama = explode('.', $nama)[0];

        if ($utama === '' || str_starts_with($utama, '$')) {
            continue;
        }

        if (! in_array($utama, $properti, true)) {
            $masalah[] = [basename($view), 'properti', $nama];
        }
    }
}

echo 'Komponen ditemukan      : '.count($berkasKomponen).PHP_EOL;
echo 'Pasangan komponen+view  : '.$diperiksa.PHP_EOL;
echo 'Tanpa berkas view       : '.$tanpaView.PHP_EOL.PHP_EOL;

if ($masalah === []) {
    echo 'Semua wire:click, wire:submit, dan wire:model menunjuk target yang ada.'.PHP_EOL;
} else {
    echo 'Sambungan bermasalah ('.count($masalah).'):'.PHP_EOL;

    foreach ($masalah as [$berkas, $jenis, $nama]) {
        printf("  %-44s %-9s %s%s", $berkas, $jenis, $nama, PHP_EOL);
    }
}
