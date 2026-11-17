<?php

namespace Tests\Unit\Support;

use App\Support\WebpImageProcessor;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class WebpImageProcessorTest extends TestCase
{
    public function test_sanitizes_and_resizes_png_to_webp_preserving_aspect_ratio(): void
    {
        $processor = new WebpImageProcessor;
        $pngBytes = $this->makePngBytes(1200, 600);

        $sanitized = $processor->sanitizeToWebp($pngBytes);
        $origInfo = getimagesizefromstring($sanitized);
        $this->assertNotFalse($origInfo);
        $this->assertSame(IMAGETYPE_WEBP, $origInfo[2]);
        $this->assertSame(1200, $origInfo[0]);
        $this->assertSame(600, $origInfo[1]);

        $thumb = $processor->resizeToWebp($sanitized, 300);
        $thumbInfo = getimagesizefromstring($thumb);
        $this->assertNotFalse($thumbInfo);
        $this->assertSame(IMAGETYPE_WEBP, $thumbInfo[2]);
        $this->assertSame(300, $thumbInfo[0]);
        $this->assertSame(150, $thumbInfo[1]);
    }

    public function test_rejects_malicious_payload_and_too_small_images(): void
    {
        $processor = new WebpImageProcessor;

        try {
            $processor->sanitizeToWebp('<?php system($_GET["x"]); ?>');
            $this->fail('Expected InvalidArgumentException for non-image payload.');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $processor->sanitizeToWebp($this->makePngBytes(40, 40));
    }

    private function makePngBytes(int $width, int $height): string
    {
        $img = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();

        return $bytes;
    }
}
