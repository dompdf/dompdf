<?php
namespace Dompdf\Tests\FontMetrics;

use Dompdf\Dompdf;
use Dompdf\Tests\TestCase;

class FontSizeLimitTest extends TestCase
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

    public function testRegisterFontRejectsFontsOverSizeLimit(): void
    {
        global $_dompdf_warnings;
        $_dompdf_warnings = [];

        $dir = $this->createFontDir();
        $source = $this->bundledFont("DejaVuSans.ttf");
        $style = ["family" => "Limited", "weight" => "normal", "style" => "normal"];

        $dompdf = new Dompdf(["fontDir" => $dir, "fontCache" => $dir, "fontByteSizeLimit" => filesize($source) - 1]);
        $this->assertFalse($dompdf->getFontMetrics()->registerFont($style, "file://$source"));
        $this->assertSame([], glob("$dir/*.ttf"));
        $this->assertStringContainsString("exceeds the size limit", end($_dompdf_warnings));

        $dompdf = new Dompdf(["fontDir" => $dir, "fontCache" => $dir, "fontByteSizeLimit" => filesize($source)]);
        $this->assertTrue($dompdf->getFontMetrics()->registerFont($style, "file://$source"));
    }

    public function testOversizedFontFaceFallsBackToNextSource(): void
    {
        $dir = $this->createFontDir();
        $large = "file://" . $this->bundledFont("DejaVuSans.ttf");
        $small = "file://" . $this->bundledFont("DejaVuSansMono.ttf");

        $dompdf = new Dompdf(["fontDir" => $dir, "fontCache" => $dir, "fontByteSizeLimit" => "500K"]);
        $dompdf->loadHtml("<style>@font-face { font-family: 'LimitedFallback'; src: url('$large'), url('$small'); }</style>"
            . "<p style='font-family: LimitedFallback'>Text</p>");
        $dompdf->render();

        $files = glob("$dir/*.ttf");
        $this->assertCount(1, $files);
        $this->assertFileEquals($this->bundledFont("DejaVuSansMono.ttf"), $files[0]);
    }
}
