<?php

/**
 * Audit keterjangkauan halaman: cari rute GET yang tidak ditautkan dari view.
 *
 * Rute yang tidak pernah dirujuk lewat route('...') pada blade berarti tidak
 * dapat dibuka pengguna dari antarmuka, meskipun komponennya berfungsi.
 *
 * Jalankan dari folder prim:
 *     php tools/audit-tautan.php
 */

require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Route;

// Kumpulkan seluruh isi blade sekali jalan.
$berkas = [];

$folder = [
    base_path('resources/views'),
    ...glob(base_path('Modules/*/resources/views'), GLOB_ONLYDIR) ?: [],
];

foreach ($folder as $akar) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($akar, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
            $berkas[] = file_get_contents($file->getPathname());
        }
    }
}

$isiView = implode("\n", $berkas);

echo 'Berkas blade diperiksa: '.count($berkas).PHP_EOL.PHP_EOL;

$diabaikan = [
    'login', 'logout', 'register', 'password.request', 'password.email',
    'password.reset', 'password.store', 'verification.notice', 'verification.verify',
    'verification.send', 'login.code', 'login.code.send', 'home',
    'livewire.update', 'livewire.upload-file', 'livewire.preview-file',
];

$tanpaTautan = [];

foreach (Route::getRoutes() as $route) {
    $nama = $route->getName();

    if (! $nama || ! in_array('GET', $route->methods(), true)) {
        continue;
    }

    if (in_array($nama, $diabaikan, true) || str_starts_with($nama, 'livewire.')) {
        continue;
    }

    // Rute berparameter dibuka dari dalam halaman, bukan dari menu.
    if (str_contains($route->uri(), '{')) {
        continue;
    }

    if (! str_contains($isiView, "route('{$nama}'") && ! str_contains($isiView, 'route("'.$nama.'"')) {
        $tanpaTautan[] = [$nama, $route->uri()];
    }
}

if ($tanpaTautan === []) {
    echo 'Semua rute GET tanpa parameter ditautkan dari view.'.PHP_EOL;
} else {
    echo 'Rute tanpa tautan ('.count($tanpaTautan).'):'.PHP_EOL;

    foreach ($tanpaTautan as [$nama, $uri]) {
        printf("  %-38s /%s%s", $nama, $uri, PHP_EOL);
    }
}
