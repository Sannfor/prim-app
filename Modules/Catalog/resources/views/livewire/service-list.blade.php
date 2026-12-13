<div>
    {{-- Kepala halaman: latar ungu sesuai desain --}}
    <section class="prim-hero-bg">
        <div class="prim-container pt-10 pb-8">
            <h1 class="text-center font-display text-[30px] font-bold text-white sm:text-[36px] lg:text-[40px]">
                Layanan
            </h1>
        </div>
    </section>

    <section class="prim-hero-bg pb-16">
        <div class="prim-container">
            {{-- Baris pencarian & filter --}}
            <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <div class="relative">
                    <flux:icon.magnifying-glass class="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-muted-2" />
                    <input
                        type="search"
                        wire:model.live.debounce.400ms="search"
                        placeholder="Cari Produk"
                        class="prim-input h-[49px] pl-12"
                    >
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <select wire:model.live="category" class="prim-input h-[49px]">
                        <option value="">Semua Kategori</option>
                        @foreach ($categories as $item)
                            <option value="{{ $item->slug }}">{{ $item->name }}</option>
                        @endforeach
                    </select>

                    <select wire:model.live="sort" class="prim-input h-[49px]">
                        <option value="terbaru">Urutkan: Terbaru</option>
                        <option value="termurah">Harga terendah</option>
                        <option value="termahal">Harga tertinggi</option>
                        <option value="nama">Nama layanan</option>
                    </select>
                </div>
            </div>

            {{--
                Panel filter lanjutan: batas harga maksimum dan penyedia.
                Ditampilkan sebagai panel terpisah agar baris pencarian tetap ringkas.
            --}}
            <div class="mt-4">
                <button
                    type="button"
                    wire:click="togglePanelFilter"
                    @class([
                        'inline-flex h-10 items-center gap-2 rounded-full px-4 text-sm font-medium transition',
                        'bg-surface text-brand' => $panelFilter,
                        'bg-surface/20 text-white hover:bg-surface/30' => ! $panelFilter,
                    ])
                    aria-expanded="{{ $panelFilter ? 'true' : 'false' }}"
                >
                    <flux:icon.adjustments-horizontal class="size-4" />
                    Filter lanjutan
                    @if (count($ringkasanFilter) > 0)
                        <span class="rounded-full bg-brand-fill px-2 py-0.5 text-xs text-white">{{ count($ringkasanFilter) }}</span>
                    @endif
                    <flux:icon.chevron-down @class(['size-4 transition', 'rotate-180' => $panelFilter]) />
                </button>
            </div>

            @if ($panelFilter)
                <div class="mt-3 rounded-xl bg-surface p-5 shadow-brand-xs">
                    <div class="grid gap-5 lg:grid-cols-2">
                        {{-- Batas harga maksimum --}}
                        <div>
                            <label for="harga-maksimum" class="prim-label">Harga maksimum paket</label>

                            <div class="relative">
                                <span class="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-sm text-muted">Rp</span>
                                <input
                                    id="harga-maksimum"
                                    type="number"
                                    min="0"
                                    step="1000"
                                    inputmode="numeric"
                                    wire:model.live.debounce.600ms="maxPriceInput"
                                    placeholder="Tanpa batas"
                                    class="prim-input pl-11"
                                >
                            </div>

                            <p class="mt-1.5 text-xs text-muted">
                                Menampilkan layanan yang memiliki paket aktif dengan harga di bawah batas ini.
                            </p>

                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach ([25000, 50000, 100000] as $batas)
                                    <button
                                        type="button"
                                        wire:key="batas-{{ $batas }}"
                                        wire:click="pilihHargaMaksimum({{ $batas }})"
                                        @class([
                                            'rounded-full px-3 py-1 text-xs font-medium transition',
                                            'bg-brand-fill text-white' => $maxPrice === $batas,
                                            'bg-canvas text-ink hover:bg-brand-soft' => $maxPrice !== $batas,
                                        ])
                                    >
                                        ≤ Rp{{ number_format($batas, 0, ',', '.') }}
                                    </button>
                                @endforeach

                                <button
                                    type="button"
                                    wire:click="pilihHargaMaksimum(null)"
                                    class="rounded-full px-3 py-1 text-xs font-medium text-muted transition hover:bg-canvas"
                                >
                                    Tanpa batas
                                </button>
                            </div>
                        </div>

                        {{-- Penyedia --}}
                        <div>
                            <label for="penyedia" class="prim-label">Penyedia layanan</label>

                            <select id="penyedia" wire:model.live="provider" class="prim-input">
                                <option value="">Semua penyedia</option>
                                @foreach ($providers as $item)
                                    <option value="{{ $item->slug }}">{{ $item->name }}</option>
                                @endforeach
                            </select>

                            <p class="mt-1.5 text-xs text-muted">
                                Batasi hasil pada layanan yang diterbitkan satu penyedia tertentu.
                            </p>
                        </div>
                    </div>

                    <div class="mt-5 flex flex-wrap items-center gap-3 border-t border-line-soft pt-4">
                        <button type="button" wire:click="togglePanelFilter" class="prim-btn h-9 text-sm">
                            Terapkan filter
                        </button>

                        @if ($this->hasActiveFilters())
                            <button type="button" wire:click="resetFilters" class="prim-btn-ghost h-9 text-sm">
                                Bersihkan semua filter
                            </button>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Ringkasan kriteria filter yang sedang aktif --}}
            @if (count($ringkasanFilter) > 0)
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <span class="text-xs text-white/80">Kriteria aktif:</span>

                    @foreach ($ringkasanFilter as $kriteria)
                        <span
                            wire:key="kriteria-{{ $kriteria['kunci'] }}"
                            class="inline-flex items-center gap-1.5 rounded-full bg-surface px-3 py-1 text-xs font-medium text-ink"
                        >
                            {{ $kriteria['label'] }}
                            <button
                                type="button"
                                wire:click="lepasFilter('{{ $kriteria['kunci'] }}')"
                                class="text-muted transition hover:text-status-cancel-fg"
                                aria-label="Lepas {{ $kriteria['label'] }}"
                            >
                                <flux:icon.x-mark class="size-3.5" />
                            </button>
                        </span>
                    @endforeach
                </div>
            @endif

            {{-- Ringkasan hasil + aksi bandingkan --}}
            <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-white/90">
                    Menampilkan {{ $services->count() }} dari {{ $services->total() }} layanan
                </p>

                <div class="flex items-center gap-3">
                    <div wire:loading class="text-xs text-white/80">Memuat hasil…</div>

                    @if (count($compareSelection) > 0)
                        <a href="{{ route('catalog.compare') }}" class="prim-btn h-9 bg-surface px-5 text-sm !text-brand hover:bg-surface/90" wire:navigate>
                            Bandingkan ({{ count($compareSelection) }})
                        </a>
                    @endif

                    @if ($this->hasActiveFilters())
                        <button type="button" wire:click="resetFilters" class="text-sm font-medium text-white underline underline-offset-4">
                            Reset filter
                        </button>
                    @endif
                </div>
            </div>

            {{-- Grid kartu layanan --}}
            @if ($services->isEmpty())
                <div class="mt-8 rounded-xl bg-surface p-12 text-center">
                    <flux:icon.magnifying-glass class="mx-auto size-8 text-muted-2" />
                    <p class="mt-3 font-medium text-ink-strong">Tidak ada layanan yang cocok</p>
                    <p class="mt-1 text-sm text-muted">Coba ubah kata kunci atau bersihkan filter yang aktif.</p>

                    @if ($this->hasActiveFilters())
                        <button type="button" wire:click="resetFilters" class="prim-btn mt-5">
                            Bersihkan filter
                        </button>
                    @endif
                </div>
            @else
                <div class="mt-6 grid gap-3.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    @foreach ($services as $service)
                        @php
                            $isCompared = in_array($service->id, $compareSelection, true);
                            $activePlans = $service->plans->where('is_active', true)->sortBy('price');
                            $firstPlan = $activePlans->first();
                            $discountedPlan = $activePlans->firstWhere(fn ($plan) => $plan->hasDiscount());
                            $preorderPlan = $activePlans->firstWhere('is_preorder', true);
                        @endphp

                        <article
                            wire:key="service-{{ $service->id }}"
                            class="prim-service-card relative transition hover:shadow-brand-sm"
                        >
                            @if ($discountedPlan)
                                <span class="prim-ribbon bg-tag">{{ $discountedPlan->discountLabel() }}</span>
                            @elseif ($preorderPlan)
                                <span class="prim-ribbon bg-brand-fill">{{ 'Preorder' }}</span>
                            @endif

                            <div class="p-4 pb-3">
                                <x-service-logo :service="$service" class="h-14" />

                                <h2 class="mt-3.5 font-display text-base font-semibold text-ink-strong">
                                    {{ $service->name }}
                                </h2>

                                <div class="mt-2.5 space-y-2.5">
                                    @forelse ($activePlans as $plan)
                                        <div>
                                            <div class="flex items-start justify-between gap-2">
                                                <p class="text-[13px] text-ink">{{ $plan->groupLabel() }}</p>
                                                <span class="prim-tag-period">{{ $plan->periodsLabel() }}</span>
                                            </div>

                                            <p class="text-sm font-semibold text-ink-strong">
                                                Rp{{ Number::format($plan->price, locale: 'id') }}
                                                <span class="text-xs font-normal text-muted">/ bln</span>
                                            </p>
                                        </div>
                                    @empty
                                        <p class="text-sm text-status-cancel-fg">Produk Varian tidak tersedia</p>
                                    @endforelse
                                </div>

                                <div class="mt-3 flex items-center justify-between gap-2">
                                    <a
                                        href="{{ route('catalog.show', $service->slug) }}"
                                        class="text-[13px] text-muted underline-offset-2 hover:text-brand hover:underline"
                                        wire:navigate
                                    >
                                        Lihat Skema Harga
                                    </a>

                                    <button
                                        type="button"
                                        wire:click="toggleCompare({{ $service->id }})"
                                        class="flex size-7 items-center justify-center rounded-full border transition {{ $isCompared ? 'border-brand bg-brand-fill text-white' : 'border-line-soft text-muted hover:border-brand hover:text-brand' }}"
                                        title="{{ $isCompared ? 'Lepas dari perbandingan' : 'Tambah ke perbandingan' }}"
                                    >
                                        <flux:icon :name="$isCompared ? 'check' : 'plus'" class="size-4" />
                                    </button>
                                </div>
                            </div>

                            <div class="mt-auto p-4 pt-0">
                                @if ($firstPlan)
                                    <a
                                        href="{{ route('transaction.checkout', $firstPlan) }}"
                                        class="prim-btn prim-btn-block"
                                        wire:navigate
                                    >Pesan</a>
                                @else
                                    <span class="prim-btn prim-btn-block cursor-not-allowed bg-line-soft !text-muted">
                                        Belum tersedia
                                    </span>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>

                {{--
                    Paginasi memakai tampilan PRIM. Parameter onDark dipakai karena
                    bagian ini berada di atas latar ungu, sehingga keterangan rentang
                    data perlu berwarna terang agar terbaca.
                --}}
                <div class="mt-10">
                    {{ $services->links('vendor.pagination.prim', ['onDark' => true]) }}
                </div>
            @endif
        </div>
    </section>

    {{-- Keterangan tambahan di luar area ungu --}}
    <section class="prim-container py-14">
        <div class="grid gap-5 sm:grid-cols-3">
            @foreach ([
                ['icon' => 'shield-check', 'title' => 'Akun bergaransi', 'desc' => 'Setiap pembelian dilindungi garansi selama masa aktif langganan.'],
                ['icon' => 'bolt', 'title' => 'Proses cepat', 'desc' => 'Pesanan diproses maksimal 1x24 jam setelah pembayaran terverifikasi.'],
                ['icon' => 'chat-bubble-left-right', 'title' => 'Dukungan langsung', 'desc' => 'Tim PRIM siap membantu melalui kanal WhatsApp resmi.'],
            ] as $item)
                <div class="prim-card flex items-start gap-4 p-5">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-soft">
                        <flux:icon :name="$item['icon']" class="size-5 text-brand" />
                    </span>
                    <div>
                        <h3 class="font-display text-sm font-semibold text-ink-strong">{{ $item['title'] }}</h3>
                        <p class="mt-1 text-sm text-muted">{{ $item['desc'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
</div>
