<?php
namespace Dompdf\Tests\Renderer;

use Dompdf\Dompdf;
use Dompdf\Tests\TestCase;

class TableCellTest extends TestCase
{
    private const WHITE = 0xffffff;
    private const BORDER = 0x008000;
    private const BORDER_ON_WHITE = 0x80c080;
    private const BORDER_ON_A = 0x809200;
    private const A = 0xffa500;
    private const B = 0x87ceeb;
    private const C = 0xffff00;
    private const D = 0xffc0cb;

    /**
     * The cells are 40pt x 40pt and start at 10pt, 10pt. The borders are 8pt
     * wide. With a dashed border, the gaps are from 22pt to 38pt and from 62pt
     * to 78pt.
     */
    public static function collapsedBackgroundProvider(): array
    {
        $table = '<tr><td class="a"></td><td class="b"></td></tr><tr><td class="c"></td><td class="d"></td></tr>';
        $colspan = '<tr><td class="a"></td><td class="b"></td></tr><tr><td class="c" colspan="2"></td></tr>';
        $rowspan = '<tr><td class="a"></td><td class="b" rowspan="2"></td></tr><tr><td class="c"></td></tr>';

        return [
            "adjacent cells" => [$table, "", [
                // Gap in the left border of the table
                [8, 30, self::WHITE],
                [12, 30, self::A],
                // Gap between A and B
                [48, 30, self::A],
                [52, 30, self::B],
                // Gap between A and C
                [30, 48, self::A],
                [30, 52, self::C],
                // Gap between C and D, B and D
                [48, 70, self::C],
                [52, 70, self::D],
                [70, 48, self::B],
                [70, 52, self::D],
                // Gap in the right border of the table
                [88, 70, self::D],
                [92, 70, self::WHITE]
            ]],
            "double" => [$table, "td { border-style: double; }", [
                [50, 25, self::B],
                [49, 25, self::A],
                [30, 49, self::A],
                [30, 50, self::C]
            ]],
            "semi-transparent" => [$table, "td { border: 8pt solid rgba(0, 128, 0, 0.5); }", [
                [8, 30, self::BORDER_ON_WHITE],
                [12, 30, self::BORDER_ON_A],
                [48, 30, self::BORDER_ON_A]
            ]],
            // The left border of B ends below the top border of C, which is
            // thinner. The background of C must not cover that end
            "solid with different widths" => [$colspan, "td { border: 2pt solid green; } .b { border-width: 8pt; }", [
                [48, 53, self::BORDER],
                [30, 53, self::WHITE],
                [30, 55, self::C]
            ]],
            "solid and dashed on different sides" => [$table, ".a { border-right-style: solid; }", [
                [12, 30, self::A],
                [30, 12, self::A],
                [48, 30, self::BORDER],
                [52, 30, self::BORDER],
                [30, 48, self::A]
            ]],
            // The top border of C is solid below A and dashed below B
            "solid and dashed on the same side" => [$colspan, ".a { border-bottom-style: solid; }", [
                [30, 48, self::BORDER],
                [30, 52, self::BORDER],
                [70, 48, self::B],
                [70, 52, self::WHITE],
                [70, 56, self::C]
            ]],
            // The left border of B is drawn before the background of C
            "rowspan" => [$rowspan, "", [
                [48, 58, self::BORDER],
                [48, 70, self::WHITE],
                [52, 70, self::B],
                [30, 52, self::C],
                [30, 88, self::C]
            ]],
            // The borders of B and C are drawn before the background of A
            "positioned cell" => [$table, ".a { position: relative; }", [
                [12, 30, self::A],
                [48, 42, self::BORDER],
                [42, 48, self::BORDER]
            ]],
            "positioned row" => [$table, "tr:first-child { position: relative; }", [
                [48, 30, self::A],
                [42, 48, self::BORDER],
                [58, 48, self::BORDER]
            ]]
        ];
    }

    /**
     * @dataProvider collapsedBackgroundProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('collapsedBackgroundProvider')]
    public function testBackgroundWithCollapsedBorders(string $rows, string $css, array $expected): void
    {
        $dompdf = new Dompdf(["pdfBackend" => "GD", "dpi" => 72]);
        $dompdf->loadHtml(
            "<!DOCTYPE html><style>@page { size: 100pt 100pt; margin: 6pt; } body { margin: 0; }
            table { border-collapse: collapse; }
            td { width: 32pt; height: 32pt; padding: 0; border: 8pt dashed green; }
            .a { background-color: orange; } .b { background-color: skyblue; }
            .c { background-color: yellow; } .d { background-color: pink; }
            $css</style><table>$rows</table>"
        );
        $dompdf->render();
        $image = imagecreatefromstring($dompdf->output());
        $actual = [];

        foreach ($expected as [$x, $y]) {
            $actual[] = [$x, $y, imagecolorat($image, $x, $y) & 0xffffff];
        }

        $hex = function (array $pixel) {
            return vsprintf("%d, %d: #%06x", $pixel);
        };
        $this->assertSame(array_map($hex, $expected), array_map($hex, $actual));
    }
}
