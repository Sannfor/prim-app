{{--
    Tampilan paginasi PRIM.

    Menggantikan view paginasi bawaan Laravel yang memakai warna abu-abu dan
    varian gelap, sehingga tidak sesuai dengan tema terang PRIM dan ada nomor
    halaman yang tidak terbaca.

    Didaftarkan pada AppServiceProvider melalui Paginator::defaultView().
    Variabel yang tersedia: $paginator dan $elements.

    Kirim ['onDark' => true] pada links() bila paginasi berada di atas latar
    gelap, misalnya bagian ungu pada katalog. Tanpa itu, keterangan rentang
    data memakai warna gelap yang tidak terbaca di atas ungu.

    Tautan memakai href agar tetap berfungsi tanpa JavaScript, sekaligus
    wire:click agar halaman Livewire berganti tanpa memuat ulang seluruh halaman.
--}}
@php
    $onDark = $onDark ?? false;
@endphp

@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigasi halaman"
        class="flex flex-col items-start justify-between gap-3 sm:flex-row sm:items-center">
        {{-- Keterangan rentang data --}}
        <p @class(['text-sm', 'text-muted' => ! $onDark, 'text-white/85' => $onDark])>
            Menampilkan
            @if ($paginator->firstItem())
                <span @class(['font-medium', 'text-ink' => ! $onDark, 'text-white' => $onDark])>{{ $paginator->firstItem() }}</span>–<span @class(['font-medium', 'text-ink' => ! $onDark, 'text-white' => $onDark])>{{ $paginator->lastItem() }}</span>
            @else
                {{ $paginator->count() }}
            @endif
            dari <span @class(['font-medium', 'text-ink' => ! $onDark, 'text-white' => $onDark])>{{ $paginator->total() }}</span> hasil
        </p>

        <div class="flex items-center gap-1.5">
            {{-- Halaman sebelumnya --}}
            @if ($paginator->onFirstPage())
                <span aria-disabled="true" title="Halaman sebelumnya"
                    class="flex size-9 cursor-not-allowed items-center justify-center rounded-lg border border-line-soft bg-canvas text-muted-2">
                    <flux:icon.chevron-left class="size-4" />
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" title="Halaman sebelumnya"
                    wire:click.prevent="previousPage"
                    class="flex size-9 items-center justify-center rounded-lg border border-line-soft bg-surface text-ink transition hover:border-brand hover:text-brand">
                    <flux:icon.chevron-left class="size-4" />
                </a>
            @endif

            {{-- Nomor halaman --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="flex size-9 items-center justify-center text-sm text-muted">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page"
                                class="flex size-9 items-center justify-center rounded-lg bg-brand text-sm font-medium text-white">
                                {{ $page }}
                            </span>
                        @else
                            <a href="{{ $url }}" wire:click.prevent="gotoPage({{ $page }})"
                                class="flex size-9 items-center justify-center rounded-lg border border-line-soft bg-surface text-sm text-ink transition hover:border-brand hover:text-brand">
                                {{ $page }}
                            </a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            {{-- Halaman berikutnya --}}
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" title="Halaman berikutnya"
                    wire:click.prevent="nextPage"
                    class="flex size-9 items-center justify-center rounded-lg border border-line-soft bg-surface text-ink transition hover:border-brand hover:text-brand">
                    <flux:icon.chevron-right class="size-4" />
                </a>
            @else
                <span aria-disabled="true" title="Halaman berikutnya"
                    class="flex size-9 cursor-not-allowed items-center justify-center rounded-lg border border-line-soft bg-canvas text-muted-2">
                    <flux:icon.chevron-right class="size-4" />
                </span>
            @endif
        </div>
    </nav>
@endif
