<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/includes/functions.php';

class ImageMetadataTest extends TestCase
{
    public function test_jpeg_exif_comment_and_iptc_segments_are_removed(): void
    {
        $jpeg = "\xFF\xD8"
            . $this->jpegSegment(0xE1, 'Exif-sensitive-location')
            . $this->jpegSegment(0xED, 'IPTC-sensitive-location')
            . $this->jpegSegment(0xE0, 'JFIF')
            . "\xFF\xDA\x00\x02\x12\xFF\x00\x34\xFF\xD9";

        $sanitized = bamstay_strip_image_metadata($jpeg, 'image/jpeg');

        self::assertStringNotContainsString('Exif-sensitive-location', $sanitized);
        self::assertStringNotContainsString('IPTC-sensitive-location', $sanitized);
        self::assertStringContainsString('JFIF', $sanitized);
        self::assertStringEndsWith("\xFF\xD9", $sanitized);
    }

    public function test_png_metadata_chunks_are_removed_without_changing_image_data(): void
    {
        $png = "\x89PNG\r\n\x1A\n"
            . $this->pngChunk('IHDR', str_repeat("\0", 13))
            . $this->pngChunk('eXIf', 'sensitive-location')
            . $this->pngChunk('tEXt', 'Comment' . "\0" . 'sensitive-comment')
            . $this->pngChunk('IDAT', 'image-data')
            . $this->pngChunk('IEND', '');

        $sanitized = bamstay_strip_image_metadata($png, 'image/png');

        self::assertStringNotContainsString('sensitive-location', $sanitized);
        self::assertStringNotContainsString('sensitive-comment', $sanitized);
        self::assertStringContainsString('image-data', $sanitized);
        self::assertStringContainsString('IHDR', $sanitized);
        self::assertStringContainsString('IEND', $sanitized);
    }

    public function test_webp_exif_and_xmp_chunks_are_removed_and_feature_flags_cleared(): void
    {
        $chunks = $this->webpChunk('VP8X', "\x0C" . str_repeat("\0", 9))
            . $this->webpChunk('EXIF', 'sensitive-location')
            . $this->webpChunk('XMP ', 'sensitive-comment')
            . $this->webpChunk('VP8 ', 'image-data');
        $webp = 'RIFF' . pack('V', strlen($chunks) + 4) . 'WEBP' . $chunks;

        $sanitized = bamstay_strip_image_metadata($webp, 'image/webp');

        self::assertStringNotContainsString('sensitive-location', $sanitized);
        self::assertStringNotContainsString('sensitive-comment', $sanitized);
        self::assertStringContainsString('image-data', $sanitized);
        self::assertSame(0, ord($sanitized[20]) & 0x0C);
    }

    private function jpegSegment(int $marker, string $data): string
    {
        return "\xFF" . chr($marker) . pack('n', strlen($data) + 2) . $data;
    }

    private function pngChunk(string $type, string $data): string
    {
        $chunk = pack('N', strlen($data)) . $type . $data;
        return $chunk . pack('N', crc32($type . $data));
    }

    private function webpChunk(string $type, string $data): string
    {
        return $type . pack('V', strlen($data)) . $data . (strlen($data) % 2 === 1 ? "\0" : '');
    }
}
