<?php

namespace Dompdf\Tests\Renderer;

use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Dompdf\Tests\TestCase;

class ListBulletTest extends TestCase
{
    public static function markerTextProvider(): array
    {
        $items = function (int $count): string {
            return str_repeat("<li></li>", $count);
        };

        return [
            "decimal" => ["decimal", "<ol>{$items(3)}</ol>", ["1.", "2.", "3."]],
            "leading zero, fewer than 10 items" => [
                "decimal-leading-zero",
                "<ol>{$items(3)}</ol>",
                ["01.", "02.", "03."]
            ],
            "leading zero, 10 items" => [
                "decimal-leading-zero",
                "<ol>{$items(10)}</ol>",
                ["01.", "02.", "03.", "04.", "05.", "06.", "07.", "08.", "09.", "10."]
            ],
            "leading zero, start value" => [
                "decimal-leading-zero",
                "<ol start=\"9\">{$items(2)}</ol>",
                ["09.", "10."]
            ],
            "leading zero, zero and negative values" => [
                "decimal-leading-zero",
                "<ol start=\"-1\">{$items(3)}</ol>",
                ["-1.", "00.", "01."]
            ],
            "leading zero, no list element" => [
                "decimal-leading-zero",
                "<div><p style=\"display: list-item\"></p></div>",
                ["01."]
            ]
        ];
    }

    /**
     * @dataProvider markerTextProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('markerTextProvider')]
    public function testMarkerText(string $type, string $list, array $expected): void
    {
        $this->assertSame($expected, $this->renderMarkers($type, $list));
    }

    public function testLeadingZeroPadsToWidestItemCount(): void
    {
        $markers = $this->renderMarkers("decimal-leading-zero", "<ol>" . str_repeat("<li></li>", 100) . "</ol>");

        $this->assertCount(100, $markers);
        $this->assertSame(["001.", "010.", "100."], [$markers[0], $markers[9], $markers[99]]);
    }

    /**
     * Render the list and return the text of its markers.
     */
    private function renderMarkers(string $type, string $list): array
    {
        $dompdf = new Dompdf();
        $canvas = new class("a4", "portrait", $dompdf) extends CPDF {
            public $texts = [];

            public function text($x, $y, $text, $font, $size, $color = [0, 0, 0], $word_space = 0.0, $char_space = 0.0, $angle = 0.0)
            {
                $this->texts[] = $text;
            }
        };

        $dompdf->setCanvas($canvas);
        $dompdf->loadHtml("<style>* { list-style-type: $type; }</style>$list");
        $dompdf->render();

        return $canvas->texts;
    }
}
