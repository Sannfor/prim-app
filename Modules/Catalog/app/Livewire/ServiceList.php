<?php

namespace Modules\Catalog\Livewire;

use App\Models\Category;
use App\Models\Provider;
use App\Models\Service;
use App\Support\WithPrimPagination;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Katalog layanan premium PRIM dengan pencarian, filter, dan pengurutan.
 *
 * Halaman ini bersifat publik: pengunjung dapat menelusuri katalog tanpa
 * login, dan baru diarahkan masuk ketika hendak membeli paket.
 */
#[Layout('layouts::app')]
#[Title('Katalog Layanan')]
class ServiceList extends Component
{
    use WithPrimPagination;

    /**
     * Kata kunci pencarian pada nama, tagline, atau deskripsi layanan.
     */
    #[Url(as: 'q', history: true)]
    public string $search = '';

    /**
     * Filter kategori berdasarkan slug.
     */
    #[Url(as: 'kategori', history: true)]
    public string $category = '';

    /**
     * Filter penyedia layanan berdasarkan slug.
     */
    #[Url(as: 'provider', history: true)]
    public string $provider = '';

    /**
     * Batas harga maksimum paket termurah.
     */
    #[Url(as: 'maks', history: true)]
    public ?int $maxPrice = null;

    /**
     * Urutan hasil: terbaru, termurah, termahal, atau nama.
     */
    #[Url(as: 'urut', history: true)]
    public string $sort = 'terbaru';

    /**
     * Jumlah kartu per halaman. Desain menampilkan grid 4 kolom.
     */
    public int $perPage = 12;

    /**
     * Isi kolom batas harga maksimum pada panel filter.
     *
     * Dipisahkan dari $maxPrice yang bertipe bilangan bulat karena kolom masukan
     * dapat kosong. Nilai kosong berarti tanpa batas harga.
     */
    public string $maxPriceInput = '';

    /**
     * Apakah panel filter lanjutan sedang terbuka.
     */
    public bool $panelFilter = false;

    /**
     * Buka atau tutup panel filter lanjutan.
     */
    public function togglePanelFilter(): void
    {
        $this->panelFilter = ! $this->panelFilter;
    }

    /**
     * Selaraskan isi kolom harga dengan nilai filter, termasuk ketika halaman
     * dibuka dari tautan yang sudah membawa parameter maks.
     */
    public function mount(): void
    {
        $this->maxPriceInput = $this->maxPrice === null ? '' : (string) $this->maxPrice;
    }

    /**
     * Terapkan batas harga yang diketik pengguna.
     */
    public function updatedMaxPriceInput(string $value): void
    {
        $this->maxPrice = $value === '' ? null : max(0, (int) $value);
        $this->resetPage();
    }

    /**
     * Terapkan salah satu pilihan batas harga cepat.
     */
    public function pilihHargaMaksimum(?int $nilai): void
    {
        $this->maxPrice = $nilai;
        $this->maxPriceInput = $nilai === null ? '' : (string) $nilai;
        $this->resetPage();
    }

    /**
     * Kembalikan ke halaman pertama setiap kali filter berubah.
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'category', 'provider', 'maxPrice', 'sort'], true)) {
            $this->resetPage();
        }
    }

    /**
     * Bersihkan seluruh filter dan kembali ke tampilan awal.
     */
    public function resetFilters(): void
    {
        $this->reset(['search', 'category', 'provider', 'maxPrice', 'maxPriceInput']);
        $this->sort = 'terbaru';
        $this->resetPage();
    }

    /**
     * Ringkasan kriteria filter yang sedang aktif.
     *
     * Ditampilkan pada halaman katalog agar pengunjung tahu penyaring apa saja
     * yang sedang berlaku, sebagaimana diminta pada skenario filter harga.
     *
     * @return list<array{kunci: string, label: string}>
     */
    public function ringkasanFilter(): array
    {
        $ringkasan = [];

        if ($this->search !== '') {
            $ringkasan[] = ['kunci' => 'search', 'label' => 'Kata kunci: "'.$this->search.'"'];
        }

        if ($this->category !== '') {
            $nama = Category::query()->where('slug', $this->category)->value('name') ?? $this->category;
            $ringkasan[] = ['kunci' => 'category', 'label' => 'Kategori: '.$nama];
        }

        if ($this->provider !== '') {
            $nama = Provider::query()->where('slug', $this->provider)->value('name') ?? $this->provider;
            $ringkasan[] = ['kunci' => 'provider', 'label' => 'Penyedia: '.$nama];
        }

        if ($this->maxPrice !== null) {
            $ringkasan[] = [
                'kunci' => 'maxPrice',
                'label' => 'Harga maks. Rp'.number_format($this->maxPrice, 0, ',', '.'),
            ];
        }

        return $ringkasan;
    }

    /**
     * Lepas satu kriteria filter dari ringkasan.
     */
    public function lepasFilter(string $kunci): void
    {
        match ($kunci) {
            'search' => $this->search = '',
            'category' => $this->category = '',
            'provider' => $this->provider = '',
            'maxPrice' => $this->pilihHargaMaksimum(null),
            default => null,
        };

        $this->resetPage();
    }

    /**
     * Apakah ada filter yang sedang aktif.
     */
    public function hasActiveFilters(): bool
    {
        return $this->search !== ''
            || $this->category !== ''
            || $this->provider !== ''
            || $this->maxPrice !== null;
    }

    /**
     * Tambah atau lepas layanan dari daftar bandingkan (maksimal 4).
     */
    public function toggleCompare(int $serviceId): void
    {
        $compare = session('compare', []);

        if (in_array($serviceId, $compare, true)) {
            $compare = array_values(array_diff($compare, [$serviceId]));
            Flux::toast(variant: 'warning', text: 'Layanan dihapus dari daftar bandingkan.');
        } elseif (count($compare) >= 4) {
            Flux::toast(variant: 'danger', text: 'Maksimal 4 layanan dapat dibandingkan sekaligus.');

            return;
        } else {
            $compare[] = $serviceId;
            Flux::toast(variant: 'success', text: 'Layanan ditambahkan ke daftar bandingkan.');
        }

        session(['compare' => $compare]);
    }

    /**
     * Daftar id layanan yang sedang dipilih untuk dibandingkan.
     *
     * @return list<int>
     */
    public function compareSelection(): array
    {
        return array_values(session('compare', []));
    }

    public function render(): View
    {
        $services = Service::query()
            ->active()
            ->withCatalogRelations()
            ->when($this->search !== '', function ($query) {
                /*
                 * Karakter % dan _ adalah wildcard pada LIKE. Bila diketik
                 * pengunjung, keduanya harus diperlakukan sebagai huruf biasa agar
                 * pencarian "%%%" tidak mengembalikan seluruh layanan.
                 */
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $this->search);
                $term = '%'.$escaped.'%';

                $query->where(function ($q) use ($term) {
                    $q->whereRaw("name LIKE ? ESCAPE '\\'", [$term])
                        ->orWhereRaw("tagline LIKE ? ESCAPE '\\'", [$term])
                        ->orWhereRaw("description LIKE ? ESCAPE '\\'", [$term]);
                });
            })
            ->when($this->category !== '', function ($query) {
                $query->whereHas('category', fn ($q) => $q->where('slug', $this->category));
            })
            ->when($this->provider !== '', function ($query) {
                $query->whereHas('provider', fn ($q) => $q->where('slug', $this->provider));
            })
            ->when($this->maxPrice !== null, function ($query) {
                $query->whereHas('plans', function ($q) {
                    $q->where('is_active', true)->where('price', '<=', $this->maxPrice);
                });
            });

        // Pengurutan dipisah dari rantai filter karena match() tidak dapat
        // dirantai langsung sebagai method builder.
        match ($this->sort) {
            'termurah' => $services->withMin(
                ['plans as lowest_price' => fn ($q) => $q->where('is_active', true)],
                'price'
            )->orderBy('lowest_price'),
            'termahal' => $services->withMin(
                ['plans as lowest_price' => fn ($q) => $q->where('is_active', true)],
                'price'
            )->orderByDesc('lowest_price'),
            'nama' => $services->orderBy('name'),
            /*
             * Urutan bawaan "terbaru" memakai id sebagai penentu kedua agar
             * hasilnya tetap sama ketika beberapa layanan dibuat pada detik
             * yang sama (mis. data awal), sehingga halaman tidak berubah-ubah.
             */
            default => $services->orderByDesc('created_at')->orderByDesc('id'),
        };

        $services = $services->paginate($this->perPage);

        return view('catalog::livewire.service-list', [
            'services' => $services,
            'categories' => Category::query()->withActiveServices()->orderBy('name')->get(),
            'providers' => Provider::query()->withActiveServices()->orderBy('name')->get(),
            'compareSelection' => $this->compareSelection(),
            'ringkasanFilter' => $this->ringkasanFilter(),
        ]);
    }
}
