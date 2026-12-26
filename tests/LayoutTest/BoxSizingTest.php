<?php
namespace Dompdf\Tests\LayoutTest;

use DOMElement;
use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\Tests\TestCase;

class BoxSizingTest extends TestCase
{
    /**
     * Get the border box of all frames per `id` attribute.
     */
    private function getBoxes(string $content, int $pageHeight): array
    {
        $boxes = [];
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame) use (&$boxes) {
                    $node = $frame->get_node();
                    $id = $node instanceof DOMElement
                        ? $node->getAttribute("id") ?: $node->getAttribute("data-dompdf-original-id")
                        : "";

                    if ($id !== "") {
                        $box = $frame->get_border_box();
                        $boxes[$id][] = [$box["x"], $box["y"], $box["w"], $box["h"]];
                    }
                }
            ]
        ]);
        $dompdf->setBasePath(__DIR__);
        $dompdf->loadHtml(<<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
    @page {
        size: 300pt {$pageHeight}pt;
        margin: 0;
    }

    body {
        margin: 0;
    }

    * {
        box-sizing: border-box;
    }

    [id] {
        border: 3pt solid;
        padding: 6pt 9pt;
    }
</style>
</head>
<body>$content</body>
</html>
HTML
        );
        $dompdf->render();

        return $boxes;
    }

    public static function layoutProvider(): array
    {
        return [
            "width and height" => [
                <<<HTML
<div id="a" style="width: 200pt; height: 50pt"></div>
<div id="b" style="width: 50%; height: 50pt; box-sizing: content-box"></div>
HTML
,
                [
                    "a" => [0.0, 0.0, 200.0, 50.0],
                    "b" => [0.0, 50.0, 174.0, 68.0]
                ]
            ],
            "minimum and maximum" => [
                <<<HTML
<div id="a" style="min-width: 100%; max-width: 100pt; min-height: 40pt"></div>
<div id="b" style="max-width: 50%; height: 80pt; max-height: 40pt"></div>
HTML
,
                [
                    "a" => [0.0, 0.0, 300.0, 40.0],
                    "b" => [0.0, 40.0, 150.0, 40.0]
                ]
            ],
            "percentage padding" => [
                <<<HTML
<div id="a" style="width: 50%; height: 60pt; padding: 5% 10%">
    <div id="b"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 150.0, 60.0],
                    "b" => [33.0, 18.0, 84.0, 18.0]
                ]
            ],
            "smaller than padding and border" => [
                <<<HTML
<div id="a" style="width: 10pt; height: 10pt"></div>
HTML
,
                [
                    "a" => [0.0, 0.0, 24.0, 18.0]
                ]
            ],
            "shrink-to-fit" => [
                <<<HTML
<div id="a" style="float: left">
    <div id="b" style="width: 80pt; height: 40pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 104.0, 58.0],
                    "b" => [12.0, 9.0, 80.0, 40.0]
                ]
            ],
            "absolute position" => [
                <<<HTML
<div id="a" style="position: relative; width: 200pt; height: 100pt">
    <div id="b" style="position: absolute; right: 0; bottom: 0; width: 50%; height: 50%"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 200.0, 100.0],
                    "b" => [100.0, 50.0, 97.0, 47.0]
                ]
            ],
            "image" => [
                <<<HTML
<div style="line-height: 0"><img id="a" src="../_files/jamaica.jpg" style="width: 100pt; height: 60pt"></div>
HTML
,
                [
                    "a" => [0.0, 0.0, 100.0, 60.0]
                ]
            ],
            "maximum size of an image with alternative text" => [
                <<<HTML
<img id="a" src="missing.png" alt="A text that is wider than the image" style="max-width: 80pt; max-height: 20pt">
HTML
,
                [
                    "a" => [0.0, 0.0, 80.0, 20.0]
                ]
            ],
            "table" => [
                <<<HTML
<table id="a" style="width: 200pt; border-spacing: 0">
    <tr>
        <td id="b" style="width: 60pt; height: 50pt"></td>
        <td id="c"></td>
    </tr>
</table>
HTML
,
                [
                    "a" => [0.0, 0.0, 200.0, 68.0],
                    "b" => [12.0, 9.0, 60.0, 50.0],
                    "c" => [72.0, 9.0, 116.0, 50.0]
                ]
            ],
            "table with minimum width and height" => [
                <<<HTML
<table id="a" style="min-width: 200pt; height: 80pt; border-spacing: 0"><tr><td></td></tr></table>
HTML
,
                [
                    "a" => [0.0, 0.0, 200.0, 80.0]
                ]
            ],
            "table cell with an absolutely positioned child" => [
                <<<HTML
<table style="border-spacing: 0">
    <tr>
        <td id="a" style="position: relative; width: 60pt; height: 60pt">
            <div id="b" style="position: absolute; left: 0; bottom: 0; width: 30pt; height: 20pt"></div>
        </td>
    </tr>
</table>
HTML
,
                [
                    "a" => [0.0, 0.0, 60.0, 60.0],
                    "b" => [3.0, 37.0, 30.0, 20.0]
                ]
            ],
            "table with an absolutely positioned child" => [
                <<<HTML
<table id="a" style="position: relative; width: 200pt; height: 100pt; border-spacing: 0">
    <tr>
        <td><div id="b" style="position: absolute; right: 0; bottom: 0; width: 50%; height: 50%"></div></td>
    </tr>
</table>
HTML
,
                [
                    "a" => [0.0, 0.0, 200.0, 100.0],
                    "b" => [100.0, 50.0, 97.0, 47.0]
                ]
            ]
        ];
    }

    /**
     * @dataProvider layoutProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('layoutProvider')]
    public function testLayout(string $content, array $expected): void
    {
        $boxes = $this->getBoxes($content, 400);

        foreach ($expected as $id => $box) {
            $this->assertEqualsWithDelta($box, $boxes[$id][0], 0.01, "Box of #$id");
        }
    }

    public function testPageBreak(): void
    {
        $boxes = $this->getBoxes(<<<HTML
<div id="a" style="width: 50%; height: 90pt">
    <div style="height: 80pt"></div>
    <div style="height: 80pt"></div>
</div>
HTML
        , 100);

        $this->assertCount(2, $boxes["a"]);
        $this->assertEqualsWithDelta([150.0, 150.0], array_column($boxes["a"], 2), 0.01);
        $this->assertEqualsWithDelta([90.0, 90.0], array_column($boxes["a"], 3), 0.01);
    }

    public function testPageBreakInTableCell(): void
    {
        $boxes = $this->getBoxes(<<<HTML
<div style="height: 70pt"></div>
<table style="border-spacing: 0">
    <tr>
        <td id="a" style="width: 100pt; height: 80pt">
            <div style="height: 25pt">A</div>
        </td>
    </tr>
</table>
<div id="b" style="height: 20pt"></div>
HTML
        , 100);

        $this->assertEqualsWithDelta([[0.0, 0.0, 100.0, 80.0]], $boxes["a"], 0.01);
        $this->assertEqualsWithDelta([[0.0, 80.0, 300.0, 20.0]], $boxes["b"], 0.01);
    }
}
