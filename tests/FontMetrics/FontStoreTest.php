<?php
namespace Dompdf\Tests\FontMetrics;

use Dompdf\Dompdf;
use Dompdf\FontStore\LocalFontStore;
use Dompdf\FontStore\MemoryFontStore;
use Dompdf\Tests\TestCase;

class FontStoreTest extends TestCase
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

    private function fontFaceHtml(string $family): string
    {
        $url = "file://" . $this->bundledFont("DejaVuSerif.ttf");
        return "<style>@font-face { font-family: '$family'; src: url('$url'); }</style>"
            . "<p style='font-family: $family'>Text</p>";
    }

    private function render(array $options, string $html): string
    {
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->render();
        return (string) $dompdf->output();
    }

    public function testFontStoreOnReadOnlyFontDir(): void
    {
        $dir = $this->createFontDir();
        chmod($dir, 0555);

        $store = new class extends MemoryFontStore {
            /** @var string[] */
            public $writes = [];

            public function write(string $key, string $content): bool
            {
                $this->writes[] = $key;
                return parent::write($key, $content);
            }
        };
        $options = ["fontDir" => $dir, "fontCache" => $dir, "fontStore" => $store];
        $html = $this->fontFaceHtml("Stored");
        $key = "stored_normal_" . md5("file://" . $this->bundledFont("DejaVuSerif.ttf"));

        try {
            $first = $this->render($options, $html);
            $firstWrites = $store->writes;
            $store->writes = [];
            $second = $this->render($options, $html);
        } finally {
            chmod($dir, 0755);
        }

        $this->assertSame([], glob("$dir/*"));
        $this->assertSame(["$key.ttf", "$key.ufm", "$key.ufm.json"], $firstWrites);
        $this->assertSame([], $store->writes);
        $this->assertStringContainsString("+DejaVuSerif", $first);
        $this->assertStringContainsString("+DejaVuSerif", $second);

        // The metrics match those of a font stored on disk
        $diskDir = $this->createFontDir();
        $this->render(["fontDir" => $diskDir, "fontCache" => $diskDir], $html);
        $this->assertSame(file_get_contents("$diskDir/$key.ufm"), $store->read("$key.ufm"));
    }

    public function testLocalFontStoreWritesNoRegistry(): void
    {
        $dir = $this->createFontDir();
        $storeDir = $this->createFontDir();

        $this->render(
            ["fontDir" => $dir, "fontCache" => $dir, "fontStore" => new LocalFontStore($storeDir)],
            $this->fontFaceHtml("LocalStored")
        );

        $this->assertSame([], glob("$dir/*"));
        $this->assertCount(3, glob("$storeDir/localstored_normal_*"));
    }
}
