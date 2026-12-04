@extends('layouts.admin')

@section('title', 'Tambah Produk Digiflazz - Admin Atlantic Pedia')
@section('page-title', 'Tambah Produk Digiflazz')

@section('content')
<div class="d-flex flex-column gap-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h1 class="fw-bold fs-4 m-0">Tambah Produk Digiflazz</h1>
            <p class="tx-mute fs-12 m-0">Pilih produk yang tersedia, tentukan seller, lalu simpan ke akun buyer Digiflazz.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.bot.digiflazz.index') }}" class="btn-soft">
                <span class="ms ms-sm align-middle me-1">arrow_back</span>Kembali
            </a>
            @can('products.view')
                <a href="{{ route('admin.products.sync-digiflazz.index') }}" class="btn-soft">
                    <span class="ms ms-sm align-middle me-1">sync</span>Sinkronkan ke Katalog
                </a>
            @endcan
        </div>
    </div>

    <x-ui.card>
        <form method="GET" action="{{ route('admin.bot.digiflazz.products.index') }}" class="row g-3 align-items-end">
            <div class="col-md-5">
                <x-ui.input name="q" label="Cari produk" placeholder="Nama, kode, brand, kategori..." :value="$search" />
            </div>
            <div class="col-md-4">
                <x-ui.select name="category" label="Kategori" placeholder="Semua kategori"
                    :options="$categories" :value="$selectedCategory" />
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn-navy">
                    <span class="ms ms-sm align-middle me-1">search</span>Cari
                </button>
                <a href="{{ route('admin.bot.digiflazz.products.index') }}" class="btn-soft">Reset</a>
            </div>
        </form>
    </x-ui.card>

    <x-ui.data-table title="Produk tersedia di Digiflazz"
        :columns="[
            ['label' => 'Kategori'],
            ['label' => 'Brand'],
            ['label' => 'Produk'],
            ['label' => 'Kode'],
            ['label' => 'Aksi', 'class' => 'text-end'],
        ]"
        :search="false">
        @forelse ($products as $product)
            <tr>
                <td>{{ $product['category'] ?? '—' }}</td>
                <td>{{ $product['brand'] ?? '—' }}</td>
                <td>
                    <div class="fw-semibold">{{ $product['product'] ?? 'Produk tanpa nama' }}</div>
                    @if (filled($product['description'] ?? null))
                        <div class="tx-mute fs-11">{{ $product['description'] }}</div>
                    @endif
                </td>
                <td class="font-monospace fs-11">{{ $product['code'] ?? '—' }}</td>
                <td class="text-end">
                    <x-ui.actions :actions="[
                        ['label' => 'Pilih Seller & Tambah', 'icon' => 'store', 'href' => route('admin.bot.digiflazz.products.edit', $product['id'])],
                    ]" />
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5">
                    <x-ui.empty-state icon="inventory_2" title="Produk tidak ditemukan"
                        description="Coba ubah pencarian atau kategori. Daftar ini menampilkan produk yang tersedia untuk ditambahkan di Digiflazz." />
                </td>
            </tr>
        @endforelse

        <x-slot:footer>
            <span class="fs-12 tx-mute">Menampilkan {{ $products->firstItem() ?? 0 }}–{{ $products->lastItem() ?? 0 }} dari {{ $products->total() }} produk</span>
            {{ $products->links() }}
        </x-slot:footer>
    </x-ui.data-table>
</div>
@endsection
