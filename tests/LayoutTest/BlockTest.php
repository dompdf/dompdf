<?php
namespace Dompdf\Tests\LayoutTest;

use DOMElement;
use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\Helpers;
use Dompdf\Tests\TestCase;

class BlockTest extends TestCase
{
    /**
     * The containing block of the `box` element starts at 50pt and is 300pt
     * high. For fixed position, it is the 400pt high page.
     */
    public static function minMaxHeightProvider(): array
    {
        return [
            // In flow
            "in-flow min" => ["min-height: 100pt;", 0, 50.0, 100.0],
            "in-flow max" => ["max-height: 100pt;", 200, 50.0, 100.0],
            "in-flow percentage" => ["min-height: 50%;", 0, 50.0, 150.0],
            "in-flow min over max" => ["min-height: 200pt; max-height: 100pt;", 0, 50.0, 200.0],

            // Absolute, auto height
            "absolute min" => ["position: absolute; top: 0; min-height: 200pt;", 20, 50.0, 200.0],
            "absolute min smaller than content" => ["position: absolute; top: 0; min-height: 50pt;", 80, 50.0, 80.0],
            "absolute max" => ["position: absolute; top: 0; max-height: 100pt;", 200, 50.0, 100.0],
            "absolute max larger than content" => ["position: absolute; top: 0; max-height: 100pt;", 80, 50.0, 80.0],
            "absolute static position" => ["position: absolute; min-height: 100pt;", 20, 50.0, 100.0],

            // Absolute, fixed height
            "absolute height below min" => ["position: absolute; top: 0; height: 50pt; min-height: 100pt;", 0, 50.0, 100.0],
            "absolute height above max" => ["position: absolute; top: 0; height: 200pt; max-height: 100pt;", 0, 50.0, 100.0],
            "absolute min over max" => ["position: absolute; top: 0; min-height: 200pt; max-height: 100pt;", 0, 50.0, 200.0],

            // Aligned to the bottom, the top edge has to move
            "absolute bottom min" => ["position: absolute; bottom: 20pt; min-height: 100pt;", 20, 230.0, 100.0],
            "absolute bottom max" => ["position: absolute; bottom: 20pt; max-height: 100pt;", 200, 230.0, 100.0],
            "absolute bottom padding and border" => ["position: absolute; bottom: 0; min-height: 100pt; padding: 10pt; border: 5pt solid black;", 20, 220.0, 130.0],

            // Height determined by top and bottom
            "absolute top and bottom min" => ["position: absolute; top: 10pt; bottom: 10pt; min-height: 350pt;", 0, 60.0, 350.0],
            "absolute top and bottom max" => ["position: absolute; top: 10pt; bottom: 10pt; max-height: 100pt;", 0, 60.0, 100.0],

            // Auto margins take up the space that is left
            "absolute centered max" => ["position: absolute; top: 0; bottom: 0; margin: auto 0; max-height: 100pt;", 0, 150.0, 100.0],
            "absolute centered min" => ["position: absolute; top: 0; bottom: 0; margin: auto 0; height: 50pt; min-height: 100pt;", 0, 150.0, 100.0],
            "absolute auto top margin" => ["position: absolute; top: 0; bottom: 0; margin-top: auto; height: 50pt; min-height: 100pt;", 0, 250.0, 100.0],

            // Percentages
            "absolute percentage min" => ["position: absolute; top: 0; min-height: 50%;", 20, 50.0, 150.0],
            "absolute percentage max" => ["position: absolute; top: 0; max-height: 25%;", 200, 50.0, 75.0],

            // Fixed
            "fixed min" => ["position: fixed; top: 0; min-height: 100pt;", 20, 0.0, 100.0],
            "fixed bottom min" => ["position: fixed; bottom: 0; min-height: 100pt;", 20, 300.0, 100.0],
            "fixed bottom max" => ["position: fixed; bottom: 0; max-height: 100pt;", 200, 300.0, 100.0],
            "fixed percentage min" => ["position: fixed; top: 0; min-height: 50%;", 20, 0.0, 200.0],
        ];
    }

    /**
     * @dataProvider minMaxHeightProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('minMaxHeightProvider')]
    public function testMinMaxHeight(
        string $style,
        int $contentHeight,
        float $expectedY,
        float $expectedHeight
    ): void {
        $y = null;
        $height = null;

        // Use callback to inspect frame tree
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame) use (&$y, &$height) {
                    $node = $frame->get_node();

                    if ($node instanceof DOMElement && $node->getAttribute("class") === "box") {
                        [, $y, , $height] = $frame->get_border_box();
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
        padding-top: 50pt;
    }

    .parent {
        position: relative;
        height: 300pt;
    }
</style>
</head>
<body>
<div class="parent"><div class="box" style="$style"><div style="height: {$contentHeight}pt;"></div></div></div>
</body>
</html>
HTML
        );
        $dompdf->render();

        $this->assertTrue(
            Helpers::lengthEqual($expectedY, $y),
            "Failed asserting that y position $y is equal to $expectedY."
        );
        $this->assertTrue(
            Helpers::lengthEqual($expectedHeight, $height),
            "Failed asserting that height $height is equal to $expectedHeight."
        );
    }
}
