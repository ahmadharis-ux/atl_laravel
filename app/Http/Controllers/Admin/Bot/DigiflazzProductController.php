<?php

namespace App\Http\Controllers\Admin\Bot;

use App\Http\Controllers\Admin\Concerns\HasPerPage;
use App\Http\Controllers\Controller;
use App\Models\BotDigiflazzConfig;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class DigiflazzProductController extends Controller
{
    use HasPerPage;

    public function index(Request $request): View|RedirectResponse
    {
        $config = $this->activeConfig();

        if ($config === null) {
            return redirect()
                ->route('admin.bot.digiflazz.index')
                ->with('error', 'Aktifkan konfigurasi Digiflazz sebelum mengelola produk.');
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $availableProducts = collect($config->getClient()->scrapeProducts())
                ->filter(fn ($product): bool => is_array($product) && filled($product['id'] ?? null))
                ->values();
        } catch (\InvalidArgumentException|\RuntimeException $exception) {
            Log::warning('Failed to load closed Digiflazz products for manual management.', [
                'config_id' => $config->getKey(),
                'error' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('admin.bot.digiflazz.index')
                ->with('error', 'Daftar produk Digiflazz gagal dimuat. Periksa konfigurasi dan coba lagi.');
        }

        $categories = $availableProducts
            ->pluck('category')
            ->filter(fn ($category): bool => is_string($category) && trim($category) !== '')
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $category): array => [$category => $category])
            ->all();

        $search = trim((string) ($filters['q'] ?? ''));
        $selectedCategory = (string) ($filters['category'] ?? '');
        $filteredProducts = $availableProducts
            ->filter(function (array $product) use ($search, $selectedCategory): bool {
                if ($selectedCategory !== '' && (string) ($product['category'] ?? '') !== $selectedCategory) {
                    return false;
                }

                if ($search === '') {
                    return true;
                }

                $searchable = implode(' ', array_filter([
                    $product['product'] ?? null,
                    $product['code'] ?? null,
                    $product['brand'] ?? null,
                    $product['category'] ?? null,
                ], 'is_scalar'));

                return str_contains(mb_strtolower($searchable), mb_strtolower($search));
            })
            ->values();

        $perPage = $this->perPage($request, 50);
        $page = max(1, LengthAwarePaginator::resolveCurrentPage());
        $products = new LengthAwarePaginator(
            $filteredProducts->forPage($page, $perPage)->values(),
            $filteredProducts->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('admin.bot.digiflazz.products.index', [
            'products' => $products,
            'categories' => $categories,
            'search' => $search,
            'selectedCategory' => $selectedCategory,
        ]);
    }

    public function edit(string $productId): View|RedirectResponse
    {
        $config = $this->activeConfig();

        if ($config === null) {
            return redirect()
                ->route('admin.bot.digiflazz.index')
                ->with('error', 'Aktifkan konfigurasi Digiflazz sebelum mengelola produk.');
        }

        try {
            $client = $config->getClient();
            $product = collect($client->scrapeProducts())
                ->first(fn ($item): bool => is_array($item) && (string) ($item['id'] ?? '') === $productId);
        } catch (\InvalidArgumentException|\RuntimeException $exception) {
            Log::warning('Failed to load Digiflazz product for manual management.', [
                'config_id' => $config->getKey(),
                'product_id' => $productId,
                'error' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('admin.bot.digiflazz.products.index')
                ->with('error', 'Produk Digiflazz gagal dimuat. Periksa konfigurasi dan coba lagi.');
        }

        if (! is_array($product)) {
            return redirect()
                ->route('admin.bot.digiflazz.products.index')
                ->with('error', 'Produk tersebut sudah tidak tersedia di daftar produk Digiflazz.');
        }

        $sellerResponse = $client->fetchSellers($productId);

        if (! $sellerResponse['success']) {
            Log::warning('Failed to load Digiflazz sellers for manual product management.', [
                'config_id' => $config->getKey(),
                'product_id' => $productId,
                'http_code' => $sellerResponse['http_code'],
            ]);

            return redirect()
                ->route('admin.bot.digiflazz.products.index')
                ->with('error', 'Daftar seller gagal dimuat. Coba buka produk ini lagi.');
        }

        $sellers = array_values(array_filter(
            $sellerResponse['sellers'],
            fn ($seller): bool => is_array($seller) && filled($seller['id'] ?? null)
        ));

        session()->put($this->manualProductSessionKey($config->getKey(), $productId), [
            'loaded_at' => now()->timestamp,
            'product' => $product,
            'sellers' => $sellers,
        ]);

        return view('admin.bot.digiflazz.products.edit', [
            'product' => $product,
            'sellers' => $sellers,
        ]);
    }

    public function store(Request $request, string $productId): RedirectResponse
    {
        $validated = $request->validate([
            'seller_id' => ['required', 'string', 'max:255', 'regex:/\A[a-zA-Z0-9_-]+\z/'],
        ]);

        $config = $this->activeConfig();

        if ($config === null) {
            return redirect()
                ->route('admin.bot.digiflazz.index')
                ->with('error', 'Aktifkan konfigurasi Digiflazz sebelum mengelola produk.');
        }

        $sessionKey = $this->manualProductSessionKey($config->getKey(), $productId);
        $selection = session()->get($sessionKey);

        if (! is_array($selection)
            || ! is_numeric($selection['loaded_at'] ?? null)
            || (int) $selection['loaded_at'] < now()->subMinutes(10)->timestamp
            || ! is_array($selection['product'] ?? null)
            || ! is_array($selection['sellers'] ?? null)) {
            return redirect()
                ->route('admin.bot.digiflazz.products.index')
                ->with('error', 'Pilihan produk atau seller sudah kedaluwarsa. Buka ulang produk tersebut.');
        }

        $seller = collect($selection['sellers'])
            ->first(fn ($item): bool => is_array($item) && (string) ($item['id'] ?? '') === $validated['seller_id']);

        if (! is_array($seller)) {
            return back()
                ->withInput()
                ->withErrors(['seller_id' => 'Seller yang dipilih tidak ada dalam daftar Digiflazz.']);
        }

        try {
            $result = $config->getClient()->updateProduct(
                $selection['product'],
                $seller,
                deleteDuplicateOnConflict: false,
            );
        } catch (\InvalidArgumentException $exception) {
            Log::warning('Invalid active Digiflazz configuration during manual product update.', [
                'config_id' => $config->getKey(),
                'product_id' => $productId,
                'error' => $exception->getMessage(),
            ]);

            return back()->with('error', 'Konfigurasi Digiflazz tidak lengkap. Periksa token dan cookies sebelum mencoba lagi.');
        }

        if ($result['status'] !== 'updated') {
            $providerMessage = data_get($result['response'], 'message');
            $message = is_string($providerMessage) && $providerMessage !== ''
                ? 'Digiflazz menolak perubahan: '.$providerMessage
                : 'Produk gagal disimpan ke Digiflazz (HTTP '.$result['http_code'].').';

            Log::warning('Manual Digiflazz product update failed.', [
                'config_id' => $config->getKey(),
                'product_id' => $productId,
                'seller_id' => $validated['seller_id'],
                'status' => $result['status'],
                'http_code' => $result['http_code'],
            ]);

            return back()->with('error', $message);
        }

        session()->forget($sessionKey);

        Log::info('Digiflazz product added from admin panel.', [
            'config_id' => $config->getKey(),
            'product_id' => $productId,
            'seller_id' => $validated['seller_id'],
        ]);

        return redirect()
            ->route('admin.bot.digiflazz.products.index')
            ->with('status', 'Produk berhasil ditambahkan ke Digiflazz. Jalankan Sinkronisasi Digiflazz untuk memasukkannya ke katalog Atlantic.');
    }

    private function activeConfig(): ?BotDigiflazzConfig
    {
        return BotDigiflazzConfig::query()->where('is_active', true)->first();
    }

    private function manualProductSessionKey(int $configId, string $productId): string
    {
        return 'bot-digiflazz.manual-product.'.$configId.'.'.$productId;
    }
}
