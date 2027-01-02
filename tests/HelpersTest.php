<?php
namespace Dompdf\Tests;

use Dompdf\Helpers;
use Dompdf\Tests\TestCase;

class HelpersTest extends TestCase
{
    public static function imageUrlProvider(): array
    {
        defined('IMAGETYPE_SVG') or define('IMAGETYPE_SVG', 21);
        return [
            [realpath(__DIR__ . "/_files/jamaica.jpg"), [2048, 1536, 'jpeg', IMAGETYPE_JPEG, 'image/jpeg', 3, 8, 9437184]],
            [realpath(__DIR__ . "/_files/square.svg"), [100, 100, 'svg', IMAGETYPE_SVG, 'image/svg+xml', 4, 32, 118]],
            [realpath(__DIR__ . "/_files/bad.bmp"), [6000, 6000, 'bmp', IMAGETYPE_BMP, 'image/bmp', 4, 24, 432000000]]
        ];
    }

    /**
     * @dataProvider imageUrlProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('imageUrlProvider')]
    public function testUrlResolution(string $url, array $expected): void
    {
        // Some systems will return image/x-bmp or image/x-ms-bmp for BMP files, so we need to normalize the actual value
        $imginfo = Helpers::dompdf_getimagesize($url);
        if ($imginfo[3] === IMAGETYPE_BMP) {
            $imginfo[4] = 'image/bmp';
        }
        $this->assertEquals($expected, $imginfo);
    }

    private static function createBmp(array $fields, string $data): string
    {
        $fields += [
            "headersize" => 40,
            "width" => 2,
            "height" => 2,
            "bits" => 24,
            "compression" => 0,
            "imagesize" => 0,
            "colors" => 0
        ];
        $header = pack(
            "V3v2V6",
            $fields["headersize"],
            $fields["width"],
            $fields["height"],
            1,
            $fields["bits"],
            $fields["compression"],
            $fields["imagesize"],
            0,
            0,
            $fields["colors"],
            0
        );

        $offset = 54 + 4 * $fields["colors"];

        return "BM" . pack("V3", 54 + strlen($data), 0, $offset) . $header . $data;
    }

    public static function invalidBmpProvider(): array
    {
        $pixels = str_repeat("\x01\x02\x03\x04\x05\x06\x00\x00", 2);
        $palette = pack("V2", 0x000000, 0xffffff);

        return [
            "empty file" => ["", "is not a bitmap"],
            "truncated file header" => ["BM", "is not a bitmap"],
            "missing image header" => [substr(self::createBmp([], ""), 0, 14), "has not enough data"],
            "truncated image header" => [substr(self::createBmp([], ""), 0, 50), "has not enough data"],
            "truncated bitfields" => [self::createBmp(["bits" => 16, "compression" => 3], "\x00\x00"), "has not enough data"],
            "zero width" => [self::createBmp(["width" => 0], $pixels), "invalid dimensions"],
            "zero height" => [self::createBmp(["height" => 0], $pixels), "invalid dimensions"],
            "negative width" => [self::createBmp(["width" => -2], $pixels), "invalid dimensions"],
            "excessive width" => [self::createBmp(["width" => 0x7fffffff], $pixels), "invalid dimensions"],
            "unsupported bit depth" => [self::createBmp(["bits" => 7], $pixels), "has 7 bits and this is not supported"],
            "unsupported compression" => [self::createBmp(["compression" => 9], $pixels), "unsupported compression"],
            "compression not matching bit depth" => [self::createBmp(["compression" => 1], $pixels), "unsupported compression"],
            "truncated palette" => [self::createBmp(["bits" => 8], $palette), "has not enough data"],
            "excessive palette size" => [self::createBmp(["bits" => 8, "colors" => 0x7fffffff], $palette), "invalid color palette"],
        ];
    }

    /**
     * @dataProvider invalidBmpProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidBmpProvider')]
    public function testInvalidBmpIsRejected(string $content, string $expectedWarning): void
    {
        [$image, $warnings] = $this->loadBmp($content);

        $this->assertFalse($image);
        $this->assertCount(1, $warnings, implode("\n", $warnings));
        $this->assertStringContainsString($expectedWarning, $warnings[0]);
    }

    public static function incompleteBmpProvider(): array
    {
        $palette = pack("V2", 0x000000, 0xffffff);
        $indexed = ["colors" => 2];
        $rle8 = ["bits" => 8, "compression" => 1] + $indexed;
        $rle4 = ["bits" => 4, "compression" => 2] + $indexed;

        // The first pixel (lower left corner) is always present
        return [
            "32 bits" => [["bits" => 32], "\xff\xff\xff\x00\x01", 0xffffff],
            "24 bits" => [[], "\xff\xff\xff\x01", 0xffffff],
            "24 bits, excessive image size" => [["imagesize" => 0x7fffffff], "\xff\xff\xff\x01", 0xffffff],
            "24 bits, understated image size" => [["imagesize" => 1], "\xff\xff\xff\x01", 0xffffff],
            "24 bits, excessive header size" => [["headersize" => 0x7fffffff, "imagesize" => 16], "\xff\xff\xff\x01", 0x000000],
            "16 bits" => [["bits" => 16], "\xff\x7f\x01", 0xf8f8f8],
            "8 bits" => [["bits" => 8] + $indexed, $palette . "\x01", 0xffffff],
            "8 bits, color not in palette" => [["bits" => 8] + $indexed, $palette . "\xff", 0x000000],
            "4 bits" => [["bits" => 4] + $indexed, $palette . "\x10", 0xffffff],
            "4 bits, color not in palette" => [["bits" => 4] + $indexed, $palette . "\xf0", 0x000000],
            "1 bit" => [["bits" => 1] + $indexed, $palette . "\x80", 0xffffff],
            "RLE8, truncated run" => [$rle8, $palette . "\x01\x01\x01", 0xffffff],
            "RLE8, truncated escape" => [$rle8, $palette . "\x01\x01\x00", 0xffffff],
            "RLE8, truncated absolute mode" => [$rle8, $palette . "\x00\x05\x01", 0xffffff],
            "RLE4, truncated run" => [$rle4, $palette . "\x02\x10\x01", 0xffffff],
            "RLE4, truncated escape" => [$rle4, $palette . "\x02\x10\x00", 0xffffff],
            "RLE4, truncated absolute mode" => [$rle4, $palette . "\x00\x05\x10", 0xffffff],
        ];
    }

    /**
     * @dataProvider incompleteBmpProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('incompleteBmpProvider')]
    public function testIncompleteBmpIsPartiallyDecoded(array $fields, string $data, int $expectedColor): void
    {
        [$image, $warnings] = $this->loadBmp(self::createBmp($fields, $data));

        $this->assertNotFalse($image);
        $this->assertSame(2, imagesx($image));
        $this->assertSame(2, imagesy($image));
        $this->assertSame($expectedColor, imagecolorat($image, 0, 1));
        $this->assertCount(1, $warnings, implode("\n", $warnings));
        $this->assertStringContainsString("has not enough data", $warnings[0]);
    }

    public static function incompleteRleBmpProvider(): array
    {
        // Only the bottom row is present
        return [
            "RLE8" => [["bits" => 8, "compression" => 1], "\x02\x01"],
            "RLE4" => [["bits" => 4, "compression" => 2], "\x02\x11"],
        ];
    }

    /**
     * @dataProvider incompleteRleBmpProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('incompleteRleBmpProvider')]
    public function testMissingRleBmpPixelsUseFirstPaletteColor(array $fields, string $data): void
    {
        $palette = pack("V2", 0x112233, 0xffffff);
        [$image] = $this->loadBmp(self::createBmp($fields + ["colors" => 2], $palette . $data));

        $this->assertNotFalse($image);
        $this->assertSame(0xffffff, imagecolorat($image, 0, 1));
        $this->assertSame(0xffffff, imagecolorat($image, 1, 1));
        $this->assertSame(0x112233, imagecolorat($image, 0, 0));
        $this->assertSame(0x112233, imagecolorat($image, 1, 0));
    }

    private function loadBmp(string $content): array
    {
        $file = tempnam(sys_get_temp_dir(), "dompdf_test_");
        file_put_contents($file, $content);
        $warnings = [];
        // PHPUnit lowers the error reporting level while running tests
        $level = error_reporting(E_ALL);
        set_error_handler(function ($errno, $errstr) use (&$warnings) {
            // Ignore errors silenced with the @ operator
            if (error_reporting() & $errno) {
                $warnings[] = $errstr;
            }
            return true;
        });

        try {
            $image = Helpers::imagecreatefrombmp($file);
        } finally {
            restore_error_handler();
            error_reporting($level);
            unlink($file);
        }

        return [$image, $warnings];
    }

    public static function uriEncodingProvider(): array
    {
        return [
            ["https://example.com/test.html", "https://example.com/test.html"],
            ["https://example.com?a[]=1&b%5B%5D=1&c=d+e&f=g h&i=j%2Bk%26l", "https://example.com?a%5B%5D=1&b%5B%5D=1&c=d+e&f=g%20h&i=j%2Bk%26l"],
        ];
    }

    /**
     * @dataProvider uriEncodingProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('uriEncodingProvider')]
    public function testUriEncoding(string $uri, string $expected): void
    {
        $encodedUri = Helpers::encodeURI($uri);
        $this->assertEquals($expected, $encodedUri);
    }

    public function testParseDataUriBase64Image(): void
    {
        $imageParts = [
            'mime' => 'data:image/png;base64,',
            'data' => 'iVBORw0KGgoAAAANSUhEUgAAAAUA
AAAFCAYAAACNbyblAAAAHElEQVQI12P4//8/w38GIAXDIBKE0DHxgljNBAAO
9TXL0Y4OHwAAAABJRU5ErkJggg=='
        ];
        $result = Helpers::parse_data_uri(implode('', $imageParts));
        $this->assertEquals(
            $result['data'],
            base64_decode($imageParts['data'])
        );
    }

    public static function cmykToRgbProvider(): array
    {
        // CMYK components are given in the range [0, 1] (as produced by
        // Dompdf\Css\Color::parse) and the expected RGB components are also in
        // the range [0, 1] (as consumed by Dompdf\Adapter\GD::_allocate_color).
        return [
            // Extremes
            "white" => [[0.0, 0.0, 0.0, 0.0], [1.0, 1.0, 1.0]],
            "black (K)" => [[0.0, 0.0, 0.0, 1.0], [0.0, 0.0, 0.0]],
            "pure cyan" => [[1.0, 0.0, 0.0, 0.0], [0.0, 1.0, 1.0]],
            "pure magenta" => [[0.0, 1.0, 0.0, 0.0], [1.0, 0.0, 1.0]],
            "pure yellow" => [[0.0, 0.0, 1.0, 0.0], [1.0, 1.0, 0.0]],
            // Mid-tones (these were collapsed to saturated values before the fix)
            "50% cyan + 50% magenta" => [[0.5, 0.5, 0.0, 0.0], [0.5, 0.5, 1.0]],
            "25% black" => [[0.0, 0.0, 0.0, 0.25], [0.75, 0.75, 0.75]],
            "mixed" => [[0.2, 0.6, 0.8, 0.1], [0.72, 0.36, 0.18]],
        ];
    }

    /**
     * @dataProvider cmykToRgbProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('cmykToRgbProvider')]
    public function testCmykToRgb(array $cmyk, array $expected): void
    {
        $rgb = Helpers::cmyk_to_rgb($cmyk);

        $this->assertEqualsWithDelta($expected[0], $rgb[0], 1e-9);
        $this->assertEqualsWithDelta($expected[1], $rgb[1], 1e-9);
        $this->assertEqualsWithDelta($expected[2], $rgb[2], 1e-9);
        // Named keys must match the positional values.
        $this->assertSame($rgb[0], $rgb["r"]);
        $this->assertSame($rgb[1], $rgb["g"]);
        $this->assertSame($rgb[2], $rgb["b"]);
    }

    public static function dec2RomanProvider(): array
    {
        return [
            [-5, "-5"],
            [0, "0"],
            [1, "i"],
            [5, "v"],
            [3999, "mmmcmxcix"],
            [4000, "4000"],
            [50000, "50000"],
        ];
    }

    /**
     * @dataProvider dec2RomanProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('dec2RomanProvider')]
    public function testDec2Roman($number, string $expected): void
    {
        $roman = Helpers::dec2roman($number);
        $this->assertSame($expected, $roman);
    }

    public static function dec2GreekProvider(): array
    {
        return [
            [-5, false, "-5"],
            [0, false, "0"],
            [1, false, "α"],
            [17, false, "ρ"],
            [18, false, "σ"],
            [24, false, "ω"],
            [25, false, "αα"],
            [48, false, "αω"],
            [49, false, "βα"],
            [1, true, "Α"],
            [17, true, "Ρ"],
            [18, true, "Σ"],
            [24, true, "Ω"],
            [25, true, "ΑΑ"],
        ];
    }

    /**
     * @dataProvider dec2GreekProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('dec2GreekProvider')]
    public function testDec2Greek($number, bool $uppercase, string $expected): void
    {
        $this->assertSame($expected, Helpers::dec2greek($number, $uppercase));
    }

    public static function lengthEqualProvider(): array
    {
        // Adapted from
        // https://floating-point-gui.de/errors/NearlyEqualsTest.java
        return [
            [0.0, 0.3 - 0.2 - 0.1, true],
            [0.3, 0.1 + 0.1 + 0.1, true],

            // Large numbers
            [100000000.0, 100000001.0, true],
            [100000.0001, 100000.0002, true],
            [100000.01, 100000.02, false],
            [1000.0001, 1000.0002, false],

            // Numbers around 1
            [1.000000001, 1.000000002, true],
            [1.0000001, 1.0000002, false],

            // Numbers between 1 and 0
            [0.00000010000001, 0.00000010000002, true],
            [0.00000000001001, 0.00000000001002, true],
            [0.000000100001, 0.000000100002, false],

            // Close to zero
            [0.0, 0.0, true],
            [0.0, -0.0, true],
            [1e-38, 1e-37, true],
            [1e-38, -1e-37, true],
            [1e-38, 0.0, true],
            [1e-13, 1e-38, true],
            [1e-13, 0.0, true],
            [1e-13, -1e-13, true],
            [1e-12, -1e-12, false],
            [1e-12, 0.0, false],

            // Very large numbers
            [1e38, 1e38, true],
            [1e38, 1.000001e38, false],

            // Infinity and NaN
            [INF, INF, true],
            [INF, -INF, false],
            [INF, 1e38, false],
            [NAN, NAN, false],
            [NAN, 0.0, false],
        ];
    }

    /**
     * @dataProvider lengthEqualProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('lengthEqualProvider')]
    public function testLengthEqual(float $a, float $b, bool $expected): void
    {
        $this->assertSame($expected, Helpers::lengthEqual($a, $b));
        $this->assertSame($expected, Helpers::lengthEqual($b, $a));
        $this->assertSame($expected, Helpers::lengthEqual(-$a, -$b));
        $this->assertSame($expected, Helpers::lengthEqual(-$b, -$a));
    }


    public function testCustomProtocolParsing(): void
    {
        $uri = "mock://path/to/resource";
        $this->assertSame($uri, Helpers::build_url("", "", "", $uri));
    }
}
