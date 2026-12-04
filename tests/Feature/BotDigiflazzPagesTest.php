<?php

namespace Tests\Feature;

use App\Models\BotDigiflazzConfig;
use App\Models\BotDigiflazzSyncLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BotDigiflazzPagesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = ['dashboard.view', 'products.view', 'products.update'];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $user = User::factory()->create(['is_admin' => true]);
        $user->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function config(): BotDigiflazzConfig
    {
        return BotDigiflazzConfig::create([
            'name' => 'Scraper Utama',
            'cookies_content' => 'session=abc',
            'csrf_token' => 'csrf-token',
            'xsrf_token' => 'xsrf-token',
            'is_active' => true,
            'scraper_config' => ['pattern_mode' => 'AND'],
        ]);
    }

    public function test_edit_page_renders_saved_scraper_config_as_json(): void
    {
        $config = $this->config();

        $response = $this->actingAs($this->admin())
            ->get(route('admin.bot.digiflazz.edit', $config));

        $response->assertOk()
            ->assertSee('Scraper Config (JSON)')
            ->assertSee('pattern_mode');
    }

    public function test_create_page_renders_scraper_config_field(): void
    {
        $response = $this->actingAs($this->admin())
            ->get(route('admin.bot.digiflazz.create'));

        $response->assertOk()
            ->assertSee('Scraper Config (JSON)')
            ->assertSee('description_patterns');
    }

    public function test_store_saves_scraper_config_json_as_array(): void
    {
        $this->actingAs($this->admin())->post(route('admin.bot.digiflazz.store'), [
            'name' => 'Baru',
            'cookies_content' => 'session=abc',
            'csrf_token' => 'csrf',
            'is_active' => '1',
            'scraper_config' => json_encode(['pattern_mode' => 'AND', 'prioritize_favorite' => true]),
        ])->assertRedirect(route('admin.bot.digiflazz.index'));

        $config = BotDigiflazzConfig::firstOrFail();
        $this->assertSame('AND', $config->scraper_config['pattern_mode']);
        $this->assertTrue($config->scraper_config['prioritize_favorite']);
    }

    public function test_sync_index_page_renders(): void
    {
        $config = $this->config();

        $job = BotDigiflazzSyncLog::createJob('job-123', $config->id);
        $job->addLog('info', 'Memulai scraping');

        $response = $this->actingAs($this->admin())
            ->get(route('admin.bot.digiflazz.sync.index'));

        $response->assertOk();
        $response->assertSee('job-123');
    }

    public function test_sync_show_page_renders(): void
    {
        $config = $this->config();

        $job = BotDigiflazzSyncLog::createJob('job-456', $config->id);
        $job->addLog('info', 'Memulai scraping');

        $response = $this->actingAs($this->admin())
            ->get(route('admin.bot.digiflazz.sync.show', $job));

        $response->assertOk();
        $response->assertSee('job-456');
    }

    public function test_active_config_shows_manual_product_management_link(): void
    {
        $this->config();

        $this->actingAs($this->admin())
            ->get(route('admin.bot.digiflazz.index'))
            ->assertOk()
            ->assertSee('Tambah Produk');
    }

    public function test_product_page_lists_products_available_in_digiflazz(): void
    {
        $this->config();

        Http::preventStrayRequests();
        Http::fake([
            '*buyer/product/closed' => Http::response(['data' => [
                ['id' => 501, 'category' => 'Games', 'brand' => 'Mobile Legends', 'product' => 'Diamond 100', 'code' => 'ML100'],
            ]]),
        ]);

        $response = $this->actingAs($this->admin())
            ->get(route('admin.bot.digiflazz.products.index'));

        $response->assertOk()
            ->assertSee('Diamond 100')
            ->assertSee('Mobile Legends')
            ->assertSee('Pilih Seller & Tambah');
    }

    public function test_admin_can_save_a_product_to_digiflazz_after_selecting_a_seller(): void
    {
        $this->config();

        Http::preventStrayRequests();
        Http::fake([
            '*buyer/product/closed' => Http::response(['data' => [
                ['id' => 501, 'category' => 'Games', 'brand' => 'Mobile Legends', 'product' => 'Diamond 100', 'code' => 'ML100'],
            ]]),
            '*buyer/product/seller/501' => Http::response(['data' => [
                ['id' => 72, 'seller' => 'Seller Pilihan', 'price' => 5000, 'stock' => 10],
            ]]),
            '*buyer/product' => Http::response([], 200),
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.bot.digiflazz.products.edit', 501))
            ->assertOk()
            ->assertSee('Seller Pilihan');

        $response = $this->post(route('admin.bot.digiflazz.products.store', 501), [
            'seller_id' => '72',
        ]);

        $response->assertRedirect(route('admin.bot.digiflazz.products.index'))
            ->assertSessionHas('status', 'Produk berhasil ditambahkan ke Digiflazz. Jalankan Sinkronisasi Digiflazz untuk memasukkannya ke katalog Atlantic.');

        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && str_ends_with($request->url(), '/buyer/product')
            && $request['id'] === 501
            && $request['seller_sku_id'] === 72
            && $request['price'] === 5000);
    }

    public function test_duplicate_product_error_does_not_delete_product_from_digiflazz(): void
    {
        $this->config();

        Http::preventStrayRequests();
        Http::fake([
            '*buyer/product/closed' => Http::response(['data' => [
                ['id' => 501, 'category' => 'Games', 'product' => 'Diamond 100', 'code' => 'ML100'],
            ]]),
            '*buyer/product/seller/501' => Http::response(['data' => [
                ['id' => 72, 'seller' => 'Seller Pilihan', 'price' => 5000, 'stock' => 10],
            ]]),
            '*buyer/product/delete/*' => Http::response([], 200),
            '*buyer/product' => Http::response(['message' => 'Produk dan Seller sudah ada sebelumnya'], 400),
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.bot.digiflazz.products.edit', 501))
            ->assertOk();

        $response = $this->post(route('admin.bot.digiflazz.products.store', 501), [
            'seller_id' => '72',
        ]);

        $response->assertRedirect()
            ->assertSessionHas('error', 'Digiflazz menolak perubahan: Produk dan Seller sudah ada sebelumnya');

        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/buyer/product/delete/'));
    }

    public function test_admin_cannot_save_a_seller_that_digiflazz_did_not_return(): void
    {
        $this->config();

        Http::preventStrayRequests();
        Http::fake([
            '*buyer/product/closed' => Http::response(['data' => [
                ['id' => 501, 'category' => 'Games', 'product' => 'Diamond 100', 'code' => 'ML100'],
            ]]),
            '*buyer/product/seller/501' => Http::response(['data' => [
                ['id' => 72, 'seller' => 'Seller Pilihan', 'price' => 5000, 'stock' => 10],
            ]]),
            '*buyer/product' => Http::response([], 200),
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.bot.digiflazz.products.edit', 501))
            ->assertOk();

        $response = $this->post(route('admin.bot.digiflazz.products.store', 501), [
            'seller_id' => '99',
        ]);

        $response->assertRedirect()
            ->assertSessionHasErrors([
                'seller_id' => 'Seller yang dipilih tidak ada dalam daftar Digiflazz.',
            ]);

        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST'
            && str_ends_with($request->url(), '/buyer/product'));
    }

    public function test_product_management_requires_products_update_permission(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('products.view', 'web');
        $user = User::factory()->create(['is_admin' => true]);
        $user->givePermissionTo('products.view');

        $this->actingAs($user)
            ->get(route('admin.bot.digiflazz.products.index'))
            ->assertForbidden();
    }
}
