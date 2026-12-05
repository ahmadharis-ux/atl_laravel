<?php

namespace App\Http\Controllers\User;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ResellerDashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User
                && $user->is_reseller
                && in_array($user->reseller_status, [null, 'active'], true),
            403,
        );

        $periodStart = now()->subDays(29)->startOfDay();
        $periodOrders = $user->orders()
            ->where('source', 'api')
            ->where('created_at', '>=', $periodStart);

        return response()->view('user.reseller.dashboard', [
            'stats' => [
                'apiOrders' => (clone $periodOrders)->count(),
                'successfulOrders' => (clone $periodOrders)->where('status', OrderStatus::Success)->count(),
                'salesAmount' => (int) (clone $periodOrders)->where('status', OrderStatus::Success)->sum('amount'),
            ],
            'chart' => $this->salesChart($user),
            'recentOrders' => $user->orders()
                ->where('source', 'api')
                ->where('created_at', '>=', $periodStart)
                ->with('product:id,name')
                ->latest('created_at')
                ->latest('id')
                ->limit(10)
                ->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * @return array<string, mixed>
     */
    private function salesChart(User $user): array
    {
        $start = today()->subDays(6);
        $orders = $user->orders()
            ->where('source', 'api')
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
