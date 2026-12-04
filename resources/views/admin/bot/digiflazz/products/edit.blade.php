@extends('layouts.admin')

@section('title', 'Pilih Seller Digiflazz - Admin Atlantic Pedia')
@section('page-title', 'Pilih Seller Digiflazz')

@section('content')
<div class="d-flex flex-column gap-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h1 class="fw-bold fs-4 m-0">Pilih Seller</h1>
            <p class="tx-mute fs-12 m-0">Produk hanya dikirim ke akun buyer Digiflazz setelah kamu menyimpan pilihan seller.</p>
        </div>
        <a href="{{ route('admin.bot.digiflazz.products.index') }}" class="btn-soft">
            <span class="ms ms-sm align-middle me-1">arrow_back</span>Kembali ke Produk
        </a>
    </div>

    <x-ui.card title="Detail Produk">
        <dl class="row mb-0 fs-12 g-2">
            <dt class="col-sm-3 tx-mute fw-normal">Nama produk</dt>
            <dd class="col-sm-9 m-0 fw-semibold">{{ $product['product'] ?? '—' }}</dd>
            <dt class="col-sm-3 tx-mute fw-normal">Kode</dt>
            <dd class="col-sm-9 m-0 font-monospace">{{ $product['code'] ?? '—' }}</dd>
            <dt class="col-sm-3 tx-mute fw-normal">Kategori / Brand</dt>
            <dd class="col-sm-9 m-0">{{ $product['category'] ?? '—' }} / {{ $product['brand'] ?? '—' }}</dd>
            @if (filled($product['description'] ?? null))
                <dt class="col-sm-3 tx-mute fw-normal">Deskripsi</dt>
                <dd class="col-sm-9 m-0">{{ $product['description'] }}</dd>
            @endif
        </dl>
    </x-ui.card>

    <x-ui.card title="Seller tersedia">
        @if (empty($sellers))
            <x-ui.empty-state icon="storefront" title="Belum ada seller tersedia"
                description="Digiflazz tidak mengembalikan seller untuk produk ini. Produk belum ditambahkan ke akun buyer." />
        @else
            @php
                $sellerOptions = collect($sellers)->mapWithKeys(fn ($seller) => [
                    (string) $seller['id'] => ($seller['seller'] ?? 'Seller')
                        .' · Rp '.number_format((float) ($seller['price'] ?? 0), 0, ',', '.')
                        .' · Stok '.(($seller['unlimited_stock'] ?? false) ? 'tak terbatas' : (string) ($seller['stock'] ?? 0)),
                ])->all();
            @endphp

            <form method="POST" action="{{ route('admin.bot.digiflazz.products.store', $product['id']) }}">
                @csrf
                <div class="d-flex flex-column gap-3">
                    <x-ui.select name="seller_id" label="Seller" placeholder="Pilih seller..." :options="$sellerOptions"
                        hint="Seller termurah ditampilkan lebih dulu. Pilih sesuai kebutuhan sebelum menyimpan ke Digiflazz." required />
                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn-navy"
                            data-confirm="Tambahkan produk ini dengan seller terpilih ke akun buyer Digiflazz?">
                            <span class="ms ms-sm align-middle me-1">save</span>Simpan ke Digiflazz
                        </button>
                    </div>
                </div>
            </form>
        @endif
    </x-ui.card>

    <p class="tx-mute fs-11 mb-0">Setelah berhasil disimpan di Digiflazz, jalankan sinkronisasi pricelist secara manual agar produk masuk ke katalog Atlantic.</p>
</div>
@endsection
