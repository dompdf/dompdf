<?php
namespace Dompdf\Tests\Canvas;

use Dompdf\Cpdf;
use Dompdf\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class CpdfPngTest extends TestCase
{
    public function testGdAlphaExtractionPreservesDistinctRgbColours(): void
    {
        if (!extension_loaded("gd") || extension_loaded("imagick") || extension_loaded("gmagick")) {
            $this->markTestSkipped("This regression exercises the GD-only PNG alpha path.");
        }

        // All three colours produce the same key if decimal RGB values are concatenated.
        $colours = [[25, 51, 234], [255, 12, 34], [255, 123, 4]];
        $source = imagecreatetruecolor(count($colours), 1);
        imagealphablending($source, false);
        imagesavealpha($source, true);
        foreach ($colours as $x => [$r, $g, $b]) {
            imagesetpixel($source, $x, 0, imagecolorallocatealpha($source, $r, $g, $b, 0));
        }

        $path = tempnam(sys_get_temp_dir(), "dompdf-rgb-");
        $embedded = null;
        try {
            // The channels of an interlaced image are not split directly
            imageinterlace($source, true);
            imagepng($source, $path);
            $pdf = new Cpdf();
            $pdf->addPngFromFile($path, 0, 0, count($colours), 1);
            $images = array_values(array_filter($pdf->objects, static function ($object) {
                return $object["t"] === "image" && $object["info"]["ColorSpace"] === "/DeviceRGB";
            }));
            $this->assertCount(1, $images);

            // Reconstruct a PNG from the actual image bytes embedded in the PDF.
            $chunk = static function ($type, $data) {
                return pack("N", strlen($data)) . $type . $data . pack("N", crc32($type . $data));
            };
            $png = "\x89PNG\r\n\x1a\n"
                . $chunk("IHDR", pack("NNCCCCC", count($colours), 1, 8, 2, 0, 0, 0))
                . $chunk("IDAT", $images[0]["data"])
                . $chunk("IEND", "");
            $embedded = imagecreatefromstring($png);
            foreach ($colours as $x => [$r, $g, $b]) {
                $this->assertSame(($r << 16) | ($g << 8) | $b, imagecolorat($embedded, $x, 0));
            }
        } finally {
            unlink($path);
            imagedestroy($source);
            if ($embedded !== null && $embedded !== false) {
                imagedestroy($embedded);
            }
        }
    }

    /**
     * @dataProvider colorTypeProvider
     */
    #[DataProvider("colorTypeProvider")]
    public function testAlphaChannelIsSplitExactly(int $colorType, int $colors, string $colorSpace): void
    {
        if (!extension_loaded("gd")) {
            $this->markTestSkipped("The GD extension is required.");
        }

        // Two rows of 128 pixels, with each of the 256 possible alpha values
        $rows = $plain = $alpha = "";
        for ($y = 0; $y < 2; $y++) {
            $rows .= "\0";
            $plain .= "\0";
            $alpha .= "\0";
            for ($x = 0; $x < 128; $x++) {
                // Includes line breaks, which must be handled like any other byte
                $color = substr(chr($x) . chr(255 - $x) . chr(10), 0, $colors);
                $a = chr($y * 128 + $x);
                $rows .= $color . $a;
                $plain .= $color;
                $alpha .= $a;
            }
        }

        [$mask, $image] = $this->embed(self::png(128, 2, $colorType, gzcompress($rows)));

        $this->assertSame("/DeviceGray", $mask["info"]["ColorSpace"]);
        $this->assertSame($alpha, gzuncompress($mask["data"]));
        $this->assertSame($colorSpace, $image["info"]["ColorSpace"]);
        $this->assertSame($plain, gzuncompress($image["data"]));
    }

    public static function colorTypeProvider(): array
    {
        return [
            "color" => [6, 3, "/DeviceRGB"],
            "grayscale" => [4, 1, "/DeviceGray"],
        ];
    }

    /**
     * @dataProvider filterProvider
     */
    #[DataProvider("filterProvider")]
    public function testAlphaChannelIsSplitWithAnyFilter(int $filter): void
    {
        if (!extension_loaded("gd")) {
            $this->markTestSkipped("The GD extension is required.");
        }

        $source = imagecreatetruecolor(16, 16);
        imagealphablending($source, false);
        imagesavealpha($source, true);
        for ($y = 0; $y < 16; $y++) {
            for ($x = 0; $x < 16; $x++) {
                $color = imagecolorallocatealpha($source, $x * 16, $y * 16, ($x * $y) % 256, ($x * 7 + $y * 3) % 128);
                imagesetpixel($source, $x, $y, $color);
            }
        }
        ob_start();
        imagepng($source, null, -1, $filter);
        [$mask, $image] = $this->embed(ob_get_clean());

        $mask = imagecreatefromstring(self::png(16, 16, 0, $mask["data"]));
        $image = imagecreatefromstring(self::png(16, 16, 2, $image["data"]));
        for ($y = 0; $y < 16; $y++) {
            for ($x = 0; $x < 16; $x++) {
                $expected = imagecolorsforindex($source, imagecolorat($source, $x, $y));
                $actual = imagecolorsforindex($image, imagecolorat($image, $x, $y));
                // GD has half as many levels of alpha, in which 0 is opaque
                $opacity = imagecolorsforindex($mask, imagecolorat($mask, $x, $y))["red"];
                $actual["alpha"] = 127 - ($opacity >> 1);
                $this->assertSame($expected, $actual, "Pixel $x, $y");
            }
        }
    }

    public static function filterProvider(): array
    {
        // The values of the PNG_FILTER_* constants of GD
        return [
            "none" => [0x08],
            "sub" => [0x10],
            "up" => [0x20],
            "average" => [0x40],
            "paeth" => [0x80],
            "mixed" => [0xF8],
        ];
    }

    /**
     * @dataProvider paletteProvider
     */
    #[DataProvider("paletteProvider")]
    public function testPaletteImageIsOnlyMaskedWhenTransparent(string $transparency, int $expectedMasks): void
    {
        if (!extension_loaded("gd")) {
            $this->markTestSkipped("The GD extension is required.");
        }

        // A red and a blue pixel
        $png = self::png(2, 1, 3, gzcompress("\0\0\1"), "\xFF\0\0\0\0\xFF", $transparency);
        $path = tempnam(sys_get_temp_dir(), "dompdf-palette-");
        try {
            file_put_contents($path, $png);
            $pdf = new Cpdf();
            $pdf->addPngFromFile($path, 0, 0, 2, 1);
        } finally {
            unlink($path);
        }

        $images = array_filter($pdf->objects, static function ($object) {
            return $object["t"] === "image";
        });
        $masked = array_filter($images, static function ($object) {
            return isset($object["info"]["SMask"]);
        });
        $this->assertCount($expectedMasks, $masked);
        $this->assertCount($expectedMasks + 1, $images);

        if ($expectedMasks === 0) {
            $image = imagecreatefromstring(self::png(2, 1, 2, end($images)["data"]));
            $this->assertSame(0xFF0000, imagecolorat($image, 0, 0));
            $this->assertSame(0x0000FF, imagecolorat($image, 1, 0));
        }
    }

    public static function paletteProvider(): array
    {
        return [
            "without transparency" => ["", 0],
            "with a translucent color" => ["\xFF\x80", 1],
        ];
    }

    /**
     * Adds an image twice, and returns the mask and the image, embedded once
     */
    private function embed(string $png): array
    {
        $path = tempnam(sys_get_temp_dir(), "dompdf-alpha-");
        try {
            file_put_contents($path, $png);
            $pdf = new Cpdf();
            $pdf->addPngFromFile($path, 0, 0, 10, 10);
            $pdf->addPngFromFile($path, 20, 20, 10, 10);
        } finally {
            unlink($path);
        }

        $images = array_filter($pdf->objects, static function ($object) {
            return $object["t"] === "image";
        });
        $this->assertCount(2, $images);
        [$mask_id, $image_id] = array_keys($images);
        $this->assertSame("$mask_id 0 R", $images[$image_id]["info"]["SMask"]);

        return array_values($images);
    }

    private static function png(
        int $width,
        int $height,
        int $colorType,
        string $data,
        string $palette = "",
        string $transparency = ""
    ): string {
        $png = "\x89PNG\r\n\x1a\n";
        $header = pack("NNCCCCC", $width, $height, 8, $colorType, 0, 0, 0);
        $chunks = ["IHDR" => $header, "PLTE" => $palette, "tRNS" => $transparency, "IDAT" => $data, "IEND" => ""];
        foreach ($chunks as $type => $content) {
            if ($content === "" && $type !== "IEND") {
                continue;
            }
            $png .= pack("N", strlen($content)) . $type . $content . pack("N", crc32($type . $content));
        }

        return $png;
    }
}
