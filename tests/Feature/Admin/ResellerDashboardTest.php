<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ResellerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $permissions = ['dashboard.view', 'resellers.view']): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::factory()->create(['is_admin' => true]);

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $user->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.resellers.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_admin_without_reseller_permission_is_forbidden(): void
    {
        $admin = $this->admin(['dashboard.view']);

        $this->actingAs($admin)
            ->get(route('admin.resellers.dashboard'))
            ->assertForbidden();
    }

    public function test_dashboard_only_summarizes_reseller_api_sales(): void
    {
        $admin = $this->admin();
        $reseller = User::factory()->create([
            'is_reseller' => true,
            'reseller_status' => 'active',
        ]);
        $regularUser = User::factory()->create(['is_reseller' => false]);

        Order::factory()->for($reseller)->create([
            'order_number' => 'API-RS-SUCCESS',
            'source' => 'api',
            'status' => OrderStatus::Success,
            'amount' => 25_000,
            'created_at' => now()->subDays(2),
        ]);
        Order::factory()->for($reseller)->create([
            'order_number' => 'API-RS-FAILED',
            'source' => 'api',
            'status' => OrderStatus::Failed,
            'amount' => 10_000,
            'created_at' => now()->subDays(1),
        ]);
        Order::factory()->for($reseller)->create([
            'order_number' => 'WEB-OWN-PURCHASE',
            'source' => 'web',
            'status' => OrderStatus::Success,
            'amount' => 100_000,
        ]);
        Order::factory()->for($regularUser)->create([
            'order_number' => 'API-NON-RESELLER',
            'source' => 'api',
            'status' => OrderStatus::Success,
            'amount' => 50_000,
        ]);
        Order::factory()->for($reseller)->create([
            'order_number' => 'API-OUTSIDE-PERIOD',
            'source' => 'api',
            'status' => OrderStatus::Success,
            'amount' => 90_000,
            'created_at' => now()->subDays(31),
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.resellers.dashboard'))
            ->assertOk()
            ->assertViewIs('admin.reseller.dashboard')
            ->assertSee('Dashboard Penjualan Reseller / H2H')
            ->assertSee('API-RS-SUCCESS')
            ->assertSee('API-RS-FAILED')
            ->assertDontSee('WEB-OWN-PURCHASE')
            ->assertDontSee('API-NON-RESELLER')
            ->assertDontSee('API-OUTSIDE-PERIOD');

        $response->assertViewHas('stats', fn (array $stats): bool => $stats['apiOrders'] === 2
            && $stats['successfulOrders'] === 1
            && $stats['salesAmount'] === 25_000
            && $stats['activeResellers'] === 1);
        $response->assertViewHas('topResellers', fn ($topResellers): bool => $topResellers->count() === 1
            && (int) $topResellers->first()->id === (int) $reseller->getKey()
            && (int) $topResellers->first()->api_orders_count === 2
            && (int) $topResellers->first()->successful_amount === 25_000);
    }
}
