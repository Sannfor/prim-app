<div class="prim-container space-y-6 py-10">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-medium text-ink-strong">Bandingkan Layanan</h1>
            <p class="mt-1 text-sm text-muted">
                Bandingkan hingga {{ \Modules\Catalog\Livewire\Comparison::MAX_SERVICES }} layanan sekaligus: harga, durasi, jumlah perangkat, dan fitur.
            </p>
        </div>

        @if (count($selected) > 0)
            <div class="flex gap-2">
                <flux:button wire:click="clear" variant="ghost" icon="trash">
                    Kosongkan
                </flux:button>
                <flux:button :href="route('catalog.index')" variant="filled" icon="squares-2x2" wire:navigate>
                    Tambah dari Katalog
                </flux:button>
            </div>
        @endif
    </div>

    @if ($services->isEmpty())
        {{-- Keadaan kosong --}}
        <div class="rounded-xl border border-dashed border-line bg-surface p-12 text-center">
            <flux:icon.arrows-right-left class="mx-auto size-8 text-muted-2" />
            <p class="mt-3 font-medium">Belum ada layanan yang dipilih</p>
            <p class="mx-auto mt-1 max-w-md text-sm text-muted">
                Tambahkan minimal dua layanan dari katalog dengan menekan tombol bandingkan,
                lalu bandingkan paket, harga, dan fiturnya di sini.
            </p>
            <flux:button :href="route('catalog.index')" variant="filled" class="mt-4" wire:navigate>
                Jelajahi Katalog
            </flux:button>
        </div>
    @else
        {{--
            Pemberitahuan bila baru satu layanan dipilih. Perbandingan baru
            bermakna setelah ada dua layanan, sehingga pengunjung diarahkan
            menambah satu layanan lagi.
        --}}
        @if ($services->count() < 2)
            <div class="rounded-xl bg-status-wait-bg px-4 py-3">
                <p class="flex items-start gap-2 text-sm text-status-wait-fg">
                    <flux:icon.information-circle class="mt-0.5 size-4 shrink-0" />
                    <span>
                        Baru satu layanan yang dipilih. Tambahkan minimal dua layanan agar
                        harga, jumlah paket, dan fiturnya dapat dibandingkan.
                    </span>
                </p>
            </div>
        @endif

        {{-- Tabel perbandingan --}}
        <div class="overflow-x-auto rounded-xl bg-surface shadow-brand-xs">
            <table class="w-full min-w-[40rem] border-collapse text-sm">
                <thead>
                    <tr class="border-b border-line-soft dark:border-line">
                        <th class="w-48 p-4 text-left align-bottom font-medium text-muted">Perbandingan</th>

                        @foreach ($services as $service)
                            <th wire:key="head-{{ $service->id }}" class="p-4 text-left align-bottom">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <a
                                            href="{{ route('catalog.show', $service->slug) }}"
                                            class="font-semibold hover:text-brand"
                                            wire:navigate
                                        >
                                            {{ $service->name }}
                                        </a>
                                        <p class="mt-0.5 text-xs font-normal text-muted">{{ $service->provider->name }}</p>
                                    </div>
                                    <flux:button
                                        wire:click="remove({{ $service->id }})"
                                        variant="subtle"
                                        size="sm"
                                        icon="x-mark"
                                        title="Lepas dari perbandingan"
                                    />
                                </div>
                            </th>
                        @endforeach
                    </tr>
                </thead>

                <tbody>
                    @foreach ($rows as $index => $row)
                        <tr wire:key="row-{{ $index }}" class="border-b border-line-soft last:border-0">
                            <th class="p-4 text-left font-medium text-muted">{{ $row['label'] }}</th>

                            @foreach ($row['values'] as $columnIndex => $value)
                                <td
                                    wire:key="cell-{{ $index }}-{{ $columnIndex }}"
                                    @class([
                                        'p-4',
                                        'bg-status-done-bg font-semibold text-status-done-fg' => $row['highlight'] === $columnIndex,
                                    ])
                                >
                                    {{ $value }}
                                </td>
                            @endforeach
                        </tr>
                    @endforeach

                    {{-- Baris aksi pembelian --}}
                    <tr>
                        <th class="p-4 text-left font-medium text-muted">Paket termurah</th>
                        @foreach ($services as $service)
                            @php $cheapest = $service->plans->where('is_active', true)->sortBy('price')->first(); @endphp
                            <td wire:key="buy-{{ $service->id }}" class="p-4">
                                @if ($cheapest)
                                    <flux:button
                                        :href="route('transaction.checkout', $cheapest->id)"
                                        variant="filled"
                                        size="sm"
                                        icon="shopping-cart"
                                        wire:navigate
                                    >
                                        {{ $cheapest->formattedPrice() }}
                                    </flux:button>
                                    <p class="mt-1 text-xs text-muted">{{ $cheapest->name }}</p>
                                @else
                                    <span class="text-muted">Belum ada paket</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="text-xs text-muted">
            Sel berwarna hijau menandai nilai paling menguntungkan pada baris tersebut.
            Perbandingan hanya mempertimbangkan paket yang berstatus aktif.
        </p>
    @endif

    {{-- Saran layanan lain --}}
    @if ($available->isNotEmpty())
        <section>
            <h2 class="text-lg font-semibold tracking-tight">Tambahkan layanan lain</h2>

            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($available as $service)
                    <div
                        wire:key="available-{{ $service->id }}"
                        class="flex items-center justify-between gap-3 rounded-lg border border-line-soft bg-surface p-3 "
                    >
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ $service->name }}</p>
                            <p class="truncate text-xs text-muted">{{ $service->provider->name }}</p>
                        </div>

                        <flux:button
                            wire:click="add({{ $service->id }})"
                            variant="ghost"
                            size="sm"
                            icon="plus"
                            title="Tambahkan ke perbandingan"
                        />
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
