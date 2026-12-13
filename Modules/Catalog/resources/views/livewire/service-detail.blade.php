<div class="prim-container space-y-8 py-10">
    {{-- Navigasi remah --}}
    <nav class="flex items-center gap-2 text-sm text-muted">
        <a href="{{ route('catalog.index') }}" class="hover:text-brand" wire:navigate>Katalog</a>
        <span>/</span>
        <span>{{ $service->category->name }}</span>
        <span>/</span>
        <span class="font-medium text-ink-strong dark:text-ink-strong">{{ $service->name }}</span>
    </nav>

    {{-- Kepala layanan --}}
    <header class="rounded-2xl border border-line-soft bg-surface p-6 sm:p-8 ">
        <div class="flex flex-wrap items-start justify-between gap-6">
            <div class="flex items-start gap-4">
                <span class="flex size-16 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-xl font-bold text-brand dark:bg-brand-soft dark:text-brand">
                    {{ Str::of($service->name)->substr(0, 2)->upper() }}
                </span>

                <div>
                    <h1 class="text-2xl font-medium text-ink-strong">{{ $service->name }}</h1>
                    <p class="mt-1 text-sm text-muted">
                        oleh {{ $service->provider->name }}
                        @if ($service->provider->website)
                            · <a href="{{ $service->provider->website }}" target="_blank" class="text-brand hover:underline">Kunjungi situs penyedia</a>
                        @endif
                    </p>

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <flux:badge size="sm" color="indigo">{{ $service->category->name }}</flux:badge>
                        @if ($rating !== null)
                            <flux:badge size="sm" color="amber">★ {{ $rating }} / 5</flux:badge>
                        @endif
                        <flux:badge size="sm" color="zinc">{{ $service->plans->where('is_active', true)->count() }} paket</flux:badge>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <flux:button wire:click="toggleCompare" variant="{{ $isCompared ? 'primary' : 'ghost' }}" icon="{{ $isCompared ? 'check' : 'arrows-right-left' }}">
                    {{ $isCompared ? 'Dibandingkan' : 'Bandingkan' }}
                </flux:button>
                <flux:button :href="route('catalog.compare')" variant="ghost" icon="table-cells" wire:navigate>
                    Lihat Perbandingan
                </flux:button>
            </div>
        </div>

        <p class="mt-6 max-w-3xl text-sm/relaxed text-muted">
            {{ $service->description }}
        </p>
    </header>

    {{-- Daftar paket --}}
    <section>
        <h2 class="text-lg font-semibold tracking-tight">Pilih paket langganan</h2>
        <p class="mt-1 text-sm text-muted">
            Harga dan fitur di bawah ini disediakan oleh penyedia layanan.
        </p>

        @if ($plans->isEmpty())
            <div class="mt-4 rounded-xl border border-dashed border-line bg-surface p-10 text-center">
                <p class="font-medium">Belum ada paket aktif</p>
                <p class="mt-1 text-sm text-muted">Penyedia layanan belum menawarkan paket untuk layanan ini.</p>
            </div>
        @else
            <div class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($plans as $plan)
                    <article
                        wire:key="plan-{{ $plan->id }}"
                        class="flex flex-col rounded-xl bg-canvas p-5"
                    >
                        <h3 class="font-semibold">{{ $plan->name }}</h3>

                        <p class="mt-2 text-2xl font-bold text-brand">
                            {{ $plan->formattedPrice() }}
                        </p>

                        <p class="mt-1 text-xs text-muted">
                            {{ $plan->durationLabel() }}
                            @if ($plan->monthlyPrice() !== null)
                                · setara Rp{{ Number::format($plan->monthlyPrice(), locale: 'id') }}/bulan
                            @endif
                        </p>

                        @if ($plan->description)
                            <p class="mt-3 text-sm text-muted">{{ $plan->description }}</p>
                        @endif

                        <dl class="mt-4 flex-1 space-y-2 text-sm">
                            <div class="flex justify-between gap-3">
                                <dt class="text-muted">Durasi</dt>
                                <dd class="font-medium">{{ $plan->durationLabel() }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-muted">Perangkat</dt>
                                <dd class="font-medium">{{ $plan->max_devices }} bersamaan</dd>
                            </div>
                        </dl>

                        @if (! empty($plan->features))
                            <ul class="mt-4 space-y-1.5 border-t border-line-soft pt-4 text-sm dark:border-line">
                                @foreach ($plan->features as $feature)
                                    <li class="flex items-start gap-2">
                                        <flux:icon.check class="mt-0.5 size-4 shrink-0 text-status-done-fg" />
                                        <span class="text-muted">{{ $feature }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        <flux:button
                            :href="route('transaction.checkout', $plan->id)"
                            variant="filled"
                            icon="shopping-cart"
                            class="mt-5 w-full"
                            wire:navigate
                        >
                            Berlangganan
                        </flux:button>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    {{-- Formulir ulasan: hanya untuk pembeli layanan ini yang belum mengulas --}}
    @if ($bolehMengulas)
        <section class="rounded-2xl border border-line-soft bg-surface p-6">
            <h2 class="text-lg font-semibold tracking-tight">Tulis Ulasan</h2>
            <p class="mt-1 text-sm text-muted">
                Anda sudah berlangganan layanan ini, jadi Anda dapat memberi nilai dan ulasan.
                Ulasan hanya dapat ditulis satu kali untuk setiap layanan.
            </p>

            <form wire:submit="simpanUlasan" class="mt-4 space-y-4">
                <div class="max-w-xs">
                    <label for="ratingUlasan" class="prim-label">Rating</label>
                    <select id="ratingUlasan" wire:model="ratingUlasan" class="prim-input">
                        <option value="0" disabled>Pilih rating</option>
                        @foreach ([5, 4, 3, 2, 1] as $nilai)
                            <option value="{{ $nilai }}">{{ str_repeat('★', $nilai) }} ({{ $nilai }})</option>
                        @endforeach
                    </select>
                    @error('ratingUlasan') <p class="mt-1 text-sm text-status-cancel-fg">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="komentarUlasan" class="prim-label">Komentar (opsional)</label>
                    <textarea
                        id="komentarUlasan"
                        wire:model="komentarUlasan"
                        rows="3"
                        class="prim-input"
                        placeholder="Ceritakan pengalaman Anda memakai layanan ini"
                    ></textarea>
                    @error('komentarUlasan') <p class="mt-1 text-sm text-status-cancel-fg">{{ $message }}</p> @enderror
                </div>

                <button type="submit" class="prim-btn h-11 px-6" wire:loading.attr="disabled">
                    <span wire:loading.remove>Kirim Ulasan</span>
                    <span wire:loading>Menyimpan…</span>
                </button>
            </form>
        </section>
    @elseif ($sudahMengulas)
        <p class="rounded-2xl bg-canvas px-5 py-4 text-sm text-muted">
            Anda sudah menulis ulasan untuk layanan ini. Terima kasih.
        </p>
    @endif

    {{-- Ulasan pengguna --}}
    @if ($service->reviews->isNotEmpty())
        <section class="rounded-2xl border border-line-soft bg-surface p-6 ">
            <h2 class="text-lg font-semibold tracking-tight">Ulasan pengguna</h2>

            <div class="mt-4 space-y-4">
                @foreach ($service->reviews as $review)
                    <article wire:key="review-{{ $review->id }}" class="border-b border-line-soft pb-4 last:border-0 last:pb-0 dark:border-line">
                        <div class="flex items-center gap-2">
                            <span class="font-medium">{{ $review->user->name }}</span>
                            <span class="text-amber-500">{{ str_repeat('★', $review->rating) }}</span>
                        </div>
                        @if ($review->comment)
                            <p class="mt-1 text-sm text-muted">{{ $review->comment }}</p>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    @endif
</div>
