@extends('layouts.admin')

@section('title', 'Dashboard Penjualan Reseller - Admin Atlantic Pedia')
@section('page-title', 'Dashboard Reseller')

@section('content')
<div class="d-flex flex-column gap-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h1 class="fw-bold fs-4 m-0">Dashboard Penjualan Reseller / H2H</h1>
            <p class="tx-mute fs-12 m-0">
                Rekap pesanan API 30 hari terakhir. Pembelian web oleh akun reseller tidak dihitung.
            </p>
        </div>
        <a href="{{ route('admin.resellers.index') }}" class="btn-soft">
            <span class="ms ms-sm align-middle">manage_accounts</span> Kelola Akses API
        </a>
    </div>

    <div class="row g-3 row-cols-1 row-cols-sm-2 row-cols-xl-4">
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
        <div class="col">
            <x-ui.stat-card
                label="Akun Reseller Aktif"
                :value="number_format($stats['activeResellers'], 0, ',', '.')"
                icon="storefront"
                tone="bg-sky-l tx-navy"
            />
        </div>
    </div>

    <section class="card-ap r-card p-3">
        <div class="pb-2">
            <h2 class="fw-bold fs-5 m-0">Tren Penjualan API</h2>
            <p class="fs-12 tx-mute m-0">Jumlah transaksi dan nominal pesanan sukses selama 7 hari terakhir.</p>
        </div>
        <x-ui.chart id="chartResellerSales" type="line" :config="$chart" height="18rem" />
    </section>

    <div class="row g-3 g-lg-4">
        <section class="col-lg-6">
            <x-ui.data-table
                id="tblTopResellers"
                title="Peringkat Reseller / H2H"
                :search="false"
                :columns="[
                    ['label' => 'Pengguna'],
                    ['label' => 'Transaksi API', 'class' => 'text-end'],
                    ['label' => 'Penjualan Sukses', 'class' => 'text-end'],
                ]"
            >
                @forelse ($topResellers as $reseller)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $reseller->name }}</div>
                            <div class="tx-mute fs-12">{{ $reseller->email }}</div>
                        </td>
                        <td class="num text-end">{{ number_format((int) $reseller->api_orders_count, 0, ',', '.') }}</td>
                        <td class="num text-end fw-semibold">Rp {{ number_format((int) $reseller->successful_amount, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3">
                            <x-ui.empty-state
                                icon="storefront"
                                title="Belum ada penjualan API"
                                description="Aktivitas reseller dan H2H akan tampil di sini."
                            />
                        </td>
                    </tr>
                @endforelse
            </x-ui.data-table>
        </section>

        <section class="col-lg-6">
            <x-ui.data-table
                id="tblRecentResellerOrders"
                title="Transaksi API Terbaru"
                :search="false"
                :columns="[
                    ['label' => 'Pesanan / Pengguna'],
                    ['label' => 'Produk'],
                    ['label' => 'Nominal', 'class' => 'text-end'],
                    ['label' => 'Status'],
                ]"
            >
                @forelse ($recentOrders as $order)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $order->order_number }}</div>
                            <div class="tx-mute fs-12">{{ $order->user?->name ?? 'Pengguna' }}</div>
                            <div class="tx-mute fs-11">{{ $order->created_at?->locale('id')->translatedFormat('d M Y, H:i') }}</div>
                        </td>
                        <td>{{ $order->product?->name ?? '-' }}</td>
                        <td class="num text-end">Rp {{ number_format((int) $order->amount, 0, ',', '.') }}</td>
                        <td><span class="pill {{ $order->status->tone() }}">{{ $order->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">
                            <x-ui.empty-state
                                icon="receipt_long"
                                title="Belum ada transaksi API"
                                description="Pesanan dari reseller dan H2H akan tampil di sini."
                            />
                        </td>
                    </tr>
                @endforelse
            </x-ui.data-table>
        </section>
    </div>
</div>
@endsection
