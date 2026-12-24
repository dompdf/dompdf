<?php
namespace Dompdf\Tests\FontMetrics;

use Dompdf\Dompdf;
use Dompdf\Tests\TestCase;

class AtomicWriteTest extends TestCase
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

    public function testSaveFontFamiliesKeepsFontsRegisteredByOtherInstances(): void
    {
        $dir = $this->createFontDir();
        $first = (new Dompdf(["fontDir" => $dir, "fontCache" => $dir]))->getFontMetrics();
        $second = (new Dompdf(["fontDir" => $dir, "fontCache" => $dir]))->getFontMetrics();

        $first->setFontFamily("shared", ["normal" => "shared-normal"]);
        $first->setFontFamily("first", ["normal" => "first-normal"]);
        $second->setFontFamily("shared", ["bold" => "shared-bold"]);
        $second->setFontFamily("second", ["normal" => "second-normal"]);

        $stored = json_decode(file_get_contents("$dir/installed-fonts.json"), true);
        $this->assertSame([
            "shared" => ["normal" => "shared-normal", "bold" => "shared-bold"],
            "first" => ["normal" => "first-normal"],
            "second" => ["normal" => "second-normal"],
        ], $stored);
        $this->assertSame("$dir/first-normal", $second->getFont("first"));
    }

    public function testRegisterFontInReadOnlyFontDirFailsGracefully(): void
    {
        $dir = $this->createFontDir();
        chmod($dir, 0555);

        try {
            $dompdf = new Dompdf(["fontDir" => $dir, "fontCache" => $dir]);
            $style = ["family" => "Registered", "weight" => "normal", "style" => "normal"];
            $source = "file://" . realpath(__DIR__ . "/../../lib/fonts/DejaVuSans.ttf");

            $registered = $dompdf->getFontMetrics()->registerFont($style, $source);
        } finally {
            chmod($dir, 0755);
        }

        $this->assertFalse($registered);
        $this->assertSame([], glob("$dir/*"));
    }
}
