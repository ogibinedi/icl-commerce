<?php

namespace App\Support;

use GdImage;
use InvalidArgumentException;

final class WebpImageProcessor
{
    /**
     * Re-encode arbitrary JPEG/PNG/WebP bytes into a clean WebP image,
     * stripping EXIF metadata and any non-image trailing payloads.
     */
    public function sanitizeToWebp(string $rawBytes, int $quality = 85): string
    {
        $image = $this->createImageResource($rawBytes);

        return $this->encodeWebp($image, $quality);
    }

    /**
     * Resize clean image bytes proportionally so its longest side does not exceed $maxSide.
     */
    public function resizeToWebp(string $rawBytes, int $maxSide, int $quality = 82): string
    {
        $source = $this->createImageResource($rawBytes);
        $width = imagesx($source);
        $height = imagesy($source);

        if ($width <= 0 || $height <= 0) {
            throw new InvalidArgumentException('Dimensi gambar tidak valid.');
        }

        $longest = max($width, $height);
        if ($longest <= $maxSide) {
            return $this->encodeWebp($source, $quality);
        }

        $scale = $maxSide / $longest;
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($canvas === false) {
            throw new InvalidArgumentException('Gagal membuat kanvas gambar.');
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        if ($transparent !== false) {
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
        }

        imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height,
        );

        return $this->encodeWebp($canvas, $quality);
    }

    private function createImageResource(string $rawBytes): GdImage
    {
        $info = @getimagesizefromstring($rawBytes);
        if ($info === false || $info[0] < 100 || $info[1] < 100 || $info[0] > 8000 || $info[1] > 8000) {
            throw new InvalidArgumentException('Gambar rusak atau dimensi di luar batas (min 100x100, maks 8000x8000 px).');
        }

        $image = @imagecreatefromstring($rawBytes);
        if (! $image instanceof GdImage) {
            throw new InvalidArgumentException('Format gambar tidak dapat diproses.');
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    private function encodeWebp(GdImage $image, int $quality): string
    {
        ob_start();
        $ok = imagewebp($image, null, $quality);
        $output = ob_get_clean();

        if (! $ok || ! is_string($output) || $output === '') {
            throw new InvalidArgumentException('Gagal mengonversi gambar ke format WebP.');
        }

        return $output;
    }
}
