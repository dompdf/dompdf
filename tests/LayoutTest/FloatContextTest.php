<?php
namespace Dompdf\Tests\LayoutTest;

use DOMElement;
use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\Tests\TestCase;

class FloatContextTest extends TestCase
{
    private const FLOAT_LEFT = '<b style="float: left; width: 50pt; height: 60pt;"></b>';
    private const FLOAT_RIGHT = '<b style="float: right; width: 50pt; height: 60pt;"></b>';
    private const TARGET = '<div class="target">one<br>two</div>';

    public static function isolatedFloatProvider(): array
    {
        $contexts = [
            "fixed" => ['<div style="position: fixed; top: 0; width: 100%;">%s</div>', 0],
            "fixed, bottom" => ['<div style="position: fixed; bottom: 0; width: 100%;">%s</div>', 0],
            "absolute" => ['<div style="position: absolute; top: 0; width: 100%;">%s</div>', 0],
            "absolute, nested block" => ['<div style="position: absolute; width: 100%;"><div>%s</div></div>', 0],
            "table cell" => ['<table><tr><td>%s</td></tr></table>', 60],
            "nested table" => ['<table><tr><td><table><tr><td>%s</td></tr></table></td></tr></table>', 60],
            "table cell, nested block" => ['<table><tr><td><div>%s</div></td></tr></table>', 60],
        ];
        $cases = [];

        foreach ($contexts as $name => [$html, $y]) {
            foreach (["left" => self::FLOAT_LEFT, "right" => self::FLOAT_RIGHT] as $side => $float) {
                $content = str_replace("%s", $float, $html) . self::TARGET;
                $cases["$name, $side"] = [$content, $y];
            }
        }

        return $cases;
    }

    /**
     * @dataProvider isolatedFloatProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('isolatedFloatProvider')]
    public function testFloatDoesNotAffectContentOutsideOfItsContext(string $html, float $y): void
    {
        $lines = $this->render($html)["lines"];

        $this->assertSame([1, 1], array_column($lines, "page"));
        $this->assertLine(0, 200, $y, $lines[0]);
        $this->assertLine(0, 200, $y + 12, $lines[1]);
    }

    public static function footerProvider(): array
    {
        $footer = '<div style="position: fixed; bottom: 0; width: 100%;">'
            . '<div style="float: left; width: 50%;">Page</div>'
            . '<div style="float: right;">1</div></div>';

        return [
            "footer before table" => [$footer, ""],
            "footer after table" => ["", $footer]
        ];
    }

    /**
     * @dataProvider footerProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('footerProvider')]
    public function testFixedFooterWithFloatsDoesNotAffectTable(string $before, string $after): void
    {
        $table = '<table>' . str_repeat('<tr><td class="target">one<br>two</td></tr>', 10) . '</table>';
        $expected = $this->render($table);

        $this->assertSame(2, $expected["pages"]);
        $this->assertCount(20, $expected["lines"]);
        $this->assertEquals($expected, $this->render($before . $table . $after));
    }

    public function testFloatDoesNotAffectAdjacentCell(): void
    {
        $lines = $this->render(
            '<table><tr><td style="width: 100pt;"><div style="float: right;">test</div></td>'
            . '<td style="width: 60pt; vertical-align: top;" class="target">one<br>two</td></tr></table>'
        )["lines"];

        $this->assertLine(0, 60, 0, $lines[0]);
        $this->assertLine(0, 60, 12, $lines[1]);
    }

    public function testFloatDoesNotAffectAbsolutelyPositionedContent(): void
    {
        $lines = $this->render(
            self::FLOAT_LEFT . '<div style="position: absolute; top: 24pt; left: 0; width: 100pt;">'
            . self::TARGET . '</div>'
        )["lines"];

        $this->assertLine(0, 100, 24, $lines[0]);
        $this->assertLine(0, 100, 36, $lines[1]);
    }

    public function testClearIgnoresFloatInOtherContext(): void
    {
        $lines = $this->render(
            '<div style="position: absolute; top: 0;">' . self::FLOAT_LEFT . '</div>'
            . '<div>zero</div><div class="target" style="clear: both;">one</div>'
        )["lines"];

        $this->assertLine(0, 200, 12, $lines[0]);
    }

    public static function rowHeightProvider(): array
    {
        $cell = '<td><div style="float: left; width: 50pt; height: %dpt;"></div>text</td>';
        $table = "<table><tr>$cell</tr></table>";
        $padded = str_replace("<table>", '<table style="padding: 10pt;">', $table);
        $paddedCell = str_replace("<td>", '<td class="target" style="padding: 10pt;">', $table);
        $nested = str_replace("<td>", "<td class=\"other\">", $table);
        $nested = "<table><tr><td class=\"target\"><div style=\"height: 50pt;\"></div>$nested</td></tr></table>";

        return [
            "fits" => [$table, 100, 100],
            "fills page" => [$table, 200, 200],
            "exceeds page" => [$table, 201, 12],
            "fills page with table padding" => [$padded, 180, 180],
            "exceeds page with table padding" => [$padded, 181, 12],
            "fills page with cell padding" => [$paddedCell, 180, 200],
            "exceeds page with cell padding" => [$paddedCell, 181, 32],
            "nested table fills page" => [$nested, 150, 200],
            "nested table exceeds page" => [$nested, 151, 62],
            "nested cell" => [str_replace("<table><tr><td>", "<table><tr><td class=\"other\"><table><tr><td>", $table)
                . "</td></tr></table>", 100, 12],
            "clipped" => [
                "<table><tr><td><div style=\"overflow: hidden; height: 20pt;\">"
                . "<div style=\"float: left; height: %dpt;\"></div></div></td></tr></table>", 100, 20
            ]
        ];
    }

    /**
     * Cells enclose their floats, but only if the row still fits on a page, as
     * rows cannot be split. Cells of nested tables keep their height.
     *
     * @dataProvider rowHeightProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rowHeightProvider')]
    public function testCellEnclosesFloatIfRowFitsOnPage(string $html, int $floatHeight, float $expected): void
    {
        $html = str_replace("<td><div style=\"float", "<td class=\"target\"><div style=\"float", $html);
        $html = str_replace("<td><div style=\"overflow", "<td class=\"target\"><div style=\"overflow", $html);
        $result = $this->render(sprintf($html, $floatHeight));

        $this->assertSame(1, $result["pages"]);
        $this->assertCount(1, $result["heights"]);
        $this->assertEqualsWithDelta($expected, $result["heights"][0], 0.5);
    }

    public static function cellContentProvider(): array
    {
        $float = self::FLOAT_LEFT;
        $moved = str_replace("float: left;", "float: left; position: relative; top: %dpt;", $float);
        $parent = "<div style=\"position: relative; top: 30pt;\">{$float}text</div>";

        return [
            "relative float, down" => ["<div>" . sprintf($moved, 30) . "text</div>", 60],
            "relative float, up" => ["<div>" . sprintf($moved, -30) . "text</div>", 60],
            "relative float, child of cell" => [sprintf($moved, 30) . "text", 60],
            "relative parent" => ["<div>$parent</div>", 60],
            "relative parent in inline" => ["<span>$parent</span>", 60],
            "relative cell of nested table" => [
                "<table><tr><td style=\"position: relative; top: 30pt;\">{$float}text</td></tr></table>", 60
            ],
            "overflow hidden with max-height" => [
                "<div style=\"overflow: hidden; max-height: 20pt;\">{$float}one<br>two</div>", 20
            ],
            "inline-block with overflow hidden" => [
                "<div style=\"display: inline-block; overflow: hidden;\">{$float}text</div>", 12
            ]
        ];
    }

    /**
     * @dataProvider cellContentProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('cellContentProvider')]
    public function testHeightOfCellWithFloat(string $content, float $expected): void
    {
        $result = $this->render("<table><tr><td class=\"target\">$content</td></tr></table>");

        $this->assertCount(1, $result["heights"]);
        $this->assertEqualsWithDelta($expected, $result["heights"][0], 0.5);
    }

    public function testRepeatedTableHeaderEnclosesFloat(): void
    {
        $result = $this->render(
            '<table><thead><tr><td class="target">' . self::FLOAT_RIGHT . 'head</td></tr></thead>'
            . str_repeat('<tr><td><div style="height: 50pt;"></div></td></tr>', 4) . '</table>'
        );

        $this->assertSame([1, 2], array_column($result["lines"], "page"));
        $this->assertEqualsWithDelta([60, 60], $result["heights"], 0.5);
    }

    public function testFloatDoesNotAffectItselfWhenRowIsMovedToNextPage(): void
    {
        $lines = $this->render(
            '<div style="height: 150pt;"></div><table style="width: 100%;"><tr><td class="target">'
            . self::FLOAT_RIGHT . 'one<br>two</td></tr></table>'
        )["lines"];

        $this->assertSame([2, 2], array_column($lines, "page"));
        $this->assertLine(0, 150, 0, $lines[0]);
        $this->assertLine(0, 150, 12, $lines[1]);
    }

    public static function affectingFloatProvider(): array
    {
        $float = self::FLOAT_LEFT;
        $target = self::TARGET;

        return [
            "same block" => ["<div class=\"target\">{$float}one<br>two</div>", 50, 150, 0],
            "float right" => [self::FLOAT_RIGHT . $target, 0, 150, 0],
            "preceding float" => [$float . $target, 50, 150, 0],
            "float in nested blocks" => ["<div><div>$float</div></div>$target", 50, 150, 0],
            "target in nested blocks" => ["$float<div><div>$target</div></div>", 50, 150, 0],
            "target in overflow hidden" => ["$float<div style=\"overflow: hidden;\">$target</div>", 50, 150, 0],
            "inside of a cell" => ["<table style=\"width: 100%;\"><tr><td>$float$target</td></tr></table>", 50, 150, 0],
            "inside of a fixed frame" => [
                "<div style=\"position: fixed; top: 0; width: 100%;\">$float$target</div>", 50, 150, 0
            ],
            "clear" => ["$float<div class=\"target\" style=\"clear: both;\">one<br>two</div>", 0, 200, 61],
            "page break" => [
                "<div style=\"height: 180pt;\"></div><div>$float$target</div>", 50, 150, 0, 2
            ]
        ];
    }

    /**
     * @dataProvider affectingFloatProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('affectingFloatProvider')]
    public function testFloatAffectsContentInItsContext(
        string $html,
        float $x,
        float $width,
        float $y,
        int $page = 1
    ): void {
        $lines = $this->render($html)["lines"];

        $this->assertSame([$page, $page], array_column($lines, "page"));
        $this->assertLine($x, $width, $y, $lines[0]);
        $this->assertLine($x, $width, $y + 12, $lines[1]);
    }

    /**
     * @param float $x     Expected offset of the line from the start of its block.
     * @param float $width Expected width available next to floats.
     * @param float $y     Expected top edge of the line.
     */
    private function assertLine(float $x, float $width, float $y, array $line): void
    {
        $this->assertEqualsWithDelta($x, $line["left"], 0.01);
        $this->assertEqualsWithDelta($width, $line["width"] - $line["left"] - $line["right"], 0.01);
        // The exact line height depends on the font metrics
        $this->assertEqualsWithDelta($y, $line["y"], 0.5);
    }

    /**
     * Render the HTML on pages of 200pt x 200pt, and collect the page count,
     * and the lines and heights of all elements with class `target`.
     */
    private function render(string $html): array
    {
        $lines = [];
        $heights = [];
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([[
            "event" => "begin_frame",
            "f" => function (AbstractFrameDecorator $frame, $canvas) use (&$lines, &$heights) {
                $node = $frame->get_node();

                if (!$node instanceof DOMElement || $node->getAttribute("class") !== "target") {
                    return;
                }

                $heights[] = $frame->get_margin_height();

                foreach ($frame->get_line_boxes() as $line) {
                    if ($line->inline) {
                        $lines[] = [
                            "page" => $canvas->get_page_number(),
                            "y" => $line->y,
                            "left" => $line->left,
                            "right" => $line->right,
                            "width" => $frame->get_content_box()["w"]
                        ];
                    }
                }
            }
        ]]);
        $dompdf->loadHtml(
            '<!DOCTYPE html><style>@page { size: 200pt 200pt; margin: 0; }'
            . ' body { margin: 0; font: 10pt/12pt Helvetica; }'
            . ' table { border-spacing: 0; } td { padding: 0; }</style>' . $html
        );
        $dompdf->render();

        return ["pages" => $dompdf->getCanvas()->get_page_count(), "lines" => $lines, "heights" => $heights];
    }
}
