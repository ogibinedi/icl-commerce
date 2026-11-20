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

        try {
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
        } catch (\Throwable $e) {
            $disk->delete($originalPath);

            throw $e;
        }

        ProcessProductImageJob::dispatch($image->id, $originalPath)->afterCommit();

        return $image->refresh();
    }

    /**
     * Replace an existing image file (deleting old WebP files permanently) and/or update its metadata.
     *
     * @param  array{variant_id?: ?int, is_primary?: bool, sort_order?: int}  $metadata
     */
    public function replace(
        Product $product,
        int $imageId,
        ?UploadedFile $file = null,
        array $metadata = [],
    ): ProductImage {
        if (array_key_exists('variant_id', $metadata) && $metadata['variant_id'] !== null) {
            $variantExists = $product->variants()->whereKey((int) $metadata['variant_id'])->exists();
            if (! $variantExists) {
                throw ValidationException::withMessages([
                    'variant_id' => ['Varian tidak ditemukan pada produk ini.'],
                ]);
            }
        }

        $disk = Storage::disk('public');
        $newOriginalPath = null;

        if ($file !== null) {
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
            $newOriginalPath = sprintf('products/%d/%d/%s-orig.webp', $product->store_id, $product->id, $uuid);
            $disk->put($newOriginalPath, $sanitizedWebp);
        }

        $oldPathsToDelete = [];

        try {
            $updatedImage = DB::transaction(function () use (
                $product,
                $imageId,
                $newOriginalPath,
                $metadata,
                &$oldPathsToDelete
            ): ProductImage {
                $locked = ProductImage::query()
                    ->where('product_id', $product->id)
                    ->whereKey($imageId)
                    ->lockForUpdate()
                    ->first();

                if ($locked === null) {
                    abort(404, 'Gambar produk tidak ditemukan.');
                }

                if ($newOriginalPath !== null) {
                    $oldPathsToDelete = $this->resolveAllVariantPaths($locked);
                    $locked->path_original = $newOriginalPath;
                    $locked->path_medium = null;
                    $locked->path_thumb = null;
                }

                if (array_key_exists('variant_id', $metadata)) {
                    $locked->variant_id = $metadata['variant_id'] !== null ? (int) $metadata['variant_id'] : null;
                }

                if (array_key_exists('sort_order', $metadata)) {
                    $locked->sort_order = (int) $metadata['sort_order'];
                }

                if (array_key_exists('is_primary', $metadata)) {
                    $wantPrimary = (bool) $metadata['is_primary'];
                    if ($wantPrimary) {
                        $product->images()
                            ->where('id', '!=', $locked->id)
                            ->where('is_primary', true)
                            ->update(['is_primary' => false]);
                        $locked->is_primary = true;
                    } elseif ($locked->is_primary) {
                        $nextPrimary = $product->images()
                            ->where('id', '!=', $locked->id)
                            ->orderBy('sort_order')
                            ->orderBy('id')
                            ->first();

                        if ($nextPrimary !== null) {
                            $nextPrimary->forceFill(['is_primary' => true])->save();
                            $locked->is_primary = false;
                        } else {
                            $locked->is_primary = true;
                        }
                    }
                }

                $locked->save();

                return $locked;
            });
        } catch (\Throwable $e) {
            if ($newOriginalPath !== null) {
                $disk->delete($newOriginalPath);
            }

            throw $e;
        }

        if ($oldPathsToDelete !== []) {
            $pathsToDelete = array_values(array_diff($oldPathsToDelete, [$newOriginalPath]));
            if ($pathsToDelete !== []) {
                $disk->delete($pathsToDelete);
            }
        }

        if ($newOriginalPath !== null) {
            ProcessProductImageJob::dispatch($updatedImage->id, $newOriginalPath)->afterCommit();
        }

        return $updatedImage->refresh();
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

        $paths = [];

        DB::transaction(function () use ($product, $image, &$paths): void {
            $locked = ProductImage::query()
                ->where('product_id', $product->id)
                ->whereKey($image->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                abort(404, 'Gambar produk tidak ditemukan.');
            }

            $paths = $this->resolveAllVariantPaths($locked);
            $wasPrimary = $locked->is_primary;
            $locked->delete();

            if ($wasPrimary) {
                $nextPrimary = $product->images()->orderBy('sort_order')->orderBy('id')->first();
                $nextPrimary?->forceFill(['is_primary' => true])->save();
            }
        });

        if ($paths !== []) {
            Storage::disk('public')->delete($paths);
        }
    }

    /**
     * Collect recorded and derived original/medium/thumb paths so no orphan WebP variants remain on disk.
     *
     * @return list<string>
     */
    private function resolveAllVariantPaths(ProductImage $image): array
    {
        $paths = [
            $image->path_original,
            $image->path_medium,
            $image->path_thumb,
        ];

        if (is_string($image->path_original) && $image->path_original !== '') {
            $basePath = preg_replace('/-orig\.webp$/', '', $image->path_original);
            if (is_string($basePath) && $basePath !== '' && $basePath !== $image->path_original) {
                $paths[] = $basePath.'-medium.webp';
                $paths[] = $basePath.'-thumb.webp';
            }
        }

        return array_values(array_unique(array_filter(
            $paths,
            static fn (?string $path): bool => is_string($path) && $path !== '',
        )));
    }
}
