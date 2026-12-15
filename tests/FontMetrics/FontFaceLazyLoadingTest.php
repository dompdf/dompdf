<?php
namespace Dompdf\Tests\FontMetrics;

use Dompdf\Dompdf;
use Dompdf\Tests\TestCase;
use FontLib\BinaryStream;
use FontLib\Font;

class FontFaceLazyLoadingTest extends TestCase
{
    /**
     * @var string[]
     */
    private $dirs = [];

    protected function tearDown(): void
    {
        foreach ($this->dirs as $dir) {
            array_map("unlink", glob("$dir/*"));
            rmdir($dir);
        }
        $this->dirs = [];

        parent::tearDown();
    }

    private function createFontDir(): string
    {
        $dir = sys_get_temp_dir() . "/dompdf_font_test_" . uniqid();
        mkdir($dir);
        $this->dirs[] = $dir;

        return $dir;
    }

    private function bundledFont(string $name): string
    {
        return realpath(__DIR__ . "/../../lib/fonts") . "/$name";
    }

    private function render(string $dir, string $html, array $options = []): void
    {
        $dompdf = new Dompdf(array_merge(["fontDir" => $dir, "fontCache" => $dir], $options));
        $dompdf->loadHtml($html);
        $dompdf->render();
    }

    private function fontFace(string $family, string $file, string $weight = "normal", string $style = "normal"): string
    {
        $url = "file://" . $this->bundledFont($file);
        return "@font-face { font-family: '$family'; src: url('$url'); font-weight: $weight; font-style: $style; }";
    }

    /**
     * @return string[] The subtypes of the font files in the directory
     */
    private function storedFonts(string $dir): array
    {
        return array_map(function (string $path): string {
            return explode("_", basename($path, ".ttf"))[1];
        }, glob("$dir/*.ttf"));
    }

    private function allVariantsHtml(string $family): string
    {
        return "<style>"
            . $this->fontFace($family, "DejaVuSans.ttf")
            . $this->fontFace($family, "DejaVuSans-Bold.ttf", "bold")
            . $this->fontFace($family, "DejaVuSans-Oblique.ttf", "normal", "italic")
            . $this->fontFace($family, "DejaVuSans-BoldOblique.ttf", "bold", "italic")
            . "</style><p style='font-family: $family'>Only normal text</p>";
    }

    public function testFontFaceLoadsOnlyUsedVariants(): void
    {
        $dir = $this->createFontDir();

        $this->render($dir, $this->allVariantsHtml("LazyUsed"));

        $this->assertSame(["normal"], $this->storedFonts($dir));
    }

    public function testFontFaceLoadsAllVariantsWhenLazyLoadingIsDisabled(): void
    {
        $dir = $this->createFontDir();

        $this->render($dir, $this->allVariantsHtml("LazyDisabled"), ["isFontFaceLazyLoadingEnabled" => false]);

        $stored = $this->storedFonts($dir);
        sort($stored);
        $this->assertSame(["bold", "bold", "italic", "normal"], $stored);
    }

    public function testLaterFontFaceForSameVariantReplacesEarlierOne(): void
    {
        $dir = $this->createFontDir();

        $this->render($dir, "<style>"
            . $this->fontFace("LazyReplaced", "DejaVuSerif.ttf")
            . $this->fontFace("LazyReplaced", "DejaVuSans.ttf")
            . "</style><p style='font-family: LazyReplaced'>Text</p>");

        $files = glob("$dir/*.ttf");
        $this->assertCount(1, $files);
        $this->assertFileEquals($this->bundledFont("DejaVuSans.ttf"), $files[0]);
    }

    public function testFallbackFontFaceIsOnlyLoadedForMissingGlyphs(): void
    {
        $dir = $this->createFontDir();

        // A font that only provides the glyphs A to F
        $partial = "$dir/partial.font";
        touch($partial);
        $font = Font::load($this->bundledFont("DejaVuSans.ttf"));
        $font->parse();
        $font->setSubset(range(65, 70));
        $font->reduce();
        $font->open($partial, BinaryStream::modeReadWrite);
        $font->encode(["OS/2"]);
        $font->close();

        $html = "<style>"
            . "@font-face { font-family: 'Primary'; src: url('file://$partial'); }"
            . $this->fontFace("Fallback", "DejaVuSerif.ttf")
            . "</style><p style='font-family: Primary, Fallback'>%s</p>";
        $options = ["chroot" => [$dir, realpath(__DIR__ . "/../..")]];

        $this->render($dir, sprintf($html, "ABCDEF"), $options);
        $this->assertCount(1, glob("$dir/primary_*.ttf"));
        $this->assertCount(0, glob("$dir/fallback_*.ttf"));

        $this->render($dir, sprintf($html, "ABC xyz"), $options);
        $this->assertCount(1, glob("$dir/fallback_*.ttf"));
    }
}
