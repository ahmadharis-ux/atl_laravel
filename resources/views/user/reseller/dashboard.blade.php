@extends('layouts.app')

@section('title', 'Dashboard H2H - Atlantic Pedia')

@section('content')
<div class="d-flex flex-column gap-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('settings.reseller') }}" class="ap-icon-btn" data-tip="Kembali ke Akses API">
                <span class="ms ms-md">arrow_back</span>
            </a>
            <div>
                <h1 class="fw-bold fs-4 m-0">Dashboard Penjualan H2H</h1>
                <p class="tx-mute fs-12 m-0">Rekap pesanan API akunmu selama 30 hari terakhir. Pembelian web tidak dihitung.</p>
            </div>
        </div>
        <a href="{{ route('settings.reseller.docs') }}" class="btn-soft">
            <span class="ms ms-sm align-middle">description</span> Dokumentasi API
        </a>
    </div>

    <div class="row g-3 row-cols-1 row-cols-sm-3">
        <div class="col">
            <x-ui.stat-card
                label="Transaksi API"
                :value="number_format($stats['apiOrders'], 0, ',', '.')"
                icon="api"
                tone="bg-tealc-m tx-tealt"
            />
        </div>
        <div class="col">
            <x-ui.stat-card
                label="Pesanan Sukses"
                :value="number_format($stats['successfulOrders'], 0, ',', '.')"
                icon="task_alt"
                tone="bg-mint-l tx-mintt"
            />
        </div>
        <div class="col">
            <x-ui.stat-card
                label="Penjualan Sukses"
                :value="'Rp '.number_format($stats['salesAmount'], 0, ',', '.')"
                icon="payments"
                tone="bg-gold tx-gold"
            />
        </div>
    </div>

    <section class="card-ap r-card p-3">
        <div class="pb-2">
            <h2 class="fw-bold fs-5 m-0">Tren Penjualan API</h2>
            <p class="fs-12 tx-mute m-0">Jumlah transaksi dan nominal pesanan sukses selama 7 hari terakhir.</p>
        </div>
        <x-ui.chart id="chartMyResellerSales" type="line" :config="$chart" height="18rem" />
    </section>

    <x-ui.data-table
        id="tblMyResellerOrders"
        title="Transaksi API Terbaru"
        :search="false"
        :columns="[
            ['label' => 'Nomor Pesanan'],
            ['label' => 'Produk'],
            ['label' => 'Waktu'],
            ['label' => 'Nominal', 'class' => 'text-end'],
            ['label' => 'Status'],
        ]"
    >
        @forelse ($recentOrders as $order)
            <tr>
                <td class="fw-semibold">{{ $order->order_number }}</td>
                <td>{{ $order->product?->name ?? '-' }}</td>
                <td class="tx-mute fs-12 text-nowrap">{{ $order->created_at?->locale('id')->translatedFormat('d M Y, H:i') }}</td>
                <td class="num text-end">Rp {{ number_format((int) $order->amount, 0, ',', '.') }}</td>
                <td><span class="pill {{ $order->status->tone() }}">{{ $order->status->label() }}</span></td>
            </tr>
        @empty
            <tr>
                <td colspan="5">
                    <x-ui.empty-state
                        icon="receipt_long"
                        title="Belum ada transaksi H2H"
                        description="Pesanan yang dibuat melalui API akan tampil di sini."
                    />
                </td>
            </tr>
        @endforelse
    </x-ui.data-table>
</div>
@endsection
