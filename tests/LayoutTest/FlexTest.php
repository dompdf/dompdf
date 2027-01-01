<?php
namespace Dompdf\Tests\LayoutTest;

use DOMElement;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\Tests\TestCase;

class FlexTest extends TestCase
{
    /**
     * Render the content on pages of the given height, and return the page
     * number and the border box of all frames per `id` attribute.
     */
    private function getBoxes(string $content, int $pageHeight): array
    {
        $boxes = [];
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame, Canvas $canvas) use (&$boxes) {
                    $node = $frame->get_node();
                    $id = $node instanceof DOMElement
                        ? $node->getAttribute("id") ?: $node->getAttribute("data-dompdf-original-id")
                        : "";

                    if ($id !== "") {
                        $box = $frame->get_border_box();
                        $boxes[$id][] = [$canvas->get_page_number(), $box["x"], $box["y"], $box["w"], $box["h"]];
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
        size: 300pt {$pageHeight}pt;
        margin: 0;
    }

    body {
        margin: 0;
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
            "grow" => [
                <<<HTML
<div style="display: flex">
    <div id="a" style="flex: 1; height: 20pt"></div>
    <div id="b" style="flex: 2; height: 20pt"></div>
    <div id="c" style="width: 60pt; height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 80.0, 20.0],
                    "b" => [80.0, 0.0, 160.0, 20.0],
                    "c" => [240.0, 0.0, 60.0, 20.0]
                ]
            ],
            "grow with factors below one" => [
                <<<HTML
<div style="display: flex">
    <div id="a" style="flex-grow: 0.25; width: 100pt; height: 20pt"></div>
    <div id="b" style="flex-grow: 0.25; height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 150.0, 20.0],
                    "b" => [150.0, 0.0, 50.0, 20.0]
                ]
            ],
            "shrink, but not below the content" => [
                <<<HTML
<div style="display: flex">
    <div id="a" style="width: 200pt; height: 20pt"></div>
    <div id="b" style="width: 200pt; height: 20pt"><div style="width: 180pt"></div></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 120.0, 20.0],
                    "b" => [120.0, 0.0, 180.0, 20.0]
                ]
            ],
            "shrink by the outer size" => [
                <<<HTML
<div style="display: flex">
    <div id="a" style="flex: 0 1 300pt; padding: 0 10pt; border: 3pt solid; height: 20pt"></div>
    <div id="b" style="flex: 0 2 200pt; margin: 0 4pt; height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 225.71, 26.0],
                    "b" => [229.71, 0.0, 66.29, 20.0]
                ]
            ],
            "min-width and max-width" => [
                <<<HTML
<div style="display: flex">
    <div id="a" style="flex: 1; max-width: 40pt; height: 20pt"></div>
    <div id="b" style="flex: 1; min-width: 180pt; height: 20pt"></div>
    <div id="c" style="flex: 1; height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 40.0, 20.0],
                    "b" => [40.0, 0.0, 180.0, 20.0],
                    "c" => [220.0, 0.0, 80.0, 20.0]
                ]
            ],
            "percentages" => [
                <<<HTML
<div style="display: flex">
    <div id="a" style="flex: 0 0 25%; height: 20pt"></div>
    <div id="b" style="width: 50%; height: 20pt"></div>
    <div id="c" style="flex: 1; height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 75.0, 20.0],
                    "b" => [75.0, 0.0, 150.0, 20.0],
                    "c" => [225.0, 0.0, 75.0, 20.0]
                ]
            ],
            "wrap with gap" => [
                <<<HTML
<div id="container" style="display: flex; flex-wrap: wrap; gap: 5pt 10pt">
    <div id="a" style="flex: 1 0 120pt; height: 20pt"></div>
    <div id="b" style="flex: 1 0 120pt; height: 30pt"></div>
    <div id="c" style="flex: 0 0 120pt; height: 20pt"></div>
</div>
HTML
,
                [
                    "container" => [0.0, 0.0, 300.0, 55.0],
                    "a" => [0.0, 0.0, 145.0, 20.0],
                    "b" => [155.0, 0.0, 145.0, 30.0],
                    "c" => [0.0, 35.0, 120.0, 20.0]
                ]
            ],
            "align-content" => [
                <<<HTML
<div style="display: flex; flex-flow: row wrap; height: 100pt; align-content: space-between">
    <div id="a" style="width: 200pt; height: 20pt"></div>
    <div id="b" style="width: 200pt; height: 30pt"></div>
</div>
<div style="display: flex; flex-flow: row wrap; height: 100pt">
    <div id="c" style="width: 200pt"></div>
    <div id="d" style="width: 200pt; height: 40pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 200.0, 20.0],
                    "b" => [0.0, 70.0, 200.0, 30.0],
                    "c" => [0.0, 100.0, 200.0, 30.0],
                    "d" => [0.0, 130.0, 200.0, 40.0]
                ]
            ],
            "justify-content" => [
                <<<HTML
<div style="display: flex; justify-content: space-between">
    <div id="a" style="width: 50pt; height: 10pt"></div>
    <div id="b" style="width: 50pt; height: 10pt"></div>
    <div id="c" style="width: 50pt; height: 10pt"></div>
</div>
<div style="display: flex; justify-content: center">
    <div id="d" style="width: 50pt; height: 10pt"></div>
</div>
<div style="display: flex; justify-content: flex-end">
    <div id="e" style="width: 50pt; height: 10pt"></div>
</div>
<div style="display: flex; justify-content: space-evenly">
    <div id="f" style="width: 50pt; height: 10pt"></div>
    <div id="g" style="width: 50pt; height: 10pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 50.0, 10.0],
                    "b" => [125.0, 0.0, 50.0, 10.0],
                    "c" => [250.0, 0.0, 50.0, 10.0],
                    "d" => [125.0, 10.0, 50.0, 10.0],
                    "e" => [250.0, 20.0, 50.0, 10.0],
                    "f" => [66.67, 30.0, 50.0, 10.0],
                    "g" => [183.33, 30.0, 50.0, 10.0]
                ]
            ],
            "auto margins" => [
                <<<HTML
<div style="display: flex; height: 50pt">
    <div id="a" style="width: 50pt; height: 10pt"></div>
    <div id="b" style="width: 50pt; height: 10pt; margin: auto"></div>
    <div id="c" style="width: 50pt; height: 10pt; margin-top: auto"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 50.0, 10.0],
                    "b" => [125.0, 20.0, 50.0, 10.0],
                    "c" => [250.0, 40.0, 50.0, 10.0]
                ]
            ],
            "align-items and align-self" => [
                <<<HTML
<div id="container" style="display: flex; align-items: center">
    <div id="a" style="width: 50pt; height: 60pt"></div>
    <div id="b" style="width: 50pt; height: 20pt"></div>
    <div id="c" style="width: 50pt; align-self: stretch"></div>
    <div id="d" style="width: 50pt; height: 20pt; align-self: flex-end"></div>
</div>
HTML
,
                [
                    "container" => [0.0, 0.0, 300.0, 60.0],
                    "a" => [0.0, 0.0, 50.0, 60.0],
                    "b" => [50.0, 20.0, 50.0, 20.0],
                    "c" => [100.0, 0.0, 50.0, 60.0],
                    "d" => [150.0, 40.0, 50.0, 20.0]
                ]
            ],
            "order and row-reverse" => [
                <<<HTML
<div style="display: flex; flex-direction: row-reverse">
    <div id="a" style="width: 50pt; height: 10pt; order: 1"></div>
    <div id="b" style="width: 60pt; height: 10pt"></div>
    <div id="c" style="width: 70pt; height: 10pt; order: -1"></div>
</div>
HTML
,
                [
                    "a" => [120.0, 0.0, 50.0, 10.0],
                    "b" => [170.0, 0.0, 60.0, 10.0],
                    "c" => [230.0, 0.0, 70.0, 10.0]
                ]
            ],
            "column" => [
                <<<HTML
<div style="display: flex; flex-direction: column; height: 200pt; row-gap: 10pt">
    <div id="a" style="height: 30pt"></div>
    <div id="b" style="flex: 1; align-self: flex-end; width: 80pt"></div>
    <div id="c" style="flex: 2"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 300.0, 30.0],
                    "b" => [220.0, 40.0, 80.0, 50.0],
                    "c" => [0.0, 100.0, 300.0, 100.0]
                ]
            ],
            "column-reverse" => [
                <<<HTML
<div style="display: flex; flex-direction: column-reverse; height: 100pt">
    <div id="a" style="height: 30pt"></div>
    <div id="b" style="height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 70.0, 300.0, 30.0],
                    "b" => [0.0, 50.0, 300.0, 20.0]
                ]
            ],
            "overflow of a reversed column" => [
                <<<HTML
<div style="display: flex; flex-direction: column-reverse; justify-content: space-between; height: 60pt; margin-top: 40pt">
    <div id="a" style="flex: none; height: 30pt"></div>
    <div id="b" style="flex: none; height: 50pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 70.0, 300.0, 30.0],
                    "b" => [0.0, 20.0, 300.0, 50.0]
                ]
            ],
            "nested containers" => [
                <<<HTML
<div style="display: flex">
    <div style="display: flex; flex-direction: column; justify-content: space-between">
        <div id="a" style="width: 60pt; height: 10pt"></div>
        <div id="b" style="width: 40pt; height: 10pt"></div>
    </div>
    <div id="c" style="flex: 1; height: 80pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 60.0, 10.0],
                    "b" => [0.0, 70.0, 40.0, 10.0],
                    "c" => [60.0, 0.0, 240.0, 80.0]
                ]
            ],
            "shrink-to-fit width" => [
                <<<HTML
<div id="container" style="display: flex; float: left; gap: 10pt; padding: 5pt">
    <div id="a" style="width: 30pt; height: 10pt"></div>
    <div id="b" style="flex: 1 0 40pt; height: 10pt"></div>
</div>
HTML
,
                [
                    "container" => [0.0, 0.0, 90.0, 20.0],
                    "a" => [5.0, 5.0, 30.0, 10.0],
                    "b" => [45.0, 5.0, 40.0, 10.0]
                ]
            ],
            "text and generated content are items" => [
                <<<HTML
<style>#container::after { content: ""; width: 20pt }</style>
<div id="container" style="display: flex; justify-content: space-between; font-size: 0; line-height: 0">
    text
    <span id="a" style="width: 40pt; height: 10pt"></span>
</div>
HTML
,
                [
                    "container" => [0.0, 0.0, 300.0, 10.0],
                    "a" => [120.0, 0.0, 40.0, 10.0]
                ]
            ],
            "image shrinks to its natural width" => [
                <<<HTML
<div style="display: flex; align-items: flex-start">
    <img id="a" src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4MCIgaGVpZ2h0PSI0MCIvPg==" style="width: 200pt">
    <div id="b" style="flex: 0 0 280pt; height: 10pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 60.0, 30.0],
                    "b" => [60.0, 0.0, 280.0, 10.0]
                ]
            ],
            "image follows its maximum height" => [
                <<<HTML
<div style="display: flex">
    <img id="a" src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4MCIgaGVpZ2h0PSI0MCIvPg==" style="max-height: 15pt">
    <div id="b" style="flex: 1; height: 10pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 30.0, 15.0],
                    "b" => [30.0, 0.0, 270.0, 10.0]
                ]
            ],
            "image follows the height of the container" => [
                <<<HTML
<div style="display: flex; height: 20pt">
    <img id="a" src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4MCIgaGVpZ2h0PSI0MCIvPg==">
    <div id="b" style="flex: 1"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 40.0, 20.0],
                    "b" => [40.0, 0.0, 260.0, 20.0]
                ]
            ],
            "image follows the maximum height of the container" => [
                <<<HTML
<div style="display: flex; height: 60pt; max-height: 20pt">
    <img id="a" src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4MCIgaGVpZ2h0PSI0MCIvPg==">
    <div id="b" style="flex: 1"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 40.0, 20.0],
                    "b" => [40.0, 0.0, 260.0, 20.0]
                ]
            ],
            "percentages of a stretched row" => [
                <<<HTML
<div style="display: flex; height: 100pt">
    <div style="display: flex; width: 100pt">
        <div id="a" style="width: 50pt; height: 50%"></div>
        <div id="b" style="width: 50pt; max-height: 20%"></div>
    </div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 50.0, 50.0],
                    "b" => [50.0, 0.0, 50.0, 20.0]
                ]
            ],
            "maximum heights in stretched items" => [
                <<<HTML
<div style="display: flex; height: 100pt">
    <div style="width: 50pt">
        <div id="a" style="height: 80pt; max-height: 50%"></div>
    </div>
    <div style="display: flex; width: 50pt">
        <div style="width: 50pt">
            <div id="b" style="height: 80pt; max-height: 20%"></div>
        </div>
    </div>
    <div style="align-self: flex-start; width: 50pt">
        <div id="c" style="height: 80pt; max-height: 50%"></div>
    </div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 50.0, 50.0],
                    "b" => [50.0, 0.0, 50.0, 20.0],
                    "c" => [100.0, 0.0, 50.0, 80.0]
                ]
            ],
            "percentages of a stretched height" => [
                <<<HTML
<div style="display: flex; height: 100pt">
    <div style="display: flex; flex-direction: column; width: 50pt">
        <div id="a" style="height: 40%"></div>
        <div id="b" style="flex: 1; max-height: 30%"></div>
    </div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 50.0, 40.0],
                    "b" => [0.0, 40.0, 50.0, 30.0]
                ]
            ],
            "percentages of an automatic height" => [
                <<<HTML
<div style="display: flex; flex-direction: column">
    <div id="container" style="display: flex; flex-direction: column">
        <div id="a" style="flex: 0 0 50%"><div style="height: 30pt"></div></div>
        <div id="b" style="flex: 0 0 50%"><div style="height: 10pt"></div></div>
    </div>
    <div id="c" style="height: 10pt"></div>
</div>
HTML
,
                [
                    "container" => [0.0, 0.0, 300.0, 40.0],
                    "a" => [0.0, 0.0, 300.0, 30.0],
                    "b" => [0.0, 30.0, 300.0, 10.0],
                    "c" => [0.0, 40.0, 300.0, 10.0]
                ]
            ],
            "percentages in a wrapped row" => [
                <<<HTML
<div style="display: flex; height: 100pt">
    <div style="display: flex; flex-wrap: wrap; align-content: flex-end; width: 280pt">
        <div id="a" style="width: 280pt; height: 20pt"></div>
        <div id="b" style="display: flex; align-items: flex-end; width: 280pt; height: 60%">
            <div id="c" style="width: 100pt; height: 20pt"></div>
        </div>
    </div>
</div>
HTML
,
                [
                    "a" => [0.0, 20.0, 280.0, 20.0],
                    "b" => [0.0, 40.0, 280.0, 60.0],
                    "c" => [0.0, 80.0, 100.0, 20.0]
                ]
            ],
            "percentage limits in a wrapped row" => [
                <<<HTML
<div style="display: flex; height: 100pt">
    <div style="display: flex; flex-wrap: wrap; align-content: flex-start; width: 50pt">
        <div id="a" style="width: 50pt; min-height: 30%; align-self: flex-start"></div>
        <div id="b" style="width: 50pt; height: 60pt; max-height: 20%"></div>
        <div id="c" style="width: 50pt; min-height: 40%"></div>
        <div id="d" style="width: 50pt; height: 10pt"></div>
    </div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 50.0, 30.0],
                    "b" => [0.0, 30.0, 50.0, 20.0],
                    "c" => [0.0, 50.0, 50.0, 40.0],
                    "d" => [0.0, 90.0, 50.0, 10.0]
                ]
            ],
            "percentage limit does not make the height definite" => [
                <<<HTML
<div style="display: flex; height: 100pt">
    <div style="display: flex; align-items: flex-start; width: 100pt">
        <div id="a" style="display: flex; align-items: flex-start; width: 100pt; min-height: 50%">
            <div id="b" style="width: 50pt; height: 80%"><div style="height: 10pt"></div></div>
        </div>
    </div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 100.0, 50.0],
                    "b" => [0.0, 0.0, 50.0, 10.0]
                ]
            ],
            "percentages of a growing row" => [
                <<<HTML
<div style="display: flex; flex-direction: column; height: 200pt">
    <div style="display: flex; flex-grow: 1; height: 60pt">
        <div id="a" style="width: 50pt; height: 50%"></div>
        <table id="b" style="height: 1%; border-spacing: 0"><tr><td style="padding: 0"><div style="width: 50pt; height: 30pt"></div></td></tr></table>
    </div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 50.0, 100.0],
                    "b" => [50.0, 0.0, 50.0, 30.0]
                ]
            ],
            "percentage limits of an automatic height" => [
                <<<HTML
<div style="display: flex">
    <div id="a" style="width: 50pt; min-height: 50%"></div>
    <div id="b" style="width: 50pt; max-height: 5%"></div>
    <div id="c" style="width: 50pt; height: 30pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 50.0, 30.0],
                    "b" => [50.0, 0.0, 50.0, 30.0]
                ]
            ],
            "item with a percentage height is not stretched" => [
                <<<HTML
<div style="display: flex">
    <div id="a" style="width: 50pt; height: 100%"><div style="height: 10pt"></div></div>
    <div id="b" style="width: 50pt; height: 30pt"></div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 50.0, 10.0]
                ]
            ],
            "baseline" => [
                <<<HTML
<div style="display: flex; align-items: baseline">
    <div id="a" style="width: 50pt; height: 40pt; padding-top: 10pt">
        <span style="position: absolute">Text</span>
        <div>Text</div>
    </div>
    <div id="b" style="width: 50pt; height: 20pt">Text</div>
    <div id="c" style="width: 50pt; height: 20pt; margin-top: auto">Text</div>
</div>
HTML
,
                [
                    "a" => [0.0, 0.0, 50.0, 50.0],
                    "b" => [50.0, 10.0, 50.0, 20.0],
                    "c" => [100.0, 30.0, 50.0, 20.0]
                ]
            ],
            "absolutely positioned child" => [
                <<<HTML
<div style="display: flex; position: relative; height: 50pt">
    <div id="a" style="position: absolute; right: 10pt; bottom: 5pt; width: 30pt; height: 20pt"></div>
    <div id="b" style="flex: 1; height: 10pt"></div>
    <div id="c" style="flex: 1; height: 10pt"></div>
</div>
HTML
,
                [
                    "a" => [260.0, 25.0, 30.0, 20.0],
                    "b" => [0.0, 0.0, 150.0, 10.0],
                    "c" => [150.0, 0.0, 150.0, 10.0]
                ]
            ],
            "floats and margins do not affect other items" => [
                <<<HTML
<div id="container" style="display: flex">
    <div id="a" style="float: right; width: 50pt; margin: 10pt 0"><div style="float: left; width: 50pt; height: 30pt"></div></div>
    <div id="b" style="width: 50pt; height: 20pt"><div id="c" style="margin-top: 5pt; height: 5pt"></div></div>
</div>
HTML
,
                [
                    "container" => [0.0, 0.0, 300.0, 50.0],
                    "a" => [0.0, 10.0, 50.0, 30.0],
                    "b" => [50.0, 0.0, 50.0, 20.0],
                    "c" => [50.0, 5.0, 50.0, 5.0]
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
            $this->assertEqualsWithDelta([array_merge([1], $box)], $boxes[$id] ?? [], 0.01, $id);
        }
    }

    public static function pageBreakProvider(): array
    {
        return [
            "items continue on the next page" => [
                <<<HTML
<div id="container" style="display: flex">
    <div id="a" style="width: 50pt">
        <div style="height: 40pt"></div>
        <div style="height: 40pt"></div>
        <div style="height: 40pt"></div>
    </div>
    <div id="b" style="flex: 1"><div style="height: 40pt"></div></div>
</div>
<div id="c" style="height: 10pt"></div>
HTML
,
                [
                    "container" => [[1, 0.0, 0.0, 300.0, 80.0], [2, 0.0, 0.0, 300.0, 40.0]],
                    "a" => [[1, 0.0, 0.0, 50.0, 80.0], [2, 0.0, 0.0, 50.0, 40.0]],
                    "b" => [[1, 50.0, 0.0, 250.0, 80.0], [2, 50.0, 0.0, 250.0, 40.0]],
                    "c" => [[2, 0.0, 40.0, 300.0, 10.0]]
                ]
            ],
            "line stays together if an item does not start on the page" => [
                <<<HTML
<div style="height: 60pt"></div>
<div style="display: flex; align-items: flex-start">
    <div id="a" style="width: 50pt"><div style="height: 30pt"></div></div>
    <div id="b" style="width: 50pt"><div style="height: 80pt"></div></div>
</div>
HTML
,
                [
                    "a" => [[2, 0.0, 0.0, 50.0, 30.0]],
                    "b" => [[2, 50.0, 0.0, 50.0, 80.0]]
                ]
            ],
            "item moves alone if the line is already split" => [
                <<<HTML
<div style="height: 60pt"></div>
<div style="display: flex; align-items: flex-start">
    <div id="a" style="width: 50pt">
        <div style="height: 30pt"></div>
        <div style="height: 30pt"></div>
    </div>
    <div id="b" style="width: 50pt"><div style="height: 80pt"></div></div>
    <div id="c" style="width: 50pt"><div style="height: 20pt"></div></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 60.0, 50.0, 30.0], [2, 0.0, 0.0, 50.0, 30.0]],
                    "b" => [[2, 50.0, 0.0, 50.0, 80.0]],
                    "c" => [[1, 100.0, 60.0, 50.0, 20.0]]
                ]
            ],
            "lines move to the next page" => [
                <<<HTML
<div style="display: flex; flex-wrap: wrap; row-gap: 10pt">
    <div id="a" style="width: 200pt; height: 40pt"></div>
    <div id="b" style="width: 200pt; height: 40pt"></div>
    <div id="c" style="width: 200pt; height: 40pt"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 200.0, 40.0]],
                    "b" => [[1, 0.0, 50.0, 200.0, 40.0]],
                    "c" => [[2, 0.0, 0.0, 200.0, 40.0]]
                ]
            ],
            "item is taller than the page" => [
                <<<HTML
<div style="display: flex; flex-wrap: wrap">
    <div id="a" style="width: 300pt; height: 30pt"></div>
    <div id="b" style="width: 50pt; height: 20pt"></div>
    <div id="c" style="width: 50pt; height: 150pt"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 300.0, 30.0]],
                    "b" => [[2, 0.0, 0.0, 50.0, 20.0]],
                    "c" => [[2, 50.0, 0.0, 50.0, 150.0]]
                ]
            ],
            "two items are taller than the page" => [
                <<<HTML
<div id="a" style="height: 20pt"></div>
<div style="display: flex">
    <div id="b" style="width: 50pt; height: 150pt"></div>
    <div id="c" style="width: 50pt; height: 150pt"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 300.0, 20.0]],
                    "b" => [[2, 0.0, 0.0, 50.0, 150.0]],
                    "c" => [[2, 50.0, 0.0, 50.0, 150.0]]
                ]
            ],
            "complete items keep their place" => [
                <<<HTML
<div style="display: flex; position: relative">
    <img id="a" src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4MCIgaGVpZ2h0PSI0MCIvPg==" style="margin-left: auto">
    <div id="b" style="width: 50pt">
        <div style="height: 60pt"></div>
        <div style="height: 60pt"></div>
    </div>
    <div id="c" style="position: absolute; top: 5pt; left: 5pt; width: 20pt; height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [[1, 190.0, 0.0, 60.0, 60.0]],
                    "b" => [[1, 250.0, 0.0, 50.0, 60.0], [2, 250.0, 0.0, 50.0, 60.0]],
                    "c" => [[1, 5.0, 5.0, 20.0, 20.0]]
                ]
            ],
            "column" => [
                <<<HTML
<div style="display: flex; flex-direction: column">
    <div id="a" style="height: 60pt"></div>
    <div id="b" style="align-self: flex-end; width: 100pt">
        <div style="height: 30pt"></div>
        <div style="height: 30pt"></div>
    </div>
    <div id="c" style="height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 300.0, 60.0]],
                    "b" => [[1, 200.0, 60.0, 100.0, 30.0], [2, 200.0, 0.0, 100.0, 30.0]],
                    "c" => [[2, 0.0, 30.0, 300.0, 20.0]]
                ]
            ],
            "overflow of a continued column" => [
                <<<HTML
<div style="height: 60pt"></div>
<div style="display: flex; flex-direction: column; justify-content: flex-end; height: 70pt">
    <div id="a" style="flex: none; height: 30pt"></div>
    <div id="b" style="flex: none; height: 40pt"></div>
    <div id="c" style="flex: none; height: 50pt"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 60.0, 300.0, 30.0]],
                    "b" => [[2, 0.0, 0.0, 300.0, 40.0]],
                    "c" => [[2, 0.0, 40.0, 300.0, 50.0]]
                ]
            ],
            "overflow of a continued row" => [
                <<<HTML
<div style="height: 60pt"></div>
<div style="display: flex; flex-flow: row wrap; align-content: center; height: 70pt">
    <div id="a" style="width: 200pt; height: 30pt"></div>
    <div id="b" style="width: 200pt; height: 40pt"></div>
    <div id="c" style="width: 200pt; height: 50pt"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 60.0, 200.0, 30.0]],
                    "b" => [[2, 0.0, 0.0, 200.0, 40.0]],
                    "c" => [[2, 0.0, 40.0, 200.0, 50.0]]
                ]
            ],
            "column that is higher than the page" => [
                <<<HTML
<div style="display: flex; flex-direction: column; justify-content: flex-end; height: 150pt">
    <div id="a" style="height: 20pt"></div>
    <div id="b" style="height: 20pt"></div>
</div>
<div id="c" style="height: 10pt"></div>
HTML
,
                [
                    "a" => [[1, 0.0, 60.0, 300.0, 20.0]],
                    "b" => [[1, 0.0, 80.0, 300.0, 20.0]],
                    "c" => [[2, 0.0, 0.0, 300.0, 10.0]]
                ]
            ],
            "growing item in a column that is higher than the page" => [
                <<<HTML
<div style="display: flex; flex-direction: column; height: 150pt">
    <div id="a" style="height: 20pt"></div>
    <div id="b" style="flex: 1"></div>
    <div id="c" style="height: 20pt"></div>
    <div id="d" style="height: 20pt"></div>
</div>
HTML
,
                [
                    "b" => [[1, 0.0, 20.0, 300.0, 40.0]],
                    "c" => [[1, 0.0, 60.0, 300.0, 20.0]],
                    "d" => [[1, 0.0, 80.0, 300.0, 20.0]]
                ]
            ],
            "row that is higher than the page" => [
                <<<HTML
<div style="display: flex; align-items: flex-end; height: 150pt">
    <div id="a" style="width: 50pt; height: 20pt"></div>
    <div id="b" style="width: 50pt; height: 30pt; align-self: center"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 80.0, 50.0, 20.0]],
                    "b" => [[1, 50.0, 35.0, 50.0, 30.0]]
                ]
            ],
            "row with an item that is higher than the page" => [
                <<<HTML
<div style="height: 10pt"></div>
<div style="display: flex; align-items: flex-end">
    <div id="a" style="width: 50pt; height: 150pt"></div>
    <div id="b" style="width: 50pt; height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [[2, 0.0, 0.0, 50.0, 150.0]],
                    "b" => [[2, 50.0, 80.0, 50.0, 20.0]]
                ]
            ],
            "lines that are higher than the page" => [
                <<<HTML
<div style="display: flex; flex-flow: row wrap; align-content: flex-end; height: 150pt">
    <div id="a" style="width: 200pt; height: 20pt"></div>
    <div id="b" style="width: 200pt; height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 60.0, 200.0, 20.0]],
                    "b" => [[1, 0.0, 80.0, 200.0, 20.0]]
                ]
            ],
            "container that is higher than a later page" => [
                <<<HTML
<div style="page-break-after: always; height: 10pt"></div>
<div id="a" style="display: flex; align-items: flex-end; height: 150pt">
    <div id="b" style="width: 50pt; height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [[2, 0.0, 0.0, 300.0, 100.0]],
                    "b" => [[2, 0.0, 80.0, 50.0, 20.0]]
                ]
            ],
            "container in the second column of a table is higher than the page" => [
                <<<HTML
<table style="border-collapse: collapse">
    <tr>
        <td style="padding: 0"><div style="width: 50pt; height: 10pt"></div></td>
        <td style="padding: 0">
            <div id="a" style="display: flex; align-items: flex-end; width: 100pt; height: 150pt">
                <div id="b" style="width: 50pt; height: 20pt"></div>
            </div>
        </td>
    </tr>
</table>
HTML
,
                [
                    "a" => [[1, 50.0, 0.0, 100.0, 100.0]],
                    "b" => [[1, 50.0, 80.0, 50.0, 20.0]]
                ]
            ],
            "container after a positioned element is higher than the page" => [
                <<<HTML
<div style="position: absolute; float: left"></div>
<div id="a" style="display: flex; align-items: flex-end; height: 150pt">
    <div id="b" style="width: 50pt; height: 20pt"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 300.0, 100.0]],
                    "b" => [[1, 0.0, 80.0, 50.0, 20.0]]
                ]
            ],
            "line moves to the next page because of a nested item" => [
                <<<HTML
<div style="display: flex; flex-wrap: wrap">
    <div id="a" style="width: 280pt; height: 40pt"></div>
    <div id="b" style="width: 100pt; height: 20pt"></div>
    <div id="c" style="display: flex; width: 100pt">
        <div id="d" style="width: 50pt; height: 150pt"></div>
        <div id="e" style="width: 50pt; height: 150pt"></div>
    </div>
</div>
HTML
,
                [
                    "b" => [[2, 0.0, 0.0, 100.0, 20.0]],
                    "c" => [[2, 100.0, 0.0, 100.0, 150.0]],
                    "d" => [[2, 100.0, 0.0, 50.0, 150.0]],
                    "e" => [[2, 150.0, 0.0, 50.0, 150.0]]
                ]
            ],
            "a line that moves after the layout of its container is not aligned on the page before" => [
                <<<HTML
<div style="height: 30pt"></div>
<div style="display: flex; height: 80pt">
    <div style="display: flex; flex-wrap: wrap; align-content: center; width: 100pt">
        <div id="a" style="width: 100pt; height: 20pt"></div>
        <div id="b" style="width: 100pt; margin-bottom: 50pt"><div style="height: 10pt"></div></div>
    </div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 30.0, 100.0, 20.0]],
                    "b" => [[2, 0.0, 10.0, 100.0, 10.0]]
                ]
            ],
            "percentages do not move a line over the end of the page" => [
                <<<HTML
<div style="height: 40pt"></div>
<div style="display: flex; height: 60pt">
    <div style="display: flex; flex-wrap: wrap; width: 100pt">
        <div id="a" style="width: 100pt; height: 100%"><div style="height: 10pt"></div></div>
        <div id="b" style="width: 100pt; height: 20pt"></div>
    </div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 40.0, 100.0, 10.0]],
                    "b" => [[1, 0.0, 65.0, 100.0, 20.0]]
                ]
            ],
            "percentages of baseline items do not move a line over the end of the page" => [
                <<<HTML
<div style="display: flex; height: 100pt">
    <div style="display: flex; flex-wrap: wrap; align-items: baseline; align-content: flex-start; width: 100pt">
        <div style="width: 50pt; min-height: 70%">A</div>
        <div id="b" style="width: 50pt; height: 20pt; padding-top: 40pt">B</div>
        <div id="c" style="width: 100pt; height: 30pt"></div>
    </div>
</div>
HTML
,
                [
                    "b" => [[1, 50.0, 0.0, 50.0, 60.0]],
                    "c" => [[1, 0.0, 60.0, 100.0, 30.0]]
                ]
            ],
            "percentages of all lines are resolved if the lines fit on the page" => [
                <<<HTML
<div style="display: flex; height: 100pt">
    <div style="display: flex; flex-wrap: wrap; align-content: flex-start; width: 100pt">
        <div id="a" style="width: 100pt; height: 20%"><div style="height: 80pt"></div></div>
        <div id="b" style="width: 100pt; height: 60%"><div style="height: 10pt"></div></div>
    </div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 100.0, 20.0]],
                    "b" => [[1, 0.0, 20.0, 100.0, 60.0]]
                ]
            ],
            "a percentage minimum height does not move a line over the end of the page" => [
                <<<HTML
<div style="display: flex; height: 100pt">
    <div style="display: flex; flex-wrap: wrap; align-content: flex-start; width: 100pt">
        <div id="a" style="width: 100pt; min-height: 80%"><div style="height: 10pt"></div></div>
        <div id="b" style="width: 100pt; height: 40pt"></div>
    </div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 100.0, 10.0]],
                    "b" => [[1, 0.0, 10.0, 100.0, 40.0]]
                ]
            ],
            "percentages do not move an item of a column over the end of the page" => [
                <<<HTML
<div style="height: 40pt"></div>
<div style="display: flex; height: 60pt">
    <div style="display: flex; flex-direction: column; width: 100pt">
        <div id="a" style="flex: none; height: 100%"><div style="height: 10pt"></div></div>
        <div id="b" style="flex: none; height: 20pt"></div>
    </div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 40.0, 100.0, 10.0]],
                    "b" => [[1, 0.0, 50.0, 100.0, 20.0]]
                ]
            ],
            "percentages are resolved again if the container moves down" => [
                <<<HTML
<div style="display: flex; height: 100pt">
    <div style="display: flex; flex-direction: column; width: 100pt">
        <div style="height: 40%"></div>
        <div style="display: flex; flex-grow: 1; height: 50pt">
            <div style="display: flex; flex-wrap: wrap; width: 100pt">
                <div id="a" style="width: 100pt; height: 100%"><div style="height: 10pt"></div></div>
                <div id="b" style="width: 100pt; height: 20pt"></div>
            </div>
        </div>
    </div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 40.0, 100.0, 10.0]],
                    "b" => [[1, 0.0, 65.0, 100.0, 20.0]]
                ]
            ],
            "percentages in an item that is higher than the page" => [
                <<<HTML
<div style="display: flex">
    <div style="display: flex; flex-direction: column; width: 50pt; height: 160pt">
        <div id="a" style="flex-shrink: 0; height: 50%"></div>
        <div id="b" style="height: 10pt"></div>
    </div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 50.0, 80.0]],
                    "b" => [[1, 0.0, 80.0, 50.0, 10.0]]
                ]
            ],
            "percentages next to a baseline that does not fit on the page" => [
                <<<HTML
<div style="display: flex; align-items: baseline">
    <div style="width: 50pt; height: 10pt; padding-top: 70pt">a</div>
    <div style="width: 50pt; height: 40pt">b</div>
    <div style="display: flex; flex-direction: column; align-self: stretch; width: 50pt">
        <div id="a" style="height: 50%"></div>
        <div id="b" style="height: 10pt"></div>
    </div>
</div>
HTML
,
                [
                    "a" => [[1, 100.0, 0.0, 50.0, 40.0]],
                    "b" => [[1, 100.0, 40.0, 50.0, 10.0]]
                ]
            ],
            "container with page-break-inside avoid" => [
                <<<HTML
<div style="height: 60pt"></div>
<div id="container" style="display: flex; page-break-inside: avoid">
    <div id="a" style="width: 50pt">
        <div style="height: 30pt"></div>
        <div style="height: 30pt"></div>
    </div>
    <div id="b" style="flex: 1; height: 20pt"></div>
</div>
HTML
,
                [
                    "container" => [[2, 0.0, 0.0, 300.0, 60.0]],
                    "a" => [[2, 0.0, 0.0, 50.0, 60.0]],
                    "b" => [[2, 50.0, 0.0, 250.0, 20.0]]
                ]
            ],
            "baseline moves an item over the end of the page" => [
                <<<HTML
<div style="display: flex; flex-wrap: wrap; align-items: baseline">
    <div id="a" style="width: 300pt; height: 30pt"></div>
    <div id="b" style="width: 50pt; height: 40pt">b</div>
    <div id="c" style="width: 50pt; height: 20pt; padding-top: 40pt">c</div>
    <div id="d" style="width: 300pt; height: 10pt"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 300.0, 30.0]],
                    "b" => [[2, 0.0, 40.0, 50.0, 40.0]],
                    "c" => [[2, 50.0, 0.0, 50.0, 60.0]],
                    "d" => [[2, 0.0, 80.0, 300.0, 10.0]]
                ]
            ],
            "baseline of a split line" => [
                <<<HTML
<div style="display: flex; align-items: baseline">
    <div id="a" style="width: 50pt">
        <div style="height: 60pt">a</div>
        <div style="height: 60pt">a</div>
    </div>
    <div id="b" style="width: 50pt; height: 80pt">b</div>
    <div id="c" style="width: 50pt; height: 20pt; padding-top: 40pt">c</div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 50.0, 60.0], [2, 0.0, 0.0, 50.0, 60.0]],
                    "b" => [[1, 50.0, 0.0, 50.0, 80.0]],
                    "c" => [[1, 100.0, 0.0, 50.0, 60.0]]
                ]
            ],
            "baseline of a line that is higher than the page" => [
                <<<HTML
<div style="height: 50pt"></div>
<div style="display: flex; align-items: baseline">
    <div id="a" style="width: 50pt; height: 70pt">a</div>
    <div id="b" style="width: 50pt; height: 20pt; padding-top: 50pt">b</div>
</div>
HTML
,
                [
                    "a" => [[2, 0.0, 0.0, 50.0, 70.0]],
                    "b" => [[2, 50.0, 0.0, 50.0, 70.0]]
                ]
            ],
            "baseline moves an item over the end of the first page" => [
                <<<HTML
<div style="display: flex; align-items: baseline">
    <div id="a" style="width: 50pt; height: 60pt">a</div>
    <div id="b" style="width: 50pt; height: 30pt; padding-top: 50pt">b</div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 50.0, 60.0]],
                    "b" => [[1, 50.0, 0.0, 50.0, 80.0]]
                ]
            ],
            "baseline in the page margin" => [
                <<<HTML
<div style="position: fixed; top: 100%; display: flex; align-items: baseline">
    <div id="a" style="width: 50pt; height: 15pt">a</div>
    <div id="b" style="width: 50pt; height: 15pt; padding-top: 12pt">b</div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 112.0, 50.0, 15.0]],
                    "b" => [[1, 50.0, 100.0, 50.0, 27.0]]
                ]
            ],
            "forced break in an item" => [
                <<<HTML
<div style="display: flex">
    <div id="a" style="width: 50pt">
        <div style="height: 20pt"></div>
        <div style="height: 30pt; page-break-before: always"></div>
    </div>
    <div id="b" style="width: 50pt; height: 10pt"></div>
</div>
<div id="c" style="height: 10pt"></div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 50.0, 20.0], [2, 0.0, 0.0, 50.0, 30.0]],
                    "b" => [[1, 50.0, 0.0, 50.0, 10.0]],
                    "c" => [[2, 0.0, 30.0, 300.0, 10.0]]
                ]
            ],
            "forced break before an item applies to its line" => [
                <<<HTML
<div id="a" style="height: 10pt"></div>
<div style="display: flex">
    <img id="b" src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4MCIgaGVpZ2h0PSI0MCIvPg==">
    <div id="c" style="width: 50pt; page-break-before: always"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 300.0, 10.0]],
                    "b" => [[2, 0.0, 0.0, 60.0, 30.0]],
                    "c" => [[2, 60.0, 0.0, 50.0, 30.0]]
                ]
            ],
            "forced break before an item at the top of the page" => [
                <<<HTML
<div style="display: flex">
    <div id="a" style="width: 50pt; height: 10pt"></div>
    <div id="b" style="width: 50pt; height: 10pt; page-break-before: always"></div>
</div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 50.0, 10.0]],
                    "b" => [[1, 50.0, 0.0, 50.0, 10.0]]
                ]
            ],
            "forced break after an item applies to its line" => [
                <<<HTML
<div style="display: flex">
    <div id="a" style="width: 50pt; height: 10pt; page-break-after: always"></div>
    <div id="b" style="width: 50pt; height: 10pt"></div>
</div>
<div id="c" style="height: 10pt"></div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 50.0, 10.0]],
                    "b" => [[1, 50.0, 0.0, 50.0, 10.0]],
                    "c" => [[2, 0.0, 0.0, 300.0, 10.0]]
                ]
            ],
            "forced break before an item at the top of a later page" => [
                <<<HTML
<div style="page-break-after: always; height: 10pt"></div>
<div style="display: flex">
    <div id="a" style="width: 50pt; height: 10pt; page-break-before: always"></div>
</div>
HTML
,
                [
                    "a" => [[2, 0.0, 0.0, 50.0, 10.0]]
                ]
            ],
            "forced break before an item next to a float" => [
                <<<HTML
<div style="float: left; width: 50pt; height: 40pt"></div>
<div style="display: flex">
    <div id="a" style="width: 50pt; height: 10pt; page-break-before: always"></div>
</div>
HTML
,
                [
                    "a" => [[2, 0.0, 0.0, 50.0, 10.0]]
                ]
            ],
            "forced break below a repeated table header" => [
                <<<HTML
<table style="border-collapse: collapse">
    <thead><tr><td style="padding: 0"><div style="width: 50pt; height: 20pt"></div></td></tr></thead>
    <tbody>
        <tr style="page-break-after: always"><td style="padding: 0"><div style="height: 30pt"></div></td></tr>
        <tr><td style="padding: 0">
            <div style="display: flex">
                <div id="a" style="width: 50pt; height: 10pt; page-break-before: always"></div>
            </div>
        </td></tr>
    </tbody>
</table>
HTML
,
                [
                    "a" => [[2, 0.0, 20.0, 50.0, 10.0]]
                ]
            ],
            "forced break in a fixed container" => [
                <<<HTML
<div id="a" style="height: 10pt">
    <div style="position: fixed; display: flex">
        <div style="page-break-after: always"></div>
    </div>
</div>
<div id="b" style="height: 10pt"></div>
HTML
,
                [
                    "a" => [[1, 0.0, 0.0, 300.0, 10.0]],
                    "b" => [[1, 0.0, 10.0, 300.0, 10.0]]
                ]
            ]
        ];
    }

    /**
     * @dataProvider pageBreakProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('pageBreakProvider')]
    public function testPageBreak(string $content, array $expected): void
    {
        $boxes = $this->getBoxes($content, 100);

        foreach ($expected as $id => $parts) {
            $this->assertEqualsWithDelta($parts, $boxes[$id] ?? [], 0.01, $id);
        }
    }
}
