<?php
namespace Dompdf\Tests\LayoutTest;

use DOMElement;
use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\Tests\TestCase;

class FloatTest extends TestCase
{
    public static function clearProvider(): array
    {
        return [
            "no clearance" => [
                '<div class="right">First</div><div class="right" id="target">Second</div>',
                [100, 0, 1]
            ],
            "clear both" => [
                '<div class="right">First</div><div class="right both" id="target">Second</div>',
                [150, 20, 1]
            ],
            "clear matching side" => [
                '<div class="left">First</div><div class="left clear-left" id="target">Second</div>',
                [0, 20, 1]
            ],
            "clear opposite side" => [
                '<div class="right">First</div><div class="right clear-left" id="target">Second</div>',
                [100, 0, 1]
            ],
            "clear a float on the other edge" => [
                '<div class="left">First</div><div class="right clear-left" id="target">Second</div>',
                [150, 20, 1]
            ],
            "later floats stay at or below the cleared float" => [
                '<div class="right">First</div><div class="right both">Second</div>'
                . '<div class="right" id="target">Third</div>',
                [100, 20, 1]
            ],
            "clearance runs before the page boundary check" => [
                '<div class="right" style="height: 190pt">First</div>'
                . '<div class="right both" id="target">Second</div>',
                [150, 0, 2]
            ],
            "clearance does not cross formatting contexts" => [
                '<div class="right">First</div><article style="overflow: hidden">'
                . '<div class="right both" id="target">Second</div></article>',
                [150, 0, 1]
            ]
        ];
    }

    /** @dataProvider clearProvider */
    #[\PHPUnit\Framework\Attributes\DataProvider('clearProvider')]
    public function testFloatClearance(string $body, array $expected): void
    {
        $position = null;
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame, $canvas) use (&$position) {
                    $node = $frame->get_node();
                    if ($node instanceof DOMElement && $node->getAttribute("id") === "target") {
                        $position = [$frame->get_position("x"), $frame->get_position("y"), $canvas->get_page_number()];
                    }
                }
            ]
        ]);

        $dompdf->loadHtml(<<<HTML
<!doctype html>
<style>
    @page { size: 200pt 200pt; margin: 0; }
    body { margin: 0; }
    div { width: 50pt; height: 20pt; }
    .left { float: left; }
    .right { float: right; }
    .both { clear: both; }
    .clear-left { clear: left; }
</style>
$body
HTML
        );
        $dompdf->render();

        $this->assertEquals($expected, $position);
    }
}
