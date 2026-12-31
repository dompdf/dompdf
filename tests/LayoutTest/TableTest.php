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

    public static function columnWidthProvider(): array
    {
        $row = '<tr><td id="a">A</td><td id="b">B</td></tr>';
        $titleRow = '<tr><td colspan="2">Title</td></tr>';

        return [
            "percentages" => [
                'width: 400pt',
                '<colgroup><col style="width: 75%"><col style="width: 25%"></colgroup>' . $row,
                [300, 100]
            ],
            "lengths" => [
                '',
                '<colgroup><col style="width: 100pt"><col style="width: 50pt"></colgroup>' . $row,
                [100, 50]
            ],
            "width attribute without column group" => [
                '',
                '<col width="100pt"><col width="50pt">' . $row,
                [100, 50]
            ],
            "stylesheet" => [
                '',
                '<colgroup><col class="wide"><col class="narrow"></colgroup>' . $row,
                [120, 40]
            ],
            "remaining width goes to column without width" => [
                'width: 400pt',
                '<colgroup><col><col style="width: 100pt"></colgroup>' . $row,
                [300, 100]
            ],
            "span on column" => [
                '',
                '<colgroup><col span="2" style="width: 80pt"></colgroup>' . $row,
                [80, 80]
            ],
            "span on column group" => [
                '',
                '<colgroup span="2" style="width: 80pt"></colgroup>' . $row,
                [80, 80]
            ],
            "column overrides width of column group" => [
                '',
                '<colgroup span="5" style="width: 80pt"><col><col style="width: 30pt"></colgroup>' . $row,
                [80, 30]
            ],
            "hidden column" => [
                '',
                '<col style="display: none; width: 90pt"><col style="width: 30pt"><col style="width: 40pt">' . $row,
                [30, 40]
            ],
            "columns without cells" => [
                '',
                '<col style="width: 80pt"><col style="width: 30pt"><col style="width: 300pt" span="999999999">' . $row,
                [80, 30]
            ],
            "invalid span and width" => [
                'width: 400pt',
                '<col span="-3" width="-20"><col span="x" width="100pt">' . $row,
                [300, 100]
            ],
            "padding is part of the column" => [
                '',
                '<style>td { padding: 0 10pt; }</style><col width="100pt"><col width="50pt">' . $row,
                [100, 50]
            ],
            "border spacing is not part of the column" => [
                'border-collapse: separate; border-spacing: 10pt',
                '<col width="100pt"><col width="50pt">' . $row,
                [100, 50]
            ],
            "wider cell expands the column" => [
                '',
                '<col width="50pt"><col width="50pt">'
                    . '<tr><td id="a" style="width: 90pt">A</td><td id="b" style="width: 10pt">B</td></tr>',
                [90, 50]
            ],
            "percentage of cell is preferred over length of column" => [
                'width: 400pt',
                '<col width="50pt"><col>'
                    . '<tr><td id="a" style="width: 50%">A</td><td id="b" style="width: 50%">B</td></tr>',
                [200, 200]
            ],
            "fixed layout with cell spanning column without width" => [
                'width: 400pt; table-layout: fixed',
                '<col width="100pt"><col><col>'
                    . '<tr><td colspan="2">Title</td><td>C</td></tr>'
                    . '<tr><td id="a">A</td><td id="b">B</td><td>C</td></tr>',
                [100, 150]
            ],
            "fixed layout with short first row" => [
                'width: 400pt; table-layout: fixed',
                '<col><col><col width="100pt">'
                    . '<tr><td>Title</td></tr>'
                    . '<tr><td id="a">A</td><td id="b">B</td><td>C</td></tr>',
                [150, 150]
            ],
            "fixed layout with spanning first row" => [
                'width: 400pt; table-layout: fixed',
                '<col width="10%"><col width="90%">' . $titleRow . $row,
                [40, 360]
            ],
            "fixed layout with lengths" => [
                'width: 400pt; table-layout: fixed',
                '<col width="100pt"><col>' . $row,
                [100, 300]
            ],
            "fixed layout prefers column over cell" => [
                'width: 400pt; table-layout: fixed',
                '<col width="25%"><col width="75%">'
                    . '<tr><td id="a" style="width: 75%">A</td><td id="b" style="width: 25%">B</td></tr>',
                [100, 300]
            ]
        ];
    }

    /**
     * @dataProvider columnWidthProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('columnWidthProvider')]
    public function testColumnWidth(string $tableStyle, string $content, array $expected): void
    {
        [$boxes] = $this->render(<<<HTML
<!DOCTYPE html>
<html>
<head>
<style>
    table { border-collapse: collapse; }
    td { padding: 0; }
    col.wide { width: 120pt; }
    col.narrow { width: 40pt; }
</style>
</head>
<body>
<table style="$tableStyle">$content</table>
</body>
</html>
HTML
        );

        $this->assertEqualsWithDelta($expected[0], $boxes["a"]["w"], 0.01);
        $this->assertEqualsWithDelta($expected[1], $boxes["b"]["w"], 0.01);
    }

    public function testColumnWidthIsKeptAcrossPages(): void
    {
        [$boxes] = $this->render(<<<HTML
<!DOCTYPE html>
<html>
<head>
<style>
    @page { size: 500pt 500pt; margin: 0; }
    table { border-collapse: collapse; }
    td { padding: 0; }
</style>
</head>
<body>
<div style="height: 300pt"></div>
<table style="width: 400pt">
    <colgroup><col style="width: 75%"><col style="width: 25%"></colgroup>
    <tr><td id="a" style="height: 300pt">A</td><td>B</td></tr>
    <tr><td id="c" style="height: 300pt">C</td><td>D</td></tr>
</table>
</body>
</html>
HTML
        );

        $this->assertEqualsWithDelta(300, $boxes["a"]["w"], 0.01);
        $this->assertEqualsWithDelta(300, $boxes["c"]["w"], 0.01);
    }

    public function testColumnWidthInRepeatedHeader(): void
    {
        $widths = [];

        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame) use (&$widths) {
                    $node = $frame->get_node();

                    if ($node instanceof DOMElement && $node->getAttribute("class") === "nested") {
                        $widths[] = $frame->get_border_box()["w"];
                    }
                }
            ]
        ]);
        $dompdf->loadHtml(<<<HTML
<!DOCTYPE html>
<html>
<head>
<style>
    @page { size: 500pt 500pt; margin: 0; }
    table { border-collapse: collapse; }
    td { padding: 0; }
</style>
</head>
<body>
<table>
    <thead>
        <tr><td>
            <table>
                <col style="width: 150pt"><col style="width: 50pt">
                <tr><td class="nested">A</td><td>B</td></tr>
            </table>
        </td></tr>
    </thead>
    <tbody>
        <tr><td style="height: 300pt">C</td></tr>
        <tr><td style="height: 300pt">D</td></tr>
    </tbody>
</table>
</body>
</html>
HTML
        );
        $dompdf->render();

        $this->assertCount(2, $widths);
        $this->assertEqualsWithDelta(150, $widths[0], 0.01);
        $this->assertEqualsWithDelta(150, $widths[1], 0.01);
    }
}
