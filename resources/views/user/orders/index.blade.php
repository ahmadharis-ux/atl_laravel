@extends('layouts.app')

@section('title', $tab === 'h2h' ? 'Laporan H2H - Atlantic Pedia' : 'Riwayat Transaksi - Atlantic Pedia')

@section('content')
<div class="d-flex flex-column gap-3">

    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('dashboard') }}" class="ap-icon-btn" data-tip="Kembali"><span class="ms ms-md">arrow_back</span></a>
        <div>
            <h1 class="fw-bold fs-4 m-0">{{ $tab === 'h2h' ? 'Laporan Transaksi H2H' : 'Riwayat Transaksi' }}</h1>
            <p class="tx-mute fs-12 m-0">{{ $tab === 'h2h' ? 'Pembelian yang kamu lakukan lewat API reseller (H2H).' : 'Semua pesanan yang pernah kamu buat.' }}</p>
        </div>
    </div>

    @if ($showH2hTab)
        <nav class="ptabs">
            <a href="{{ route('orders.index') }}" @class(['active' => $tab === 'all']) @if ($tab === 'all') aria-current="page" @endif>Semua</a>
            <a href="{{ route('orders.index', ['tab' => 'h2h']) }}" @class(['active' => $tab === 'h2h']) @if ($tab === 'h2h') aria-current="page" @endif>H2H</a>
        </nav>
    @endif

    @if ($tab === 'h2h')
        <div class="row g-3 row-cols-1 row-cols-sm-2 row-cols-xl-4">
            @foreach ($h2hStats as $stat)
                <div class="col">
                    <x-ui.stat-card :label="$stat['label']" :value="$stat['value']" :icon="$stat['icon']" :tone="$stat['tone']" />
                </div>
            @endforeach
        </div>

        <div class="card-ap r-card p-3">
            <div class="pb-2">
                <h3 class="fw-bold fs-6 m-0">Tren 14 Hari Terakhir</h3>
                <p class="fs-12 tx-mute m-0">Jumlah transaksi &amp; nominal pembelian H2H.</p>
            </div>
            <x-ui.chart id="chartH2hUser" type="line" :config="$h2hChart" height="16rem" />
        </div>
    @endif

    <div class="card-ap r-card p-3">
        <ul class="trx list-unstyled m-0">
            @forelse ($orders as $order)
                <li data-row-href="{{ route('orders.show', $order) }}">
                    <span class="ibox ibox-44 bg-mint-l tx-mintt"><span class="ms" style="font-size:20px">shopping_bag</span></span>
                    <div class="t">
                        <div class="fw-bold text-truncate">{{ $order->product?->name ?? 'Produk tidak tersedia' }}</div>
                        <div class="fs-12 tx-mute text-truncate">
                            {{ $order->order_number }} &middot; {{ $order->target }}@if ($order->target_zone) ({{ $order->target_zone }})@endif
                        </div>
                        @if ($order->source === 'api')
                            <span class="pill bg-gold tx-gold fs-11 mt-1 align-self-start">H2H / API</span>
                        @endif
                        <div class="fs-11 tx-skyd">{{ $order->created_at->format('d M Y, H:i') }}</div>
                    </div>
                    <div class="d-flex flex-column align-items-end gap-1 flex-shrink-0">
                        <span class="num fw-bold">Rp {{ number_format($order->amount, 0, ',', '.') }}</span>
                        <span class="pill fs-11 {{ $order->status->tone() }}">{{ $order->status->label() }}</span>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <a href="{{ route('orders.show', $order) }}" class="ap-icon-btn" data-tip="Detail"><span class="ms ms-md">chevron_right</span></a>
                    </div>
                </li>
            @empty
                <li class="d-block border-0 p-0">
                    @if ($tab === 'h2h')
                        <x-ui.empty-state icon="api" title="Belum ada transaksi H2H" description="Pembelian lewat API reseller akan tampil di sini." />
                    @else
                        <x-ui.empty-state icon="receipt_long" title="Belum ada transaksi" description="Pesanan yang kamu buat akan tampil di sini.">
                            <a href="{{ route('products.index') }}" class="btn-ap btn-mint justify-content-center">Mulai Belanja</a>
                        </x-ui.empty-state>
                    @endif
                </li>
            @endforelse
        </ul>
    </div>

    @if ($orders->hasPages())
        <div class="d-flex justify-content-center">{{ $orders->links() }}</div>
    @endif
</div>
@endsection
