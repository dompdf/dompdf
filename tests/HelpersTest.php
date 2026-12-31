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

    public function testWriteFileAtomic(): void
    {
        $dir = sys_get_temp_dir() . "/dompdf_helpers_test_" . uniqid();
        mkdir($dir);

        try {
            $this->assertTrue(Helpers::writeFileAtomic("$dir/file", "content"));
            $this->assertSame("content", file_get_contents("$dir/file"));

            $this->assertTrue(Helpers::writeFileAtomic("$dir/file", function (string $path): void {
                file_put_contents($path, "replaced");
            }));
            $this->assertSame("replaced", file_get_contents("$dir/file"));

            $this->assertFalse(Helpers::writeFileAtomic("$dir/other", function (string $path): void {
            }));
            $this->assertSame(["$dir/file"], glob("$dir/*"));
        } finally {
            array_map("unlink", glob("$dir/*"));
            rmdir($dir);
        }
    }

    public function testWriteFileAtomicToMissingDirectory(): void
    {
        $dir = sys_get_temp_dir() . "/dompdf_helpers_test_" . uniqid();

        $this->assertFalse(Helpers::writeFileAtomic("$dir/file", "content"));
    }
}
