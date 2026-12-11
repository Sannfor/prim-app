<div class="mx-auto max-w-4xl space-y-6">
    <nav class="flex items-center gap-2 text-sm text-muted">
        <a href="{{ route('subscription.index') }}" class="hover:text-brand" wire:navigate>Langganan Saya</a>
        <span>/</span>
        <span class="font-medium text-ink-strong dark:text-ink-strong">Perpanjang</span>
    </nav>

    <header class="rounded-2xl border border-line-soft bg-surface p-6 ">
        <h1 class="text-2xl font-medium text-ink-strong">Perpanjang {{ $service->name }}</h1>

        <p class="mt-2 text-sm text-muted">
            Langganan <strong>{{ $subscription->plan->name }}</strong>
            @if ($subscription->isActive())
                masih aktif hingga {{ $subscription->ends_at->translatedFormat('d F Y') }}
                ({{ $subscription->daysRemaining() }} hari lagi).
                Masa aktif baru akan disambung mulai tanggal tersebut, sehingga sisa masa aktif tidak hilang.
            @else
                sudah berakhir pada {{ $subscription->ends_at->translatedFormat('d F Y') }}.
                Masa aktif baru akan dimulai sejak pembayaran berhasil.
            @endif
        </p>
    </header>

    <section>
        <h2 class="text-lg font-semibold tracking-tight">Pilih paket perpanjangan</h2>

        @if ($plans->isEmpty())
            <div class="mt-4 rounded-xl border border-dashed border-line bg-surface p-10 text-center">
                <p class="font-medium">Belum ada paket aktif</p>
                <p class="mt-1 text-sm text-muted">Penyedia belum menawarkan paket untuk layanan ini.</p>
            </div>
        @else
            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($plans as $plan)
                    <article
                        wire:key="renew-{{ $plan->id }}"
                        @class([
                            'flex flex-col rounded-xl border bg-surface p-5 ',
                            'border-brand-surface ring-1 ring-indigo-500' => $plan->id === $subscription->plan_id,
                            'border-line-soft dark:border-line' => $plan->id !== $subscription->plan_id,
                        ])
                    >
                        @if ($plan->id === $subscription->plan_id)
                            <flux:badge size="sm" color="indigo" class="mb-2 self-start">Paket Anda saat ini</flux:badge>
                        @endif

                        <h3 class="font-semibold">{{ $plan->name }}</h3>
                        <p class="mt-2 text-xl font-bold text-brand">
                            {{ $plan->formattedPrice() }}
                        </p>
                        <p class="mt-1 text-xs text-muted">
                            {{ $plan->durationLabel() }} · {{ $plan->max_devices }} perangkat
                        </p>

                        @if ($plan->description)
                            <p class="mt-3 flex-1 text-sm text-muted">{{ $plan->description }}</p>
                        @endif

                        <flux:button
                            :href="route('transaction.checkout', $plan->id)"
                            variant="filled"
                            icon="arrow-path"
                            class="mt-4 w-full"
                            wire:navigate
                        >
                            Pilih Paket Ini
                        </flux:button>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</div>
