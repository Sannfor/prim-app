@props(['variant' => 'default', 'size' => 'md'])

@php
    /*
     | Logo PRIM.
     |
     | Berkas hasil ekspor Figma: resources/images/figma/logo-prim.png (dibundel
     | lewat Vite). Ukuran mengikuti proporsi pada desain: logo navbar 211x116 px
     | pada kanvas 1728 px, dan dinaikkan pada pemakaian sebagai identitas
     | halaman. Selama berkas belum ada, ditampilkan penanda teks agar tata letak
     | tetap benar.
     */
    $logoUrl = \App\Support\PrimAsset::figma('logo-prim');

    $sizes = [
        'sm' => 'h-9',
        'md' => 'h-12',
        'lg' => 'h-16',
        'xl' => 'h-24',
    ];

    $height = $sizes[$size] ?? $sizes['md'];

    $wordmark = match ($variant) {
        'light' => 'text-white',
        default => 'text-[#3f3f46] dark:text-ink-strong',
    };

    $mark = match ($variant) {
        'light' => 'bg-surface/90 text-brand',
        default => 'bg-brand-fill text-white',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2']) }}>
    @if ($logoUrl)
        {{--
            Logo PRIM diekspor dari Figma sebagai wordmark gelap. Pada mode gelap
            wordmark itu tidak terbaca di atas latar gelap, sehingga diberi alas
            putih tipis. Varian light (dipakai di atas latar ungu) tetap tanpa alas
            karena sudah kontras.
        --}}
        <img
            src="{{ $logoUrl }}"
            alt="{{ config('app.name') }}"
            @class([
                $height,
                'w-auto',
                'dark:rounded-lg dark:bg-white/95 dark:px-2 dark:py-1' => $variant !== 'light',
            ])
        >
    @else
        <span class="inline-flex items-center gap-2">
            <span class="flex size-10 items-center justify-center rounded-full text-lg font-bold {{ $mark }}">P</span>
            <span class="font-display text-xl font-medium tracking-[0.3em] {{ $wordmark }}">{{ config('app.name') }}</span>
        </span>
    @endif
</span>
