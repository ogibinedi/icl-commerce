<?php

namespace App\Jobs;

use App\Models\ProductImage;
use App\Support\WebpImageProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class ProcessProductImageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $productImageId,
    ) {}

    public function handle(WebpImageProcessor $processor): void
    {
        $image = ProductImage::query()->find($this->productImageId);
        if ($image === null) {
            return;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($image->path_original)) {
            return;
        }

        $rawBytes = $disk->get($image->path_original);
        if (! is_string($rawBytes) || $rawBytes === '') {
            return;
        }

        $mediumSize = (int) config('commerce.catalog.image_sizes.medium', 800);
        $thumbSize = (int) config('commerce.catalog.image_sizes.thumb', 300);

        $basePath = preg_replace('/-orig\.webp$/', '', $image->path_original) ?: $image->path_original;
        $mediumPath = $basePath.'-medium.webp';
        $thumbPath = $basePath.'-thumb.webp';

        $disk->put($mediumPath, $processor->resizeToWebp($rawBytes, $mediumSize, 82));
        $disk->put($thumbPath, $processor->resizeToWebp($rawBytes, $thumbSize, 80));

        $image->forceFill([
            'path_medium' => $mediumPath,
            'path_thumb' => $thumbPath,
        ])->save();
    }
}
