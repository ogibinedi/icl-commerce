<?php

namespace Database\Seeders;

use App\Enums\ProductType;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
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
        $electronics = Category::query()->where('slug', 'elektronik')->first();

        if ($tops === null || $laptops === null || $electronics === null) {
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
                    'description' => 'Kaos harian berbahan 100% katun combed 30s yang adem, menyerap keringat, dan jahitan rantai rapi untuk pemakaian sehari-hari.',
                    'specifications' => [
                        'material' => 'Cotton Combed 30s',
                    ],
                    'variants' => [
                        [
                            'sku' => 'ICL-KAO-BLK-M',
                            'price' => 89000,
                            'weight_grams' => 220,
                            'initial_stock' => 15,
                            'options' => ['color' => 'hitam', 'size' => 'm'],
                        ],
                        [
                            'sku' => 'ICL-KAO-BLK-L',
                            'price' => 91000,
                            'weight_grams' => 235,
                            'initial_stock' => 12,
                            'options' => ['color' => 'hitam', 'size' => 'l'],
                        ],
                        [
                            'sku' => 'ICL-KAO-WHT-M',
                            'price' => 92000,
                            'weight_grams' => 220,
                            'initial_stock' => 0,
                            'options' => ['color' => 'putih', 'size' => 'm'],
                        ],
                        [
                            'sku' => 'ICL-KAO-NVY-XL',
                            'price' => 95000,
                            'weight_grams' => 255,
                            'initial_stock' => 8,
                            'options' => ['color' => 'navy', 'size' => 'xl'],
                        ],
                    ],
                ],
                'rgb' => [34, 41, 47],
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
                    'variants' => [
                        [
                            'sku' => 'ICL-KMJ-WHT-L',
                            'price' => 175000,
                            'weight_grams' => 310,
                            'initial_stock' => 10,
                            'options' => ['color' => 'putih', 'size' => 'l'],
                        ],
                        [
                            'sku' => 'ICL-KMJ-NVY-M',
                            'price' => 169000,
                            'weight_grams' => 300,
                            'initial_stock' => 6,
                            'options' => ['color' => 'navy', 'size' => 'm'],
                        ],
                    ],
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
                    'description' => 'Laptop kerja tipis berbodi aluminium dengan baterai tahan hingga 10 jam dan pengisian USB-C cepat.',
                    'specifications' => [
                        'processor' => 'Intel Core i7-1360P',
                        'warranty' => 24,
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
        ];

        foreach ($samples as $sample) {
            $product = Product::query()
                ->where('store_id', $store->id)
                ->where('slug', $sample['slug'])
                ->first();

            if ($product === null) {
                $product = $catalogService->createProduct($store->id, $sample['payload'], $owner->id);
            }

            if ($product->images()->count() === 0) {
                $this->seedGeneratedWebpImage($product, $sample['rgb'], $imageProcessor);
            }
        }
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
