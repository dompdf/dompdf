<?php
namespace Dompdf\Tests;

use Dompdf\Dompdf;
use Dompdf\Options;

class FontMetricsTest extends TestCase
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

    private function createFontDir(array $userFonts = []): string
    {
        $dir = sys_get_temp_dir() . "/dompdf_font_test_" . uniqid();
        mkdir($dir);
        $this->dirs[] = $dir;

        if ($userFonts !== []) {
            file_put_contents("$dir/installed-fonts.json", json_encode($userFonts));
        }

        return $dir;
    }

    private function bundledFont(string $name): string
    {
        return realpath(__DIR__ . "/../lib/fonts") . "/$name";
    }

    public function testSetOptionsReloadsRegistryFromNewFontDir(): void
    {
        $font = $this->bundledFont("DejaVuSerif");
        $dir = $this->createFontDir(["custom" => ["normal" => $font]]);

        $dompdf = new Dompdf();
        $dompdf->setOptions(new Options(["fontDir" => $dir, "fontCache" => $dir]));

        $this->assertSame($font, $dompdf->getFontMetrics()->getFont("custom"));
    }

    public function testResolvedFontsAreNotSharedBetweenInstances(): void
    {
        $serif = $this->bundledFont("DejaVuSerif");
        $mono = $this->bundledFont("DejaVuSansMono");
        $dir1 = $this->createFontDir(["custom" => ["normal" => $serif]]);
        $dir2 = $this->createFontDir(["custom" => ["normal" => $mono]]);

        $dompdf1 = new Dompdf(["fontDir" => $dir1, "fontCache" => $dir1]);
        $dompdf2 = new Dompdf(["fontDir" => $dir2, "fontCache" => $dir2]);

        $this->assertSame($serif, $dompdf1->getFontMetrics()->getFont("custom"));
        $this->assertSame($mono, $dompdf2->getFontMetrics()->getFont("custom"));
    }

    public function testRegisteredFontsSurviveFontDirChange(): void
    {
        $dir1 = $this->createFontDir();
        $dir2 = $this->createFontDir();

        $dompdf = new Dompdf(["fontDir" => $dir1, "fontCache" => $dir1]);
        $fontMetrics = $dompdf->getFontMetrics();
        $style = ["family" => "Registered", "weight" => "normal", "style" => "normal"];

        $this->assertTrue($fontMetrics->registerFont($style, "file://" . $this->bundledFont("DejaVuSans.ttf")));
        $registered = $fontMetrics->getFont("registered");
        $this->assertStringStartsWith("$dir1/", $registered);

        $dompdf->setOptions(new Options(["fontDir" => $dir2, "fontCache" => $dir2]));

        $this->assertSame($registered, $dompdf->getFontMetrics()->getFont("registered"));
    }

    public function testRegisterFontRestoresMissingFiles(): void
    {
        $dir = $this->createFontDir();
        $dompdf = new Dompdf(["fontDir" => $dir, "fontCache" => $dir]);
        $fontMetrics = $dompdf->getFontMetrics();
        $style = ["family" => "Registered", "weight" => "normal", "style" => "normal"];
        $source = "file://" . $this->bundledFont("DejaVuSans.ttf");

        $this->assertTrue($fontMetrics->registerFont($style, $source));
        $font = $fontMetrics->getFont("registered");
        unlink("$font.ttf");

        $this->assertTrue($fontMetrics->registerFont($style, $source));
        $this->assertFileExists("$font.ttf");
    }
}
