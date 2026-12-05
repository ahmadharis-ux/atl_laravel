<?php

namespace App\Http\Controllers\User;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Services\MidtransService;
use App\Support\OrderFulfillment;
use App\Support\OrderPaymentSettler;
use App\Support\TransactionLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = $request->query('tab') === 'h2h' ? 'h2h' : 'all';

        $query = $user->orders()
            ->with(['product.brand', 'product.category'])
            ->when($tab === 'h2h', fn ($builder) => $builder->where('source', 'api'))
            ->latest('id');

        $orders = $query->paginate(10)->withQueryString();

        $h2hCount = $tab === 'h2h'
            ? $orders->total()
            : $user->orders()->where('source', 'api')->count();

        return view('user.orders.index', [
            'orders' => $orders,
            'tab' => $tab,
            'showH2hTab' => $user->is_reseller || $h2hCount > 0,
            'h2hStats' => $tab === 'h2h' ? $this->h2hStats($user) : [],
            'h2hChart' => $tab === 'h2h' ? $this->h2hChart($user) : null,
        ]);
    }

    /**
     * Ringkasan pembelian lewat H2H/API reseller untuk halaman laporan user.
     *
     * @return array<int, array{label: string, value: string, icon: string, tone: string}>
     */
    private function h2hStats(User $user): array
    {
        $query = fn () => $user->orders()->where('source', 'api');

        $total = $query()->count();
        $amount = (int) $query()->sum('amount');
        $success = $query()->where('status', OrderStatus::Success)->count();
        $open = $query()->whereIn('status', [OrderStatus::Pending, OrderStatus::Processing])->count();

        return [
            ['label' => 'Total Transaksi H2H', 'value' => number_format($total, 0, ',', '.'), 'icon' => 'receipt_long', 'tone' => 'bg-gold tx-gold'],
            ['label' => 'Total Nominal', 'value' => 'Rp '.number_format($amount, 0, ',', '.'), 'icon' => 'payments', 'tone' => 'bg-tealc-m tx-tealt'],
            ['label' => 'Berhasil', 'value' => number_format($success, 0, ',', '.'), 'icon' => 'check_circle', 'tone' => 'bg-mint-l tx-mintt'],
            ['label' => 'Diproses', 'value' => number_format($open, 0, ',', '.'), 'icon' => 'pending_actions', 'tone' => 'bg-sky-l tx-navy'],
        ];
    }

    /**
     * Grafik pembelian H2H 14 hari terakhir.
     *
     * @return array<string, mixed>
     */
    private function h2hChart(User $user): array
    {
        $start = today()->subDays(13);

        $orders = $user->orders()
            ->where('source', 'api')
            ->where('created_at', '>=', $start)
            ->get(['created_at', 'amount', 'status']);

        $dayKey = fn (Order $order): string => $order->created_at->toDateString();
        $counts = $orders->groupBy($dayKey)->map->count();
        $amounts = $orders->groupBy($dayKey)->map(fn ($group) => (int) $group->sum('amount'));

        $days = collect(range(13, 0))->map(fn (int $i) => today()->subDays($i));

        return [
            'data' => [
                'labels' => $days->map(fn ($day) => $day->locale('id')->translatedFormat('d M'))->all(),
                'datasets' => [
                    [
                        'label' => 'Transaksi H2H',
                        'data' => $days->map(fn ($day) => $counts[$day->toDateString()] ?? 0)->all(),
                        'borderColor' => '#a76b00',
                        'backgroundColor' => 'rgba(167,107,0,.12)',
                        'fill' => true,
                        'tension' => 0.35,
                        'yAxisID' => 'y',
                    ],
                    [
                        'label' => 'Nominal',
                        'data' => $days->map(fn ($day) => $amounts[$day->toDateString()] ?? 0)->all(),
                        'borderColor' => '#00696f',
                        'fill' => false,
                        'tension' => 0.35,
                        'yAxisID' => 'y1',
                    ],
                ],
            ],
            'options' => [
                'plugins' => ['legend' => ['display' => true]],
                'scales' => [
                    'y' => ['beginAtZero' => true, 'position' => 'left', 'ticks' => ['precision' => 0]],
                    'y1' => ['beginAtZero' => true, 'position' => 'right', 'grid' => ['drawOnChartArea' => false]],
                ],
            ],
        ];
    }

    public function show(Request $request, Order $order): View|JsonResponse
    {
        abort_unless($order->user_id === $request->user()->getKey(), 404);

        if ($request->ajax()) {
            return response()->json([
                'active' => in_array($order->status, [OrderStatus::Pending, OrderStatus::Processing], true),
                'status' => $order->status->value,
            ]);
        }

        return view('user.orders.show', [
            'order' => $order->load(['product.brand', 'product.category', 'pointTransactions']),
        ]);
    }

    /**
     * Tampilan invoice siap cetak untuk pesanan milik pengguna.
     */
    public function invoice(Request $request, Order $order): View
    {
        abort_unless($order->user_id === $request->user()->getKey(), 404);

        return view('orders.invoice', [
            'order' => $order->load(['user', 'product.brand', 'product.category']),
            'backUrl' => route('orders.show', $order),
            'pdfUrl' => route('orders.invoice.pdf', $order),
        ]);
    }

    /**
     * Unduh invoice sebagai berkas PDF.
     */
    public function invoicePdf(Request $request, Order $order): Response
    {
        abort_unless($order->user_id === $request->user()->getKey(), 404);

        $order->load(['user', 'product.brand', 'product.category']);

        return Pdf::loadView('orders.invoice-pdf', ['order' => $order])
            ->setPaper('a4')
            ->download('invoice-'.$order->order_number.'.pdf');
    }

    /**
     * Simulasi konfirmasi pembayaran untuk metode non-saldo (belum ada
     * payment gateway). Menandai pesanan pending menjadi sukses.
     */
    public function pay(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->getKey(), 404);

        if ($order->status !== OrderStatus::Pending) {
            return redirect()->route('orders.show', $order);
        }

        if ($order->isExpired()) {
            OrderFulfillment::expire($order);

            return redirect()
                ->route('orders.show', $order)
                ->with('status', 'Kode pembayaran sudah kedaluwarsa. Silakan buat pesanan baru.');
        }

        try {
            OrderPaymentSettler::settle($order, $request->user());
        } catch (Throwable $e) {
            TransactionLogger::error('order.failed', 'Konfirmasi pembayaran gagal.', $e, [
                'order_number' => $order->order_number,
            ], $order, $request->user());

            throw $e;
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('status', 'Pembayaran pesanan '.$order->order_number.' berhasil dikonfirmasi.');
    }

    /**
     * Tarik status pembayaran QRIS terkini dari Midtrans. Dipakai tombol
     * "Cek Status" saat webhook belum/terlambat menjangkau server.
     */
    public function sync(Request $request, Order $order, MidtransService $midtrans): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->getKey(), 404);

        if ($order->payment_method !== PaymentMethod::Qris) {
            return redirect()->route('orders.show', $order);
        }

        try {
            $status = $midtrans->syncOrderStatus($order);
        } catch (Throwable $e) {
            TransactionLogger::error('order.failed', 'Sinkronisasi status Midtrans gagal.', $e, [
                'order_number' => $order->order_number,
            ], $order, $request->user());

            return redirect()
                ->route('orders.show', $order)
                ->with('error', 'Belum berhasil mengambil status dari Midtrans. Coba cek kembali beberapa saat lagi.');
        }

        $message = match ($status) {
            null => 'Belum berhasil mengambil status dari Midtrans. Coba cek kembali beberapa saat lagi.',
            'settlement', 'capture' => 'Pembayaran '.$order->order_number.' terverifikasi. Pesanan sedang diproses.',
            'expire' => 'Kode QRIS pesanan '.$order->order_number.' sudah kedaluwarsa.',
            'deny', 'cancel', 'failure' => 'Pembayaran pesanan '.$order->order_number.' ditolak atau dibatalkan.',
            default => 'Status pembayaran '.$order->order_number.': '.$status.'.',
        };

        $redirect = redirect()->route('orders.show', $order);

        return $status === null
            ? $redirect->with('error', $message)
            : $redirect->with('status', $message);
    }

    /**
     * Unduh gambar QRIS pesanan sebagai berkas agar dapat disimpan pengguna.
     */
    public function downloadQris(Request $request, Order $order, MidtransService $midtrans): Response
    {
        abort_unless($order->user_id === $request->user()->getKey(), 404);

        $url = data_get($order->metadata, 'midtrans.qr_url');
        $image = $midtrans->fetchQrImage(is_string($url) ? $url : null);

        abort_if($image === null, 404, 'Gambar QRIS tidak tersedia.');

        return response($image, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="qris-'.$order->order_number.'.png"',
        ]);
    }
}
