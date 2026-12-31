<?php

namespace Dompdf\Tests\Renderer;

use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Dompdf\Tests\TestCase;

class TextTest extends TestCase
{
    private function decorationOffset(string $html): float
    {
        $dompdf = new Dompdf();
        $canvas = new class("letter", "portrait", $dompdf) extends CPDF {
            public $baseline;
            public $lineTop;

            public function text($x, $y, $text, $font, $size, $color = [0, 0, 0], $word_space = 0.0, $char_space = 0.0, $angle = 0.0)
            {
                parent::text($x, $y, $text, $font, $size, $color, $word_space, $char_space, $angle);
                $this->baseline = $y + $this->get_font_baseline($font, $size);
            }

            public function line($x1, $y1, $x2, $y2, $color, $width, $style = [], $cap = "butt")
            {
                $this->lineTop = $y1 - $width / 2;
            }
        };
        $dompdf->setCanvas($canvas);
        $dompdf->loadHtml($html);
        $dompdf->render();

        $this->assertNotNull($canvas->baseline);
        $this->assertNotNull($canvas->lineTop);
        return $canvas->lineTop - $canvas->baseline;
    }

    /**
     * @dataProvider underlineOffsetProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('underlineOffsetProvider')]
    public function testUnderlineOffset(string $html, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, $this->decorationOffset($html), 0.001);
    }

    public static function underlineOffsetProvider(): array
    {
        return [
            ['<u style="text-underline-offset: 0">A</u>', 0],
            ['<u style="text-underline-offset: -2pt">A</u>', -2],
            ['<u style="text-underline-offset: 8px">A</u>', 6],
            ['<div style="font-size: 20pt; text-underline-offset: 0.25em"><u style="font-size: 10pt">A</u></div>', 5],
            ['<div style="font-size: 20pt; text-underline-offset: 25%"><u style="font-size: 10pt">A</u></div>', 2.5],
            ['<u style="font-size: 20pt; text-underline-offset: 25%"><span style="font-size: 10pt; text-underline-offset: 9pt">A</span></u>', 5],
        ];
    }

    public function testAutoAndOtherDecorationsKeepTheirPosition(): void
    {
        $default = $this->decorationOffset('<u>A</u>');
        $this->assertSame($default, $this->decorationOffset('<u style="text-underline-offset: auto">A</u>'));
        $this->assertSame($default, $this->decorationOffset('<u style="text-underline-offset: invalid">A</u>'));

        foreach (["overline", "line-through"] as $line) {
            $this->assertSame(
                $this->decorationOffset("<span style='text-decoration: $line'>A</span>"),
                $this->decorationOffset("<span style='text-decoration: $line; text-underline-offset: 8pt'>A</span>")
            );
        }
    }
}
