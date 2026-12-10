<?php
namespace Dompdf\Tests\LayoutTest;

use DOMElement;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\Tests\TestCase;

class TableTest extends TestCase
{
    /**
     * Render the document and collect the border boxes of all elements with
     * an `id` attribute, as well as the cellmap row indices of all cells.
     *
     * @return array{array<string, array>, array<string, int[]>}
     */
    private function render(string $html): array
    {
        $boxes = [];
        $rows = [];

        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame, Canvas $canvas) use (&$boxes, &$rows) {
                    $node = $frame->get_node();

                    if (!($node instanceof DOMElement) || !$node->hasAttribute("id")) {
                        return;
                    }

                    $id = $node->getAttribute("id");
                    $boxes[$id] = $frame->get_border_box();

                    if ($frame->get_style()->display === "table-cell") {
                        $cellmap = $frame->get_parent()->get_parent()->get_parent()->get_cellmap();
                        $rows[$id] = array_values($cellmap->get_spanned_cells($frame)["rows"]);
                    }
                }
            ]
        ]);

        $dompdf->loadHtml($html);
        $dompdf->render();

        return [$boxes, $rows];
    }

    public function testRowspanPastLastRowIsClamped(): void
    {
        [$boxes, $rows] = $this->render(<<<HTML
<!DOCTYPE html>
<html>
<body>
<table id="t1" border="1" cellpadding="0" cellspacing="0">
    <tr><td id="c1" rowspan="2">dompdf</td></tr>
</table>
<table id="t2" border="1" cellpadding="0" cellspacing="0">
    <tr><td id="c2">dompdf</td></tr>
</table>
</body>
</html>
HTML
        );

        $this->assertSame([0], $rows["c1"]);

        // The table and cell are laid out as if there were no excess rowspan,
        // so the bottom border of the table is drawn below the cell
        $this->assertEqualsWithDelta($boxes["t2"]["h"], $boxes["t1"]["h"], 0.01);
        $this->assertEqualsWithDelta($boxes["c2"]["h"], $boxes["c1"]["h"], 0.01);
        $this->assertGreaterThanOrEqual(
            $boxes["c1"]["y"] + $boxes["c1"]["h"],
            $boxes["t1"]["y"] + $boxes["t1"]["h"]
        );
    }

    public function testRowspanDoesNotCrossRowGroups(): void
    {
        [$boxes, $rows] = $this->render(<<<HTML
<!DOCTYPE html>
<html>
<body>
<table border="1" cellpadding="0" cellspacing="0">
    <tbody>
        <tr><td id="a" rowspan="3">A</td><td id="b">B</td></tr>
        <tr><td id="c">C</td></tr>
    </tbody>
    <tbody>
        <tr><td id="d">D</td><td id="e">E</td></tr>
    </tbody>
</table>
</body>
</html>
HTML
        );

        $this->assertSame([0, 1], $rows["a"]);
        $this->assertSame([2], $rows["d"]);

        // The cell in the second row group starts in the first column
        $this->assertEqualsWithDelta($boxes["a"]["x"], $boxes["d"]["x"], 0.01);
        $this->assertEqualsWithDelta($boxes["b"]["x"], $boxes["e"]["x"], 0.01);
    }

    public function testRowspanWithinRowGroupIsKept(): void
    {
        [, $rows] = $this->render(<<<HTML
<!DOCTYPE html>
<html>
<body>
<table>
    <tr><td id="a" rowspan="2">A</td><td>B</td></tr>
    <tr><td>C</td></tr>
    <tr><td id="d">D</td></tr>
</table>
</body>
</html>
HTML
        );

        $this->assertSame([0, 1], $rows["a"]);
        $this->assertSame([2], $rows["d"]);
    }
}
