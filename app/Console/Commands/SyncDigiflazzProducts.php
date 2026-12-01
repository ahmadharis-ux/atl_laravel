<?php

namespace App\Console\Commands;

use App\Enums\ProductPaymentType;
use App\Support\Digiflazz;
use App\Support\DigiflazzException;
use App\Support\DigiflazzProductSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('digiflazz:sync-products
    {--pasca : Sinkron juga produk pascabayar}
    {--dry-run : Hanya tampilkan perbedaan, tidak mengubah database}
    {--from-file= : Pakai pricelist dari file JSON (tanpa memanggil Digiflazz)}')]
#[Description('Impor daftar harga produk dari Digiflazz ke katalog lokal')]
class SyncDigiflazzProducts extends Command
{
    public function handle(): int
    {
        $client = Digiflazz::make();
        $sync = new DigiflazzProductSync($client);
        $dry = (bool) $this->option('dry-run');
        $fromFile = $this->option('from-file');

        if ($fromFile && $this->option('pasca')) {
            $this->error('--from-file hanya untuk satu jenis (prabayar). Jangan dipakai bersama --pasca.');

            return self::FAILURE;
        }

        $types = [ProductPaymentType::Prabayar];

        if ($this->option('pasca')) {
            $types[] = ProductPaymentType::Pascabayar;
        }

        try {
            foreach ($types as $type) {
                $raw = $fromFile
                    ? $this->readFile((string) $fromFile)
                    : $this->fetchAndStore($client, $type);

                if ($raw === null) {
                    return self::FAILURE;
                }

                $this->info("Memproses {$type->value} ({$this->count($raw)} item)...");

                $r = $sync->sync($type, $dry, $raw);

                $this->table(
                    ['Diterima', 'Baru', 'Hilang dari Digiflazz', 'Aman', 'Diterapkan'],
                    [[
                        $r['received'],
                        $r['new'],
                        $r['missing'],
                        $r['safe'] ? 'ya' : 'TIDAK',
                        $r['applied'] ? 'ya' : 'tidak',
                    ]],
                );

                if (! $r['safe']) {
                    $this->error('Respons terlalu sedikit dibanding katalog lokal. Tidak ada yang diubah.');

                    return self::FAILURE;
                }

                if ($dry) {
                    $this->warn('Dry-run: database tidak diubah.');
                } else {
                    $this->info("{$type->value}: sinkron selesai. {$r['missing']} produk yang hilang dinonaktifkan.");
                }
            }
        } catch (DigiflazzException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Ambil pricelist dari Digiflazz SATU kali, lalu simpan ke file
     * supaya bisa diterapkan ulang tanpa memanggil Digiflazz lagi.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws DigiflazzException
     */
    private function fetchAndStore(Digiflazz $client, ProductPaymentType $type): array
    {
        $cmd = $type === ProductPaymentType::Prabayar ? 'prepaid' : 'pasca';
        $raw = $client->priceList($cmd);

        $path = storage_path('app/pricelist-'.$type->value.'.json');
        file_put_contents($path, json_encode($raw));
        $this->info("Pricelist disimpan ke {$path}");

        return $raw;
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function readFile(string $file): ?array
    {
        if (! is_file($file)) {
            $this->error("File tidak ditemukan: {$file}");

            return null;
        }

        $raw = json_decode((string) file_get_contents($file), true);

        if (! is_array($raw) || ! array_is_list($raw)) {
            $this->error('Isi file bukan daftar produk (JSON list).');

            return null;
        }

        return $raw;
    }

    /**
     * @param  array<int, mixed>  $raw
     */
    private function count(array $raw): int
    {
        return count($raw);
    }
}
