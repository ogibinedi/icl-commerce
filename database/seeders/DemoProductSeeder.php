<?php

namespace Database\Seeders;

use App\Enums\ProductType;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\CatalogService;
use App\Support\WebpImageProcessor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class DemoProductSeeder extends Seeder
{
    public function run(CatalogService $catalogService, WebpImageProcessor $imageProcessor): void
    {
        $store = Store::query()->where('slug', 'toko-utama')->first();
        $owner = User::query()->where('email', 'owner@icl-commerce.local')->first();

        if ($store === null || $owner === null) {
            return;
        }

        $tops = Category::query()->where('slug', 'kaos-atasan')->first();
        $laptops = Category::query()->where('slug', 'laptop-komputer')->first();
        $pcParts = Category::query()->where('slug', 'komponen-pc')->first();
        $electronics = Category::query()->where('slug', 'elektronik')->first();

        if ($tops === null || $laptops === null || $electronics === null || $pcParts === null) {
            return;
        }

        $samples = [
            [
                'slug' => 'kaos-polos-cotton-30s',
                'payload' => [
                    'category_id' => $tops->id,
                    'product_type' => ProductType::PHYSICAL->value,
                    'name' => 'Kaos Polos Premium Cotton Combed 30s',
                    'slug' => 'kaos-polos-cotton-30s',
                    'description' => 'Kaos harian bahan cotton combed 30s yang adem, jahitan rantai rapi, tersedia berbagai warna dan ukuran.',
                    'specifications' => [
                        'material' => 'Cotton Combed 30s',
                    ],
                    'variants' => $this->buildFashionMatrix('ICL-KAO', [
                        ['code' => 'hitam', 'sku' => 'BLK', 'price_delta' => 0],
                        ['code' => 'putih', 'sku' => 'WHT', 'price_delta' => 1000],
                        ['code' => 'navy', 'sku' => 'NVY', 'price_delta' => 2000],
                    ], [
                        ['code' => 'm', 'sku' => 'M', 'price' => 89000, 'weight' => 220, 'stock' => 15],
                        ['code' => 'l', 'sku' => 'L', 'price' => 91000, 'weight' => 235, 'stock' => 12],
                        ['code' => 'xl', 'sku' => 'XL', 'price' => 95000, 'weight' => 255, 'stock' => 8],
                    ], ['ICL-KAO-WHT-M' => 0]),
                ],
                'rgb' => [20, 90, 100],
            ],
            [
                'slug' => 'kemeja-lengan-pendek-oxford',
                'payload' => [
                    'category_id' => $tops->id,
                    'product_type' => ProductType::PHYSICAL->value,
                    'name' => 'Kemeja Oxford Harian Regular Fit',
                    'slug' => 'kemeja-lengan-pendek-oxford',
                    'description' => 'Kemeja kain oxford ringan dengan potongan regular yang rapi untuk kerja maupun acara santai.',
                    'specifications' => [
                        'material' => 'Katun Oxford',
                    ],
                    'variants' => $this->buildFashionMatrix('ICL-KMJ', [
                        ['code' => 'putih', 'sku' => 'WHT', 'price_delta' => 0],
                        ['code' => 'navy', 'sku' => 'NVY', 'price_delta' => 0],
                    ], [
                        ['code' => 'm', 'sku' => 'M', 'price' => 169000, 'weight' => 300, 'stock' => 6],
                        ['code' => 'l', 'sku' => 'L', 'price' => 175000, 'weight' => 310, 'stock' => 10],
                    ]),
                ],
                'rgb' => [26, 67, 115],
            ],
            [
                'slug' => 'ultrabook-pro-14',
                'payload' => [
                    'category_id' => $laptops->id,
                    'product_type' => ProductType::PHYSICAL->value,
                    'name' => 'Ultrabook Pro 14 Layar IPS FHD',
                    'slug' => 'ultrabook-pro-14',
                    'description' => 'Laptop kerja tipis berbodi aluminium dengan pilihan RAM dan penyimpanan fleksibel sesuai kebutuhan.',
                    'specifications' => [
                        'processor' => 'Intel Core i7-1360P',
                        'warranty' => 24,
                        'condition' => 'baru',
                    ],
                    'variants' => [
                        [
                            'sku' => 'ICL-LPT-16-512',
                            'price' => 12499000,
                            'weight_grams' => 1350,
                            'length_cm' => 38,
                            'width_cm' => 26,
                            'height_cm' => 10,
                            'initial_stock' => 5,
                            'options' => ['ram' => '16gb', 'storage' => '512gb-ssd', 'color' => 'hitam'],
                        ],
                        [
                            'sku' => 'ICL-LPT-16-1TB',
                            'price' => 13799000,
                            'weight_grams' => 1360,
                            'length_cm' => 38,
                            'width_cm' => 26,
                            'height_cm' => 10,
                            'initial_stock' => 4,
                            'options' => ['ram' => '16gb', 'storage' => '1tb-ssd', 'color' => 'hitam'],
                        ],
                        [
                            'sku' => 'ICL-LPT-32-512',
                            'price' => 14699000,
                            'weight_grams' => 1370,
                            'length_cm' => 38,
                            'width_cm' => 26,
                            'height_cm' => 10,
                            'initial_stock' => 3,
                            'options' => ['ram' => '32gb', 'storage' => '512gb-ssd', 'color' => 'hitam'],
                        ],
                        [
                            'sku' => 'ICL-LPT-32-1TB',
                            'price' => 15999000,
                            'weight_grams' => 1380,
                            'length_cm' => 38,
                            'width_cm' => 26,
                            'height_cm' => 10,
                            'initial_stock' => 2,
                            'options' => ['ram' => '32gb', 'storage' => '1tb-ssd', 'color' => 'hitam'],
                        ],
                    ],
                    'addon_groups' => [
                        [
                            'name' => 'Aksesoris & Perlindungan Tambahan (Opsional)',
                            'is_required' => false,
                            'selection_mode' => 'multiple',
                            'options' => [
                                [
                                    'label' => 'Tas Sleeve Laptop 14 Inch Anti Air',
                                    'condition_label' => 'Baru',
                                    'price' => 175000,
                                    'weight_grams' => 350,
                                ],
                                [
                                    'label' => 'Perpanjangan Garansi Toko +12 Bulan',
                                    'condition_label' => 'Baru',
                                    'price' => 350000,
                                    'weight_grams' => 0,
                                ],
                            ],
                        ],
                    ],
                ],
                'rgb' => [54, 63, 74],
            ],
            [
                'slug' => 'mouse-wireless-silent-pro',
                'payload' => [
                    'category_id' => $electronics->id,
                    'product_type' => ProductType::PHYSICAL->value,
                    'name' => 'Mouse Wireless Silent Ergonomis 2.4GHz',
                    'slug' => 'mouse-wireless-silent-pro',
                    'description' => 'Mouse nirkabel klik senyap dengan sensor optik 1600 DPI dan receiver USB ringkas.',
                    'variants' => [
                        [
                            'sku' => 'ICL-MSE-01',
                            'price' => 249000,
                            'weight_grams' => 150,
                            'initial_stock' => 20,
                        ],
                    ],
                ],
                'rgb' => [15, 76, 129],
            ],
            [
                'slug' => 'ram-ddr4-3200-sodimm',
                'payload' => [
                    'category_id' => $pcParts->id,
                    'product_type' => ProductType::PHYSICAL->value,
                    'name' => 'RAM DDR4 3200MHz Laptop & Mini PC (Cabutan / Baru)',
                    'slug' => 'ram-ddr4-3200-sodimm',
                    'description' => 'Keping memori RAM berdiri sendiri untuk upgrade laptop atau PC barebone. Tested lolos MemTest.',
                    'specifications' => [
                        'condition' => 'cabutan',
                        'warranty' => 6,
                    ],
                    'variants' => [
                        [
                            'sku' => 'RAM-DDR4-8GB',
                            'price' => 240000,
                            'weight_grams' => 45,
                            'initial_stock' => 10,
                            'options' => ['ram' => '8gb'],
                        ],
                        [
                            'sku' => 'RAM-DDR4-16GB',
                            'price' => 450000,
                            'weight_grams' => 45,
                            'initial_stock' => 8,
                            'options' => ['ram' => '16gb'],
                        ],
                        [
                            'sku' => 'RAM-DDR4-32GB',
                            'price' => 920000,
                            'weight_grams' => 50,
                            'initial_stock' => 4,
                            'options' => ['ram' => '32gb'],
                        ],
                    ],
                ],
                'rgb' => [25, 110, 82],
            ],
            [
                'slug' => 'storage-hdd-ssd-internal',
                'payload' => [
                    'category_id' => $pcParts->id,
                    'product_type' => ProductType::PHYSICAL->value,
                    'name' => 'Internal Storage SSD NVMe & HDD SATA (Satuan)',
                    'slug' => 'storage-hdd-ssd-internal',
                    'description' => 'Drive penyimpanan internal berdiri sendiri (health 98-100%), tersedia varian SSD NVMe dan HDD SATA.',
                    'specifications' => [
                        'condition' => 'bekas',
                        'warranty' => 6,
                    ],
                    'variants' => [
                        [
                            'sku' => 'STR-512SSD',
                            'price' => 520000,
                            'weight_grams' => 60,
                            'initial_stock' => 9,
                            'options' => ['storage' => '512gb-ssd'],
                        ],
                        [
                            'sku' => 'STR-1TBHDD',
                            'price' => 390000,
                            'weight_grams' => 120,
                            'initial_stock' => 6,
                            'options' => ['storage' => '1tb-hdd'],
                        ],
                        [
                            'sku' => 'STR-1TBSSD',
                            'price' => 1050000,
                            'weight_grams' => 60,
                            'initial_stock' => 5,
                            'options' => ['storage' => '1tb-ssd'],
                        ],
                    ],
                ],
                'rgb' => [72, 84, 96],
            ],
            [
                'slug' => 'monitor-ips-24-fhd',
                'payload' => [
                    'category_id' => $pcParts->id,
                    'product_type' => ProductType::PHYSICAL->value,
                    'name' => 'Monitor IPS 24 Inch Full HD 75Hz (Bekas Mulus)',
                    'slug' => 'monitor-ips-24-fhd',
                    'description' => 'Monitor LED IPS 24 inci tanpa dead pixel, input HDMI dan VGA, cocok untuk kerja kantor atau pasangan PC barebone.',
                    'specifications' => [
                        'condition' => 'bekas',
                        'warranty' => 3,
                    ],
                    'variants' => [
                        [
                            'sku' => 'MON-24-FHD',
                            'price' => 1150000,
                            'weight_grams' => 4200,
                            'length_cm' => 60,
                            'width_cm' => 42,
                            'height_cm' => 16,
                            'initial_stock' => 4,
                        ],
                    ],
                ],
                'rgb' => [44, 62, 80],
            ],
        ];

        foreach ($samples as $sample) {
            $product = $this->upsertSampleProduct($store->id, $sample['slug'], $sample['payload'], $owner->id, $catalogService);
            if ($product->images()->count() === 0) {
                $this->seedGeneratedWebpImage($product, $sample['rgb'], $imageProcessor);
            }
        }

        // Modular Barebone PC linking standalone RAM, Storage, and Monitor SKU stocks.
        $variantIds = ProductVariant::query()
            ->where('store_id', $store->id)
            ->whereIn('sku', ['RAM-DDR4-8GB', 'RAM-DDR4-16GB', 'RAM-DDR4-32GB', 'STR-512SSD', 'STR-1TBHDD', 'STR-1TBSSD', 'MON-24-FHD'])
            ->pluck('id', 'sku');

        $barebonePayload = [
            'category_id' => $pcParts->id,
            'product_type' => ProductType::PHYSICAL->value,
            'name' => 'PC Barebone Intel Core i5 (Kosongan / Custom Rakit)',
            'slug' => 'pc-barebone-workstation-i5',
            'description' => 'Unit PC barebone (casing, motherboard, prosesor Core i5, PSU). Bisa dibeli kosongan tanpa RAM/storage atau dikustom terpisah sesuai kebutuhan.',
            'specifications' => [
                'condition' => 'bekas',
                'warranty' => 6,
            ],
            'variants' => [
                [
                    'sku' => 'PC-BB-I5',
                    'price' => 4250000,
                    'weight_grams' => 4800,
                    'length_cm' => 44,
                    'width_cm' => 24,
                    'height_cm' => 42,
                    'initial_stock' => 5,
                ],
            ],
            'addon_groups' => [
                [
                    'name' => 'Pilih RAM (Berdiri Sendiri / Opsional)',
                    'is_required' => false,
                    'selection_mode' => 'single',
                    'options' => [
                        [
                            'label' => 'RAM 8GB DDR4 3200MHz',
                            'condition_label' => 'Cabutan',
                            'price' => 240000,
                            'weight_grams' => 45,
                            'linked_variant_id' => $variantIds->get('RAM-DDR4-8GB'),
                        ],
                        [
                            'label' => 'RAM 16GB DDR4 3200MHz',
                            'condition_label' => 'Cabutan',
                            'price' => 450000,
                            'weight_grams' => 45,
                            'linked_variant_id' => $variantIds->get('RAM-DDR4-16GB'),
                        ],
                        [
                            'label' => 'RAM 32GB DDR4 3200MHz',
                            'condition_label' => 'Cabutan',
                            'price' => 920000,
                            'weight_grams' => 50,
                            'linked_variant_id' => $variantIds->get('RAM-DDR4-32GB'),
                        ],
                    ],
                ],
                [
                    'name' => 'Pilih Internal Storage (Berdiri Sendiri / Opsional)',
                    'is_required' => false,
                    'selection_mode' => 'single',
                    'options' => [
                        [
                            'label' => 'HDD SATA 1TB',
                            'condition_label' => 'Bekas',
                            'price' => 390000,
                            'weight_grams' => 120,
                            'linked_variant_id' => $variantIds->get('STR-1TBHDD'),
                        ],
                        [
                            'label' => 'SSD NVMe 512GB',
                            'condition_label' => 'Bekas',
                            'price' => 520000,
                            'weight_grams' => 60,
                            'linked_variant_id' => $variantIds->get('STR-512SSD'),
                        ],
                        [
                            'label' => 'SSD NVMe 1TB',
                            'condition_label' => 'Bekas',
                            'price' => 1050000,
                            'weight_grams' => 60,
                            'linked_variant_id' => $variantIds->get('STR-1TBSSD'),
                        ],
                    ],
                ],
                [
                    'name' => 'Monitor & Jasa Perakitan (Opsional)',
                    'is_required' => false,
                    'selection_mode' => 'multiple',
                    'options' => [
                        [
                            'label' => 'Monitor IPS 24 Inch Full HD',
                            'condition_label' => 'Bekas',
                            'price' => 1150000,
                            'weight_grams' => 4200,
                            'linked_variant_id' => $variantIds->get('MON-24-FHD'),
                        ],
                        [
                            'label' => 'Jasa Rakit, Thermal Paste & Stress Test',
                            'condition_label' => 'Baru',
                            'price' => 100000,
                            'weight_grams' => 0,
                        ],
                    ],
                ],
            ],
        ];

        $barebone = $this->upsertSampleProduct($store->id, 'pc-barebone-workstation-i5', $barebonePayload, $owner->id, $catalogService);
        if ($barebone->images()->count() === 0) {
            $this->seedGeneratedWebpImage($barebone, [30, 58, 95], $imageProcessor);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upsertSampleProduct(
        int $storeId,
        string $slug,
        array $payload,
        int $ownerId,
        CatalogService $catalogService,
    ): Product {
        $product = Product::query()
            ->where('store_id', $storeId)
            ->where('slug', $slug)
            ->first();

        if ($product !== null) {
            return $product;
        }

        return $catalogService->createProduct($storeId, $payload, $ownerId);
    }

    /**
     * @param  list<array{code: string, sku: string, price_delta: int}>  $colors
     * @param  list<array{code: string, sku: string, price: int, weight: int, stock: int}>  $sizes
     * @param  array<string, int>  $stockOverrides
     * @return list<array<string, mixed>>
     */
    private function buildFashionMatrix(string $prefix, array $colors, array $sizes, array $stockOverrides = []): array
    {
        $rows = [];
        foreach ($colors as $color) {
            foreach ($sizes as $size) {
                $sku = sprintf('%s-%s-%s', $prefix, $color['sku'], $size['sku']);
                $rows[] = [
                    'sku' => $sku,
                    'price' => $size['price'] + $color['price_delta'],
                    'weight_grams' => $size['weight'],
                    'initial_stock' => $stockOverrides[$sku] ?? $size['stock'],
                    'options' => [
                        'color' => $color['code'],
                        'size' => $size['code'],
                    ],
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private function seedGeneratedWebpImage(Product $product, array $rgb, WebpImageProcessor $processor): void
    {
        $canvas = imagecreatetruecolor(800, 800);
        if ($canvas === false) {
            return;
        }

        $bg = imagecolorallocate($canvas, $rgb[0], $rgb[1], $rgb[2]);
        $accent = imagecolorallocate($canvas, min(255, $rgb[0] + 45), min(255, $rgb[1] + 45), min(255, $rgb[2] + 45));
        $frame = imagecolorallocate($canvas, 240, 242, 245);

        if ($bg !== false) {
            imagefilledrectangle($canvas, 0, 0, 799, 799, $bg);
        }
        if ($accent !== false) {
            imagefilledrectangle($canvas, 140, 140, 660, 660, $accent);
        }
        if ($frame !== false) {
            imagerectangle($canvas, 140, 140, 660, 660, $frame);
        }

        ob_start();
        imagepng($canvas);
        $pngBytes = (string) ob_get_clean();

        $origBytes = $processor->sanitizeToWebp($pngBytes, 85);
        $mediumBytes = $processor->resizeToWebp($origBytes, 800, 82);
        $thumbBytes = $processor->resizeToWebp($origBytes, 300, 80);

        $base = sprintf('products/%d/%d/seed-%s', $product->store_id, $product->id, $product->slug);
        $origPath = $base.'-orig.webp';
        $mediumPath = $base.'-medium.webp';
        $thumbPath = $base.'-thumb.webp';

        $disk = Storage::disk('public');
        $disk->put($origPath, $origBytes);
        $disk->put($mediumPath, $mediumBytes);
        $disk->put($thumbPath, $thumbBytes);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'variant_id' => null,
            'path_original' => $origPath,
            'path_medium' => $mediumPath,
            'path_thumb' => $thumbPath,
            'sort_order' => 0,
            'is_primary' => true,
        ]);
    }
}
