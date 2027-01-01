<?php
namespace Dompdf\Tests\Canvas;

use Dompdf\Adapter\CPDF;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Tests\TestCase;
use DateTime;
use FontLib\BinaryStream;
use FontLib\Font;

class CPDFTest extends TestCase
{
    /** @var string[] */
    private $directories = [];

    protected function tearDown(): void
    {
        gc_collect_cycles();
        foreach ($this->directories as $directory) {
            if (!is_dir($directory)) {
                return;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $item) {
                if ($item->isDir()) {
                    rmdir($item->getPathname());
                } else {
                    unlink($item->getPathname());
                }
            }

            rmdir($directory);
        }

        parent::tearDown();
    }

    public function testImage(): void
    {
        $basePath = realpath(__DIR__ . "/..");
        $imagePath = "$basePath/_files/red-dot.png";

        $dompdf = new Dompdf();
        $canvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);
        $canvas->new_page();
        $canvas->image($imagePath, 0, 0, 5, 5);
        $output = $canvas->output();
        $this->assertNotSame("", $output);
    }

    public static function svgWithoutUsableSizeProvider(): array
    {
        return [
            "zero width and height" => ["zero-size.svg"],
            "prefixed root element" => ["prefixed-root.svg"],
        ];
    }

    /**
     * @dataProvider svgWithoutUsableSizeProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('svgWithoutUsableSizeProvider')]
    public function testSvgImageWithoutUsableSize(string $file): void
    {
        $basePath = realpath(__DIR__ . "/..");
        $imagePath = "$basePath/_files/$file";

        $dompdf = new Dompdf();
        $canvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);
        $canvas->new_page();
        $pdf = $canvas->get_cpdf();
        $objectCount = count($pdf->objects);

        $canvas->image($imagePath, 0, 0, 5, 5);

        $this->assertCount($objectCount, $pdf->objects);
    }

    public function testPageScript(): void
    {
        global $called;
        $called = 0;

        $dompdf = new Dompdf();
        $canvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);
        $canvas->new_page();

        $canvas->page_script(function (
            int $pageNumber,
            int $pageCount,
            Canvas $canvas,
            FontMetrics $fontMetrics
        ) use (&$called) {
            $called++;
            $font = $fontMetrics->getFont("Helvetica");
            $canvas->text(40, 20, "Page $pageNumber of $pageCount", $font, 12);
            $canvas->line(200, 0, 0, 200, [0, 0, 0], 1);
        });
        $canvas->page_script('
            global $called;
            $called++;
            $font = $fontMetrics->getFont("Helvetica");
            $pdf->text(20, 0, "Page $PAGE_NUM of $PAGE_COUNT", $font, 12);
        ');

        $output = $canvas->output();

        $this->assertNotSame("", $output);
        $this->assertSame(4, $called);
    }

    public function testPageText(): void
    {
        $dompdf = new Dompdf();
        $canvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);
        $canvas->new_page();

        $font = $dompdf->getFontMetrics()->getFont("Helvetica");
        $canvas->page_text(60, 40, "Page {PAGE_NUM} of {PAGE_COUNT}", $font, 12);

        $output = $canvas->output();
        $this->assertNotSame("", $output);
    }

    /**
     * The graphics state at the end of a page is not known when the page is
     * reopened, so the fill color must always be set
     *
     * https://github.com/dompdf/dompdf/issues/3767
     */
    public function testPageTextSetsColorOnEveryPage(): void
    {
        $dompdf = new Dompdf();
        $canvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);
        $canvas->filled_rectangle(0, 0, 10, 10, [1, 0, 0]);
        $canvas->new_page();
        $canvas->filled_rectangle(0, 0, 10, 10, [0, 0, 1]);

        $font = $dompdf->getFontMetrics()->getFont("Helvetica");
        $canvas->page_text(60, 40, "Page {PAGE_NUM} of {PAGE_COUNT}", $font, 12, [0, 0, 1]);

        $output = $canvas->output(["compress" => false]);

        foreach ([1, 2] as $pageNumber) {
            $this->assertSame(
                1,
                preg_match("/\nq\n0\.000 0\.000 1\.000 rg\n[^q]*\(Page $pageNumber of 2\)/", $output),
                "Fill color not set for page text on page $pageNumber"
            );
        }
    }

    public function testPageLine(): void
    {
        $dompdf = new Dompdf();
        $canvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);
        $canvas->new_page();

        $canvas->page_line(0, 0, 200, 200, [0, 0, 0], 1);

        $output = $canvas->output();
        $this->assertNotSame("", $output);
    }

    public static function textWordSpacingUnicodeProvider(): array
    {
        return [
            // The adjustment between the strings is a plain number, without
            // the NUL bytes of the UTF-16 encoding
            ["A B", "[(\x00A\x00 ) -200 (\x00B)] TJ"],

            // U+0100 followed by U+2013 is encoded as 01 00 20 13, which
            // contains the bytes of an encoded space
            ["Ā–A B", "[(\x01\x00\x20\x13\x00A\x00 ) -200 (\x00B)] TJ"],
        ];
    }

    /**
     * @dataProvider textWordSpacingUnicodeProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('textWordSpacingUnicodeProvider')]
    public function testTextWordSpacingUnicode(string $text, string $expected): void
    {
        $dompdf = new Dompdf();
        $canvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);
        $canvas->new_page();

        $font = $dompdf->getFontMetrics()->getFont("DejaVu Sans");
        $canvas->text(10, 10, $text, $font, 10, [0, 0, 0], 2.0);

        $output = $canvas->output(["compress" => false]);
        $this->assertSame(1, preg_match("/\[\(.*\)\] TJ/s", $output, $matches));
        $this->assertSame($expected, $matches[0]);
    }

    public static function fontSupportsCharProvider(): array
    {
        return [
            // Core fonts
            // ASCII and ISO-8859-1
            ["Helvetica", "A", true],
            ["Helvetica", "{", true],
            ["Helvetica", "Æ", true],
            ["Helvetica", "÷", true],

            // Part of Windows-1252, but not ISO-8859-1
            ["Helvetica", "€", true],
            ["Helvetica", "‚", true],
            ["Helvetica", "ƒ", true],
            ["Helvetica", "„", true],
            ["Helvetica", "…", true],
            ["Helvetica", "†", true],
            ["Helvetica", "‡", true],
            ["Helvetica", "ˆ", true],
            ["Helvetica", "‰", true],
            ["Helvetica", "Š", true],
            ["Helvetica", "‹", true],
            ["Helvetica", "Œ", true],
            ["Helvetica", "Ž", true],
            ["Helvetica", "‘", true],
            ["Helvetica", "’", true],
            ["Helvetica", "“", true],
            ["Helvetica", "”", true],
            ["Helvetica", "•", true],
            ["Helvetica", "–", true],
            ["Helvetica", "—", true],
            ["Helvetica", "˜", true],
            ["Helvetica", "™", true],
            ["Helvetica", "š", true],
            ["Helvetica", "›", true],
            ["Helvetica", "œ", true],
            ["Helvetica", "ž", true],
            ["Helvetica", "Ÿ", true],
            ["Helvetica", "ÿ", true],

            // Unicode outside Windows-1252
            ["Helvetica", "Ā", false],
            ["Helvetica", "↦", false],
            ["Helvetica", "∉", false],
            ["Helvetica", "能", false],

            // DejaVu
            ["DejaVu Sans", "A", true],
            ["DejaVu Sans", "{", true],
            ["DejaVu Sans", "Æ", true],
            ["DejaVu Sans", "÷", true],
            ["DejaVu Sans", "Œ", true],
            ["DejaVu Sans", "—", true],
            ["DejaVu Sans", "↦", true],
            ["DejaVu Sans", "∉", true],
            ["DejaVu Sans", "能", false],
        ];
    }

    /**
     * @dataProvider fontSupportsCharProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('fontSupportsCharProvider')]
    public function testFontSupportsChar(string $font, string $char, bool $expected): void
    {
        $dompdf = new Dompdf();
        $canvas = new CPDF("letter", "portrait", $dompdf);
        $fontFile = $dompdf->getFontMetrics()->getFont($font);

        $this->assertSame($expected, $canvas->font_supports_char($fontFile, $char));
    }

    public function testFontSupportsCharWithoutGlyphTable(): void
    {
        $dompdf = new Dompdf();
        $canvas = new CPDF("letter", "portrait", $dompdf);
        $fontFile = $dompdf->getFontMetrics()->getFont("Helvetica");
        $this->assertTrue($canvas->font_supports_char($fontFile, "A"));

        $pdf = $canvas->get_cpdf();
        unset($pdf->fonts[$fontFile]["C"]);
        $this->assertFalse($canvas->font_supports_char($fontFile, "A"));
        $this->assertTrue($canvas->font_supports_char($fontFile, ""));

        $pdf->fonts[$fontFile]["C"] = false;
        $this->assertFalse($canvas->font_supports_char($fontFile, "A"));
    }

    public static function fontDescriptorFlagsProvider(): array
    {
        return [
            ["DejaVu Serif", "normal", 34],
            ["DejaVu Serif", "italic", 98],
            ["DejaVu Sans", "normal", 32],
            ["DejaVu Sans Mono", "normal", 33],
        ];
    }

    /**
     * @dataProvider fontDescriptorFlagsProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('fontDescriptorFlagsProvider')]
    public function testFontDescriptorFlags(string $family, string $style, int $expected): void
    {
        $dompdf = new Dompdf();
        $dompdf->loadHtml("<p style=\"font-family: '$family'; font-style: $style\">Text</p>");
        $dompdf->render();

        preg_match_all('/\/Flags (\d+)/', $dompdf->output(), $matches);

        $this->assertSame([(string) $expected], array_values(array_unique($matches[1])));
    }

    public function testGetXmpMetadata(): void
    {
        $dompdf = new Dompdf();
        $canvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);

        $canvas->get_cpdf()->addInfo('CreationDate', 'aa20250208195048');
        $canvas->get_cpdf()->addInfo('ModDate', 'aa20250208195048Z');
        $canvas->get_cpdf()->addInfo('Producer', 'Dompdf Tests');

        $data = implode("\n", [
            '<?xpacket begin="﻿" id="W5M0MpCehiHzreSzNTczkc9d"?>',
            '<x:xmpmeta xmlns:x="adobe:ns:meta/">',
            '<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">',
            '',
            '<rdf:Description xmlns:pdfaid="http://www.aiim.org/pdfa/ns/id/" rdf:about="">',
            '<pdfaid:part>3</pdfaid:part>',
            '<pdfaid:conformance>B</pdfaid:conformance>',
            '</rdf:Description>',
            '',
            '<rdf:Description xmlns:dc="http://purl.org/dc/elements/1.1/" rdf:about="">',
            '</rdf:Description>',
            '<rdf:Description xmlns:pdf="http://ns.adobe.com/pdf/1.3/" rdf:about="">',
            '<pdf:Producer>Dompdf Tests</pdf:Producer>',
            '</rdf:Description>',
            '<rdf:Description xmlns:xmp="http://ns.adobe.com/xap/1.0/" rdf:about="">',
            '<xmp:CreateDate>2025-02-08T19:50:48+00:00</xmp:CreateDate>',
            '<xmp:ModifyDate>2025-02-08T19:50:48+00:00</xmp:ModifyDate>',
            '</rdf:Description>',
            '</rdf:RDF>',
            '</x:xmpmeta>',
            '<?xpacket end="w"?>',
        ]);

        $this->assertSame($data, $canvas->get_cpdf()->getXmpMetadata());
    }

    public function testSetAdditionalXmpRdf(): void
    {
        $dompdf = new Dompdf();
        $canvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);

        $canvas->get_cpdf()->addInfo('CreationDate', 'aa20250208195048');
        $canvas->get_cpdf()->addInfo('ModDate', 'aa20250208195048Z');
        $canvas->get_cpdf()->addInfo('Producer', 'Dompdf Tests');
        $additionalXmpRdf = implode("\n", [
            '',
            '<rdf:Description rdf:about="" xmlns:zf="urn:ferd:pdfa:CrossIndustryDocument:invoice:1p0#">',
            '  <zf:DocumentType>INVOICE</zf:DocumentType>',
            '  <zf:DocumentFileName>ZUGFeRD-invoice.xml</zf:DocumentFileName>',
            '  <zf:Version>1.0</zf:Version>',
            '  <zf:ConformanceLevel>BASIC</zf:ConformanceLevel>',
            '</rdf:Description>',
        ]);

        $canvas->get_cpdf()->setAdditionalXmpRdf($additionalXmpRdf);

        $data = implode("\n", [
            '<?xpacket begin="﻿" id="W5M0MpCehiHzreSzNTczkc9d"?>',
            '<x:xmpmeta xmlns:x="adobe:ns:meta/">',
            '<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">',
            '',
            '<rdf:Description xmlns:pdfaid="http://www.aiim.org/pdfa/ns/id/" rdf:about="">',
            '<pdfaid:part>3</pdfaid:part>',
            '<pdfaid:conformance>B</pdfaid:conformance>',
            '</rdf:Description>',
            '',
            '<rdf:Description xmlns:dc="http://purl.org/dc/elements/1.1/" rdf:about="">',
            '</rdf:Description>',
            '<rdf:Description xmlns:pdf="http://ns.adobe.com/pdf/1.3/" rdf:about="">',
            '<pdf:Producer>Dompdf Tests</pdf:Producer>',
            '</rdf:Description>',
            '<rdf:Description xmlns:xmp="http://ns.adobe.com/xap/1.0/" rdf:about="">',
            '<xmp:CreateDate>2025-02-08T19:50:48+00:00</xmp:CreateDate>',
            '<xmp:ModifyDate>2025-02-08T19:50:48+00:00</xmp:ModifyDate>',
            '</rdf:Description>',
            '<rdf:Description rdf:about="" xmlns:zf="urn:ferd:pdfa:CrossIndustryDocument:invoice:1p0#">',
            '  <zf:DocumentType>INVOICE</zf:DocumentType>',
            '  <zf:DocumentFileName>ZUGFeRD-invoice.xml</zf:DocumentFileName>',
            '  <zf:Version>1.0</zf:Version>',
            '  <zf:ConformanceLevel>BASIC</zf:ConformanceLevel>',
            '</rdf:Description>',
            '</rdf:RDF>',
            '</x:xmpmeta>',
            '<?xpacket end="w"?>',
        ]);

        $this->assertSame($data, $canvas->get_cpdf()->getXmpMetadata());
    }

    public function testFontWithoutSpaceGlyph(): void
    {
        $dir = sys_get_temp_dir() . "/dompdf_test_" . uniqid();
        $this->directories[] = $dir;
        mkdir($dir);

        // Create a font that only provides the glyphs A to F
        $fontPath = "$dir/nospace.ttf";
        touch($fontPath);
        $font = Font::load(realpath(__DIR__ . "/../../lib/fonts/DejaVuSans.ttf"));
        $font->parse();
        $font->setSubset(range(65, 70));
        $font->reduce();
        $font->open($fontPath, BinaryStream::modeReadWrite);
        $font->encode(["OS/2"]);
        $font->close();

        $dompdf = new Dompdf([
            "fontDir" => $dir,
            "fontCache" => $dir,
            "chroot" => $dir,
        ]);
        $dompdf->loadHtml('
            <style>@font-face { font-family: "nospace"; src: url("file://' . $fontPath . '"); }</style>
            <p style="font-family: nospace">ABC DEF</p>
        ');

        set_error_handler(function (int $severity, string $message, string $file, int $line) {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            $dompdf->render();
            $output = $dompdf->output();
        } finally {
            restore_error_handler();
        }

        $this->assertNotSame("", $output);
    }

    /**
     * Copy DejaVu Sans to a new temporary directory and return the path of
     * the font (without extension).
     */
    private function copyFont(string $dir): string
    {
        $fontDir = realpath(__DIR__ . "/../../lib/fonts");
        copy("$fontDir/DejaVuSans.ttf", "$dir/font.ttf");
        copy("$fontDir/DejaVuSans.ufm", "$dir/font.ufm");

        return "$dir/font";
    }

    private function removeDirectory(string $dir): void
    {
        array_map("unlink", glob("$dir/*"));
        rmdir($dir);
    }

    public function testTruncatedMetricsFileIsNotCached(): void
    {
        $dir = sys_get_temp_dir() . "/dompdf_test_" . uniqid();
        mkdir($dir);

        try {
            $font = $this->copyFont($dir);
            $metrics = file_get_contents("$font.ufm");
            $header = substr($metrics, 0, strpos($metrics, "StartCharMetrics"));
            file_put_contents("$font.ufm", $header);

            $options = ["fontDir" => $dir, "fontCache" => $dir];
            $canvas = new CPDF([0, 0, 200, 200], "portrait", new Dompdf($options));
            $this->assertFalse($canvas->font_supports_char($font, "a"));

            // Once the metrics file is restored the font must be usable
            file_put_contents("$font.ufm", $metrics);

            $canvas = new CPDF([0, 0, 200, 200], "portrait", new Dompdf($options));
            $this->assertTrue($canvas->font_supports_char($font, "a"));
        } finally {
            $this->removeDirectory($dir);
        }
    }

    public function testIncompleteMetricsCacheIsRegenerated(): void
    {
        $dir = sys_get_temp_dir() . "/dompdf_test_" . uniqid();
        mkdir($dir);

        try {
            $font = $this->copyFont($dir);
            $options = ["fontDir" => $dir, "fontCache" => $dir];
            $canvas = new CPDF([0, 0, 200, 200], "portrait", new Dompdf($options));
            $this->assertTrue($canvas->font_supports_char($font, "a"));

            // Strip the glyph metrics from the cache entry, but keep the version
            $cacheFile = "$font.ufm.json";
            $cache = json_decode(file_get_contents($cacheFile), true);
            unset($cache["C"]);
            file_put_contents($cacheFile, json_encode($cache));

            $canvas = new CPDF([0, 0, 200, 200], "portrait", new Dompdf($options));
            $this->assertTrue($canvas->font_supports_char($font, "a"));
        } finally {
            $this->removeDirectory($dir);
        }
    }

    public static function ellipsePaintingOperatorProvider(): array
    {
        return [
            "fill and close-stroke" => [true, true, true, " b"],
            "fill and open-stroke" => [false, true, true, " B"],
            "fill only" => [true, true, false, " f"],
            "close-stroke only" => [true, false, true, " s"],
            "open-stroke only" => [false, false, true, " S"],
            "neither fill nor stroke" => [true, false, false, ""],
        ];
    }

    /**
     * @dataProvider ellipsePaintingOperatorProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('ellipsePaintingOperatorProvider')]
    public function testEllipsePaintingOperator(bool $close, bool $fill, bool $stroke, string $expectedOperator): void
    {
        $dompdf = new Dompdf();
        $canvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);
        $canvas->get_cpdf()->ellipse(50, 50, 10, 0, 0, 4, 0, 360, $close, $fill, $stroke);

        $output = $canvas->output(["compress" => false]);
        $this->assertSame(1, preg_match("/ c([^\n]*)\nendstream/", $output, $matches));
        $this->assertSame($expectedOperator, $matches[1]);
    }

    public function testFilledEllipseEmitsFillOnly(): void
    {
        $dompdf = new Dompdf();
        $canvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);
        $canvas->get_cpdf()->filledEllipse(50, 50, 10);

        $output = $canvas->output(["compress" => false]);
        $this->assertSame(1, preg_match("/ c([^\n]*)\nendstream/", $output, $matches));
        $this->assertSame(" f", $matches[1]);
    }

    public function testCircleEmitsSingleValidPaintingOperator(): void
    {
        $dompdf = new Dompdf();
        $filledCanvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);
        $filledCanvas->circle(50, 50, 10, [0, 0, 0], null, [], true);

        $filledOutput = $filledCanvas->output(["compress" => false]);
        $this->assertGreaterThan(0, preg_match_all("/ c([^\n]*)/", $filledOutput, $filledMatches));
        $this->assertSame(" f", end($filledMatches[1]));

        $strokedCanvas = new CPDF([0, 0, 200, 200], "portrait", $dompdf);
        $strokedCanvas->circle(50, 50, 10, [0, 0, 0], 1, [], false);

        $strokedOutput = $strokedCanvas->output(["compress" => false]);
        $this->assertGreaterThan(0, preg_match_all("/ c([^\n]*)/", $strokedOutput, $strokedMatches));
        $this->assertSame(" s", end($strokedMatches[1]));
    }

    public function testDiscListBulletProducesValidContentStream(): void
    {
        $dompdf = new Dompdf();
        $dompdf->loadHtml('<ul><li>Item</li></ul>');
        $dompdf->render();

        $output = $dompdf->output(["compress" => false]);
        $this->assertSame(0, preg_match("/ c f [sS]/", $output));
        $this->assertSame(1, preg_match("/ c f\n/", $output));
    }
}
