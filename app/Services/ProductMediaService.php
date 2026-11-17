<?php

namespace App\Services;

use App\Jobs\ProcessProductImageJob;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\WebpImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ProductMediaService
{
    public function __construct(
        private readonly WebpImageProcessor $processor,
    ) {}

    public function upload(
        Product $product,
        UploadedFile $file,
        ?int $variantId = null,
        bool $isPrimary = false,
        int $sortOrder = 0,
    ): ProductImage {
        if ($variantId !== null && ! $product->variants()->whereKey($variantId)->exists()) {
            throw ValidationException::withMessages([
                'variant_id' => ['Varian tidak ditemukan pada produk ini.'],
            ]);
        }

        $rawBytes = $file->get();
        if (! is_string($rawBytes) || $rawBytes === '') {
            throw ValidationException::withMessages([
                'image' => ['Berkas gambar tidak dapat dibaca.'],
            ]);
        }

        try {
            $sanitizedWebp = $this->processor->sanitizeToWebp($rawBytes, 85);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'image' => [$e->getMessage()],
            ]);
        }

        $uuid = (string) Str::uuid();
        $originalPath = sprintf('products/%d/%d/%s-orig.webp', $product->store_id, $product->id, $uuid);

        $disk = Storage::disk('public');
        $disk->put($originalPath, $sanitizedWebp);

        $image = DB::transaction(function () use ($product, $variantId, $originalPath, $isPrimary, $sortOrder): ProductImage {
            $hasExistingPrimary = $product->images()->where('is_primary', true)->exists();
            $shouldBePrimary = $isPrimary || ! $hasExistingPrimary;

            if ($shouldBePrimary && $hasExistingPrimary) {
                $product->images()->where('is_primary', true)->update(['is_primary' => false]);
            }

            return ProductImage::query()->create([
                'product_id' => $product->id,
                'variant_id' => $variantId,
                'path_original' => $originalPath,
                'path_medium' => null,
                'path_thumb' => null,
                'sort_order' => $sortOrder,
                'is_primary' => $shouldBePrimary,
            ]);
        });

        ProcessProductImageJob::dispatch($image->id)->afterCommit();

        return $image->refresh();
    }

    public function deleteById(Product $product, int $imageId): void
    {
        $image = $product->images()->whereKey($imageId)->first();
        if ($image === null) {
            abort(404, 'Gambar produk tidak ditemukan.');
        }

        $this->delete($product, $image);
    }

    public function delete(Product $product, ProductImage $image): void
    {
        if ($image->product_id !== $product->id) {
            abort(404);
        }

        $paths = array_values(array_filter([
            $image->path_original,
            $image->path_medium,
            $image->path_thumb,
        ]));

        DB::transaction(function () use ($product, $image): void {
            $wasPrimary = $image->is_primary;
            $image->delete();

            if ($wasPrimary) {
                $nextPrimary = $product->images()->orderBy('sort_order')->orderBy('id')->first();
                $nextPrimary?->forceFill(['is_primary' => true])->save();
            }
        });

        Storage::disk('public')->delete($paths);
    }
}
