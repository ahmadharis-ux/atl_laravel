<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

class ResellerDashboardController extends Controller
{
    public function __invoke(): View
    {
        $periodStart = now()->subDays(29)->startOfDay();
        $periodOrders = $this->resellerApiOrders()->where('created_at', '>=', $periodStart);

        return view('admin.reseller.dashboard', [
            'stats' => [
                'apiOrders' => (clone $periodOrders)->count(),
                'successfulOrders' => (clone $periodOrders)->where('status', OrderStatus::Success)->count(),
                'salesAmount' => (int) (clone $periodOrders)->where('status', OrderStatus::Success)->sum('amount'),
                'activeResellers' => User::query()
                    ->where('is_reseller', true)
                    ->where(fn (Builder $query) => $query->whereNull('reseller_status')->orWhere('reseller_status', 'active'))
                    ->count(),
            ],
            'chart' => $this->salesChart(),
            'topResellers' => Order::query()
                ->join('users', 'users.id', '=', 'orders.user_id')
                ->where('orders.source', 'api')
                ->where('orders.created_at', '>=', $periodStart)
                ->where(fn (Builder $query) => $query
                    ->where('users.is_reseller', true)
                    ->orWhereNotNull('users.reseller_status'))
                ->select('users.id', 'users.name', 'users.email')
                ->selectRaw('COUNT(orders.id) as api_orders_count')
                ->selectRaw(
                    'SUM(CASE WHEN orders.status = ? THEN orders.amount ELSE 0 END) as successful_amount',
                    [OrderStatus::Success->value],
                )
                ->groupBy('users.id', 'users.name', 'users.email')
                ->orderByDesc('successful_amount')
                ->orderByDesc('api_orders_count')
                ->limit(10)
                ->get(),
            'recentOrders' => $this->resellerApiOrders()
                ->where('created_at', '>=', $periodStart)
                ->with(['user:id,name,email', 'product:id,name'])
                ->latest('created_at')
                ->latest('id')
                ->limit(10)
                ->get(),
        ]);
    }

    /**
     * @return Builder<Order>
     */
    private function resellerApiOrders(): Builder
    {
        return Order::query()
            ->where('source', 'api')
            ->whereHas('user', fn (Builder $query) => $query->where(
                fn (Builder $accountQuery) => $accountQuery
                    ->where('is_reseller', true)
                    ->orWhereNotNull('reseller_status')
            ));
    }

    /**
     * @return array<string, mixed>
     */
    private function salesChart(): array
    {
        $start = today()->subDays(6);
        $orders = $this->resellerApiOrders()
            ->where('created_at', '>=', $start)
            ->get(['created_at', 'amount', 'status']);

        $ordersByDate = $orders->groupBy(fn (Order $order) => $order->created_at->toDateString());
        $days = collect(range(6, 0))->map(fn (int $offset) => today()->subDays($offset));

        return [
            'data' => [
                'labels' => $days->map(fn ($day) => $day->locale('id')->translatedFormat('d M'))->all(),
                'datasets' => [
                    [
                        'label' => 'Transaksi API',
                        'data' => $days->map(fn ($day) => $ordersByDate->get($day->toDateString(), collect())->count())->all(),
                        'borderColor' => '#00696f',
                        'backgroundColor' => 'rgba(159,240,247,.35)',
                        'fill' => true,
                        'tension' => 0.35,
                        'yAxisID' => 'y',
                    ],
                    [
                        'label' => 'Penjualan sukses',
                        'data' => $days->map(fn ($day) => (int) $ordersByDate
                            ->get($day->toDateString(), collect())
                            ->where('status', OrderStatus::Success)
                            ->sum('amount'))->all(),
                        'borderColor' => '#a76b00',
                        'backgroundColor' => 'rgba(167,107,0,.15)',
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
}
