<?php
namespace Dompdf\Tests\LayoutTest;

use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\FrameDecorator\Text;
use Dompdf\Tests\TestCase;

class MissingTableTest extends TestCase
{
    /**
     * Get the positions of all text in the document, indexed by text.
     */
    private function getTextPositions(string $body): array
    {
        $positions = [];

        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame) use (&$positions) {
                    if ($frame instanceof Text && trim($frame->get_text()) !== "") {
                        [$x, $y] = $frame->get_position();
                        $positions[trim($frame->get_text())] = [round($x, 4), round($y, 4)];
                    }
                }
            ]
        ]);

        $dompdf->loadHtml(<<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
    @page {
        size: 400pt 300pt;
        margin: 0;
    }

    table {
        border-spacing: 0;
    }

    .inline-table { display: inline-table; }
    .table { display: table; }
    .group { display: table-row-group; }
    .row { display: table-row; }
    .cell { display: table-cell; padding: 2pt; }
    .left { float: left; }
    .absolute { position: absolute; top: 50pt; left: 60pt; }
</style>
</head>
<body>$body</body>
</html>
HTML
        );
        $dompdf->render();

        return $positions;
    }

    public static function missingTableProvider(): array
    {
        $rows = "<tr><td>A long cell</td><td>B</td></tr><tr><td>C</td><td>D</td></tr>";
        $cells = "<div class='cell'>A</div> <div class='cell'>B</div>";

        return [
            "cells" => [
                "<div>$cells</div>",
                "<div><div class='table'><div class='row'>$cells</div></div></div>"
            ],
            "rows and row groups" => [
                "<div>
                    <div class='row'>$cells</div>
                    <div class='group'><div class='row'><div class='cell'>C</div></div></div>
                </div>",
                "<div><div class='table'>
                    <div class='group'><div class='row'>$cells</div></div>
                    <div class='group'><div class='row'><div class='cell'>C</div></div></div>
                </div></div>"
            ],
            "cells separated by other content" => [
                "<div>$cells Text <div class='cell'>C</div><p>Paragraph</p></div>",
                "<div><div class='table'><div class='row'>$cells</div></div> Text
                    <div class='table'><div class='row'><div class='cell'>C</div></div></div><p>Paragraph</p></div>"
            ],
            "cells in inline parent" => [
                "<p>Before <span>$cells</span> after</p>",
                "<p>Before <span><span class='inline-table'><span class='row'>$cells</span></span></span> after</p>"
            ],
            "cells in cell" => [
                "<table><tr><td>Outer $cells</td></tr></table>",
                "<table><tr><td>Outer <table><tr>$cells</tr></table></td></tr></table>"
            ],
            "block table" => [
                "<table style='display: block;'>$rows</table>",
                "<div><table>$rows</table></div>"
            ],
            "inline table" => [
                "Before <table style='display: inline;'>$rows</table> after",
                "Before <table class='inline-table'>$rows</table> after"
            ],
            "block row group" => [
                "<table><tbody style='display: block;'>$rows</tbody></table>",
                "<table><tr><td style='padding: 0;'><table>$rows</table></td></tr></table>"
            ],
            "block row" => [
                "<table><tr style='display: block;'><td>A</td><td>B</td></tr></table>",
                "<table><tr><td style='padding: 0;'><table><tr><td>A</td><td>B</td></tr></table></td></tr></table>"
            ],
            "row group as cell" => [
                "<table><tr><td>A</td><td class='group'>B</td></tr></table>",
                "<table><tr><td>A</td><td style='padding: 0; vertical-align: top;'>B</td></tr></table>"
            ],
            "floated cell" => [
                "<div class='cell left'>A</div> Text",
                "<div class='left' style='padding: 2pt;'>A</div> Text"
            ],
            "absolutely positioned row" => [
                "<div class='row absolute'>$cells</div> Text",
                "<div class='absolute'><div class='table'><div class='row'>$cells</div></div></div> Text"
            ]
        ];
    }

    /**
     * @dataProvider missingTableProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('missingTableProvider')]
    public function testMissingTable(string $body, string $equivalentBody): void
    {
        $positions = $this->getTextPositions($body);

        $this->assertNotEmpty($positions);
        $this->assertSame($this->getTextPositions($equivalentBody), $positions);
    }
}
