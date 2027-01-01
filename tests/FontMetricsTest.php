<?php
namespace Dompdf\Tests;

use Dompdf\Dompdf;
use Dompdf\FontMetrics;

final class FontMetricsTest extends TestCase
{
    public static function fontWeightProvider(): array
    {
        $light = ["100", "300", "500"];
        $bold = ["600", "800", "900"];
        $tests = [];

        foreach ($light as $weight) {
            $tests["weight $weight"] = ["Helvetica", $weight, "Helvetica"];
            $tests["weight $weight italic"] = ["Helvetica", "{$weight}_italic", "Helvetica-Oblique"];
            $tests["weight $weight fallback"] = [null, $weight, "Times-Roman"];
        }

        foreach ($bold as $weight) {
            $tests["weight $weight"] = ["Helvetica", $weight, "Helvetica-Bold"];
            $tests["weight $weight italic"] = ["Helvetica", "{$weight}_italic", "Helvetica-BoldOblique"];
            $tests["weight $weight fallback"] = [null, $weight, "Times-Bold"];
        }

        return $tests;
    }

    /**
     * @dataProvider fontWeightProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('fontWeightProvider')]
    public function testFontWeightOfBundledFonts(?string $family, string $subtype, string $expected): void
    {
        $font = (new Dompdf())->getFontMetrics()->getFont($family, $subtype);

        $this->assertSame($expected, basename($font));
    }

    public static function closestFontWeightProvider(): array
    {
        return [
            "exact match" => [["normal", 500, "bold"], "500", "500"],
            "500 prefers 400 over 300" => [[300, "normal", "bold"], "500", "normal"],
            "400 prefers 500 over 300" => [[300, 500, "bold"], "normal", "500"],
            "300 prefers lighter" => [[200, "normal", "bold"], "300", "200"],
            "300 takes heavier" => [["normal", 500, "bold"], "300", "normal"],
            "600 prefers heavier" => [["normal", "bold", 800], "600", "bold"],
            "800 prefers heavier" => [["normal", "bold", 900], "800", "900"],
            "900 takes lighter" => [["normal", 600, "bold"], "900", "bold"],
            "italic is kept" => [["normal", "italic", 600, "bold_italic"], "600_italic", "bold_italic"],
            "no bold variant" => [["normal", "italic", 500], "bold", null],
            "no light variant" => [["bold"], "300", null],
            "no italic variant" => [["normal", "bold"], "300_italic", null],
        ];
    }

    /**
     * @dataProvider closestFontWeightProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('closestFontWeightProvider')]
    public function testClosestFontWeight(array $variants, string $subtype, ?string $expected): void
    {
        $dompdf = new Dompdf();
        $fontMetrics = new class($dompdf->getCanvas(), $dompdf->getOptions()) extends FontMetrics {
            public $families = [];

            public function getFontFamilies()
            {
                return $this->families;
            }
        };

        // Use a unique name, as resolved fonts are cached
        $family = uniqid("family");
        $fontMetrics->families = [$family => array_combine($variants, array_map("strval", $variants))];

        $this->assertSame($expected, $fontMetrics->getFont($family, $subtype));
    }
}
