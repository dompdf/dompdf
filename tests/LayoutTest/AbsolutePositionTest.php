<?php
namespace Dompdf\Tests\LayoutTest;

use DOMElement;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\Helpers;
use Dompdf\Options;
use Dompdf\Tests\TestCase;

class AbsolutePositionTest extends TestCase
{
    public static function autoHeightPositionedAncestorProvider(): array
    {
        return [
            // TODO: Heredocs can be nicely indented starting with PHP 7.3
            "percentage height after in-flow content" => [
                <<<HTML
<div style="position: relative;">
    <div style="height: 100pt;"></div>
    <div id="target" style="position: absolute; top: 0; height: 80%;"></div>
</div>
HTML
,
                0.0,
                0.0,
                80.0
            ],
            "percentage height before in-flow content with top 0" => [
                <<<HTML
<div style="position: relative;">
    <div id="target" style="position: absolute; top: 0; height: 80%;"></div>
    <div style="height: 100pt;"></div>
</div>
HTML
,
                0.0,
                0.0,
                80.0
            ],
            "static position preserved before in-flow content" => [
                <<<HTML
<div style="position: relative;">
    <div id="target" style="position: absolute; height: 50%;"></div>
    <div style="height: 100pt;"></div>
</div>
HTML
,
                0.0,
                0.0,
                50.0
            ],
            "static position preserved between in-flow blocks" => [
                <<<HTML
<div style="position: relative;">
    <div style="height: 40pt;"></div>
    <div id="target" style="position: absolute; height: 50%;"></div>
    <div style="height: 60pt;"></div>
</div>
HTML
,
                0.0,
                40.0,
                50.0
            ],
            "bottom 0 aligned to auto-height parent" => [
                <<<HTML
<div style="position: relative;">
    <div style="height: 100pt;"></div>
    <div id="target" style="position: absolute; bottom: 0; height: 20pt;"></div>
</div>
HTML
,
                0.0,
                80.0,
                20.0
            ],
            "top 0 bottom 0 stretches to auto-height parent" => [
                <<<HTML
<div style="position: relative;">
    <div style="height: 100pt;"></div>
    <div id="target" style="position: absolute; top: 10pt; bottom: 10pt;"></div>
</div>
HTML
,
                0.0,
                10.0,
                80.0
            ],
            "percentage top and height with padding and border" => [
                <<<HTML
<div style="position: relative; border: 5pt solid black; padding: 10pt;">
    <div style="height: 80pt;"></div>
    <div id="target" style="position: absolute; top: 50%; height: 25%;"></div>
</div>
HTML
,
                15.0,
                55.0,
                25.0
            ],
            "nested inside static wrapper" => [
                <<<HTML
<div style="position: relative;">
    <div>
        <div id="target" style="position: absolute; top: 0; height: 50%;"></div>
    </div>
    <div style="height: 100pt;"></div>
</div>
HTML
,
                0.0,
                0.0,
                50.0
            ],
            "relative offset applied to parent and deferred child" => [
                <<<HTML
<div style="position: relative; top: 20pt; left: 10pt;">
    <div style="height: 100pt;"></div>
    <div id="target" style="position: absolute; bottom: 0; height: 30%;"></div>
</div>
HTML
,
                10.0,
                90.0,
                30.0
            ],
            "nested absolute inside auto-height bottom-aligned absolute" => [
                <<<HTML
<div style="position: relative;">
    <div style="height: 200pt;"></div>
    <div style="position: absolute; bottom: 0;">
        <div style="height: 60pt;"></div>
        <div id="target" style="position: absolute; bottom: 0; height: 50%;"></div>
    </div>
</div>
HTML
,
                0.0,
                170.0,
                30.0
            ],
            "parent clamped by min-height" => [
                <<<HTML
<div style="position: relative; min-height: 120pt;">
    <div style="height: 40pt;"></div>
    <div id="target" style="position: absolute; top: 0; height: 50%;"></div>
</div>
HTML
,
                0.0,
                0.0,
                60.0
            ],
            "parent clamped by max-height" => [
                <<<HTML
<div style="position: relative; height: 200pt; max-height: 100pt;">
    <div id="target" style="position: absolute; top: 0; height: 50%;"></div>
</div>
HTML
,
                0.0,
                0.0,
                50.0
            ],
            "empty auto-height parent with padding" => [
                <<<HTML
<div style="position: relative; padding: 20pt;">
    <div id="target" style="position: absolute; top: 0; height: 50%;"></div>
</div>
HTML
,
                20.0,
                0.0,
                20.0
            ],
            "positioned table cell expanded by sibling cell" => [
                <<<HTML
<table style="border-collapse: collapse; width: 200pt;">
    <tr>
        <td style="position: relative; padding: 0; width: 100pt;">
            <div id="target" style="position: absolute; bottom: 0; height: 50%;"></div>
            <div style="height: 20pt;"></div>
        </td>
        <td style="padding: 0; width: 100pt;">
            <div style="height: 100pt;"></div>
        </td>
    </tr>
</table>
HTML
,
                0.0,
                50.0,
                50.0
            ],
            "positioned table" => [
                <<<HTML
<table style="position: relative; border-collapse: collapse; width: 200pt;">
    <tr>
        <td style="padding: 0;">
            <div id="target" style="position: absolute; bottom: 0; height: 40%;"></div>
            <div style="height: 100pt;"></div>
        </td>
    </tr>
</table>
HTML
,
                0.0,
                60.0,
                40.0
            ],
            "positioned table row" => [
                <<<HTML
<table style="border-collapse: collapse; width: 200pt;">
    <tr style="position: relative;">
        <td style="padding: 0;">
            <div id="target" style="position: absolute; bottom: 0; height: 50%;"></div>
            <div style="height: 20pt;"></div>
        </td>
        <td style="padding: 0;">
            <div style="height: 100pt;"></div>
        </td>
    </tr>
</table>
HTML
,
                0.0,
                50.0,
                50.0
            ],
            "positioned table row group" => [
                <<<HTML
<table style="border-collapse: collapse; width: 200pt;">
    <tbody style="position: relative;">
        <tr>
            <td style="padding: 0;">
                <div id="target" style="position: absolute; bottom: 0; height: 50%;"></div>
                <div style="height: 60pt;"></div>
            </td>
        </tr>
        <tr>
            <td style="padding: 0;">
                <div style="height: 40pt;"></div>
            </td>
        </tr>
    </tbody>
</table>
HTML
,
                0.0,
                50.0,
                50.0
            ],
            "absolutely positioned table inside auto-height parent" => [
                <<<HTML
<div style="position: relative;">
    <div style="height: 100pt;"></div>
    <table id="target" style="position: absolute; top: 0; height: 50%; border-collapse: collapse;">
        <tr><td style="padding: 0;">x</td></tr>
    </table>
</div>
HTML
,
                0.0,
                0.0,
                50.0
            ],
            "floated positioned parent" => [
                <<<HTML
<div style="float: right; position: relative; width: 100pt;">
    <div style="height: 80pt;"></div>
    <div id="target" style="position: absolute; left: 10pt; bottom: 0; height: 50%;"></div>
</div>
HTML
,
                310.0,
                40.0,
                40.0
            ],
            "inline-block positioned parent" => [
                <<<HTML
<div style="display: inline-block; position: relative; width: 100pt;">
    <div style="height: 80pt;"></div>
    <div id="target" style="position: absolute; bottom: 0; height: 50%;"></div>
</div>
HTML
,
                0.0,
                40.0,
                40.0
            ],
        ];
    }

    /**
     * @dataProvider autoHeightPositionedAncestorProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('autoHeightPositionedAncestorProvider')]
    public function testAutoHeightPositionedAncestor(
        string $body,
        float $expectedX,
        float $expectedY,
        float $expectedHeight
    ): void {
        $box = null;

        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame) use (&$box) {
                    $node = $frame->get_node();
                    if ($node instanceof DOMElement && $node->getAttribute("id") === "target") {
                        $box = $frame->get_border_box();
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
        size: 400pt 400pt;
        margin: 0;
    }

    body {
        margin: 0;
    }
</style>
</head>
<body>
$body
</body>
</html>
HTML
        );
        $dompdf->render();

        $this->assertNotNull($box, "Target frame was not rendered.");
        $this->assertTrue(
            Helpers::lengthEqual($expectedX, $box["x"]),
            "Failed asserting that x position {$box['x']} is equal to $expectedX."
        );
        $this->assertTrue(
            Helpers::lengthEqual($expectedY, $box["y"]),
            "Failed asserting that y position {$box['y']} is equal to $expectedY."
        );
        $this->assertTrue(
            Helpers::lengthEqual($expectedHeight, $box["h"]),
            "Failed asserting that height {$box['h']} is equal to $expectedHeight."
        );
    }

    public function testAbsoluteImageInsideAutoHeightPositionedAncestor(): void
    {
        $box = null;
        $options = new Options();
        $options->setChroot([__DIR__ . "/../_files"]);

        $dompdf = new Dompdf($options);
        $dompdf->setBasePath(__DIR__);
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame) use (&$box) {
                    $node = $frame->get_node();
                    if ($node instanceof DOMElement && $node->getAttribute("id") === "target") {
                        $box = $frame->get_border_box();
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
        size: 400pt 400pt;
        margin: 0;
    }

    body {
        margin: 0;
    }
</style>
</head>
<body>
<div style="position: relative;">
    <div style="height: 100pt;"></div>
    <img id="target" src="../_files/red-dot.png" style="position: absolute; bottom: 0; height: 50%;">
</div>
</body>
</html>
HTML
        );
        $dompdf->render();

        $this->assertNotNull($box);
        $this->assertTrue(
            Helpers::lengthEqual(50.0, $box["y"]),
            "Failed asserting that y position {$box['y']} is equal to 50.0."
        );
        $this->assertTrue(
            Helpers::lengthEqual(50.0, $box["h"]),
            "Failed asserting that height {$box['h']} is equal to 50.0."
        );
    }

    public function testCountersPreservedInDocumentOrderForDeferredAbsoluteFrames(): void
    {
        $texts = [];
        $firstHeight = null;

        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame) use (&$texts, &$firstHeight) {
                    $node = $frame->get_node();
                    if ($node instanceof DOMElement && $node->hasAttribute("id")) {
                        $id = $node->getAttribute("id");
                        $texts[$id] = $node->textContent;
                        if ($id === "first") {
                            $firstHeight = $frame->get_border_box()["h"];
                        }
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
        size: 400pt 400pt;
        margin: 0;
    }

    body {
        margin: 0;
        counter-reset: item;
    }

    .item {
        counter-increment: item;
    }

    .item::before {
        content: counter(item);
    }
</style>
</head>
<body>
<div style="position: relative;">
    <div id="first" class="item" style="position: absolute; top: 0; height: 50%;"></div>
    <div id="second" class="item" style="height: 100pt;"></div>
</div>
</body>
</html>
HTML
        );
        $dompdf->render();

        $this->assertSame("1", $texts["first"] ?? null);
        $this->assertSame("2", $texts["second"] ?? null);
        $this->assertTrue(
            Helpers::lengthEqual(50.0, $firstHeight),
            "Failed asserting that first height $firstHeight is equal to 50.0."
        );
    }

    public function testDeferredAbsoluteFramesAcrossPageBreak(): void
    {
        $results = [];

        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame, Canvas $canvas) use (&$results) {
                    $node = $frame->get_node();
                    if ($node instanceof DOMElement && $node->hasAttribute("id")) {
                        $box = $frame->get_border_box();
                        $results[$node->getAttribute("id")] = [
                            "page" => $canvas->get_page_number(),
                            "y" => $box["y"],
                            "h" => $box["h"]
                        ];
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
        size: 400pt 400pt;
        margin: 0;
    }

    body {
        margin: 0;
    }
</style>
</head>
<body>
<div style="position: relative;">
    <div id="abs1" style="position: absolute; top: 0; height: 50%;"></div>
    <div style="height: 200pt;"></div>
    <div style="page-break-inside: avoid;">
        <div id="abs2" style="position: absolute; bottom: 0; height: 40%;"></div>
        <div style="height: 250pt;"></div>
    </div>
</div>
</body>
</html>
HTML
        );
        $dompdf->render();

        $this->assertSame(2, $dompdf->getCanvas()->get_page_count());
        $this->assertArrayHasKey("abs1", $results);
        $this->assertArrayHasKey("abs2", $results);

        $this->assertSame(1, $results["abs1"]["page"]);
        $this->assertTrue(
            Helpers::lengthEqual(100.0, $results["abs1"]["h"]),
            "Failed asserting that abs1 height {$results['abs1']['h']} is equal to 100.0."
        );

        $this->assertSame(2, $results["abs2"]["page"]);
        $this->assertTrue(
            Helpers::lengthEqual(150.0, $results["abs2"]["y"]),
            "Failed asserting that abs2 y {$results['abs2']['y']} is equal to 150.0."
        );
        $this->assertTrue(
            Helpers::lengthEqual(100.0, $results["abs2"]["h"]),
            "Failed asserting that abs2 height {$results['abs2']['h']} is equal to 100.0."
        );
    }

    public function testPushedPositionedParentResetsDeferredFramesAndCounters(): void
    {
        $results = [];

        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame, Canvas $canvas) use (&$results) {
                    $node = $frame->get_node();
                    if ($node instanceof DOMElement && $node->hasAttribute("id")) {
                        $box = $frame->get_border_box();
                        $results[$node->getAttribute("id")] = [
                            "page" => $canvas->get_page_number(),
                            "y" => $box["y"],
                            "h" => $box["h"],
                            "text" => $node->textContent
                        ];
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
        size: 400pt 400pt;
        margin: 0;
    }

    body {
        margin: 0;
        counter-reset: item;
    }

    .item {
        counter-increment: item;
    }

    .item::before {
        content: counter(item);
    }
</style>
</head>
<body>
<div style="height: 250pt;"></div>
<div style="position: relative; page-break-inside: avoid;">
    <div id="first" class="item" style="position: absolute; bottom: 0; height: 50%;"></div>
    <div id="second" class="item" style="height: 200pt;"></div>
</div>
</body>
</html>
HTML
        );
        $dompdf->render();

        $this->assertSame(2, $dompdf->getCanvas()->get_page_count());
        $this->assertSame(2, $results["first"]["page"] ?? null);
        $this->assertSame("1", $results["first"]["text"] ?? null);
        $this->assertTrue(
            Helpers::lengthEqual(100.0, $results["first"]["y"]),
            "Failed asserting that first y {$results['first']['y']} is equal to 100.0."
        );
        $this->assertTrue(
            Helpers::lengthEqual(100.0, $results["first"]["h"]),
            "Failed asserting that first height {$results['first']['h']} is equal to 100.0."
        );
        $this->assertSame(2, $results["second"]["page"] ?? null);
        $this->assertSame("2", $results["second"]["text"] ?? null);
    }
}
