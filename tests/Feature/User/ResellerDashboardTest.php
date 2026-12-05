<?php

namespace Tests\Feature\User;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResellerDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('settings.reseller.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_suspended_reseller_cannot_view_the_dashboard(): void
    {
        $reseller = User::factory()->create([
            'is_reseller' => true,
            'reseller_status' => 'suspended',
        ]);

        $this->actingAs($reseller)
            ->get(route('settings.reseller.dashboard'))
            ->assertForbidden();
    }

    public function test_dashboard_only_shows_the_current_users_api_orders(): void
    {
        $reseller = User::factory()->create([
            'is_reseller' => true,
            'reseller_status' => 'active',
        ]);
        $otherReseller = User::factory()->create([
            'is_reseller' => true,
            'reseller_status' => 'active',
        ]);

        Order::factory()->for($reseller)->create([
            'order_number' => 'MY-H2H-SUCCESS',
            'source' => 'api',
            'status' => OrderStatus::Success,
            'amount' => 25_000,
        ]);
        Order::factory()->for($reseller)->create([
            'order_number' => 'MY-H2H-FAILED',
            'source' => 'api',
            'status' => OrderStatus::Failed,
            'amount' => 10_000,
        ]);
        Order::factory()->for($reseller)->create([
            'order_number' => 'MY-WEB-PURCHASE',
            'source' => 'web',
            'status' => OrderStatus::Success,
            'amount' => 80_000,
        ]);
        Order::factory()->for($otherReseller)->create([
            'order_number' => 'OTHER-H2H-SALE',
            'source' => 'api',
            'status' => OrderStatus::Success,
            'amount' => 50_000,
        ]);

        $response = $this->actingAs($reseller)
            ->get(route('settings.reseller.dashboard'))
            ->assertOk()
            ->assertViewIs('user.reseller.dashboard')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Dashboard Penjualan H2H')
            ->assertSee('MY-H2H-SUCCESS')
            ->assertSee('MY-H2H-FAILED')
            ->assertDontSee('MY-WEB-PURCHASE')
            ->assertDontSee('OTHER-H2H-SALE');

        $response->assertViewHas('stats', fn (array $stats): bool => $stats['apiOrders'] === 2
            && $stats['successfulOrders'] === 1
            && $stats['salesAmount'] === 25_000);
    }

    public function test_active_reseller_settings_link_to_the_dashboard(): void
    {
        $reseller = User::factory()->create([
            'is_reseller' => true,
            'reseller_status' => 'active',
            'reseller_since' => now(),
        ]);

        $this->actingAs($reseller)
            ->get(route('settings.reseller'))
            ->assertOk()
            ->assertSee('Dashboard Penjualan')
            ->assertSee(route('settings.reseller.dashboard'), false);
    }
}
