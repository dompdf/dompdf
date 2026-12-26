<?php
namespace Dompdf\Tests\LayoutTest;

use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\Tests\TestCase;

class CounterPageBreakTest extends TestCase
{
    public static function counterProvider(): array
    {
        $before = 'li::before { counter-increment: item; content: counters(item, ".") "."; }';
        $item = 'li { counter-increment: item; } li::before { content: counters(item, ".") "."; }';
        $nested = '<div style="height: 140pt;"></div><ol><li>a</li>'
            . '<li style="page-break-inside: avoid;"><ol><li>b</li><li>c</li><li>d</li><li>e</li></ol></li>'
            . '<li>f</li></ol>';
        $cell = '<tr><td><ol><li>a<ol><li>b</li><li>c</li></ol></li></ol></td></tr>';

        return [
            "nested list, counter incremented on generated content" => [
                "<style>$before</style>$nested",
                [["1."], ["2.", "2.1.", "2.2.", "2.3.", "2.4.", "3."]]
            ],
            "nested list, counter incremented on list item" => [
                "<style>$item</style>$nested",
                [["1."], ["2.", "2.1.", "2.2.", "2.3.", "2.4.", "3."]]
            ],
            "nested lists in table cells" => [
                "<style>$before</style><div style=\"height: 140pt;\"></div><table>$cell$cell$cell</table>",
                [["1.", "1.1.", "1.2."], ["1.", "1.1.", "1.2.", "1.", "1.1.", "1.2."]]
            ],
            "list that is not moved" => [
                "<style>$before</style><div style=\"height: 140pt;\"></div>"
                    . '<ol><li>a</li><li>b<ol><li>c</li><li>d</li><li>e</li><li>f</li></ol></li><li>g</li></ol>',
                [["1.", "2.", "2.1.", "2.2."], ["2.3.", "2.4.", "3."]]
            ]
        ];
    }

    /**
     * @dataProvider counterProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('counterProvider')]
    public function testCountersAfterPageBreak(string $html, array $expected): void
    {
        $numbers = [];
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([[
            "event" => "begin_frame",
            "f" => function (AbstractFrameDecorator $frame, $canvas) use (&$numbers) {
                if ($frame->is_text_node()
                    && $frame->get_parent()->get_node()->nodeName === "dompdf_generated"
                ) {
                    $numbers[$canvas->get_page_number() - 1][] = $frame->get_text();
                }
            }
        ]]);
        $dompdf->loadHtml(
            '<!DOCTYPE html><style>@page { size: 200pt 200pt; margin: 0; }'
            . ' body { margin: 0; font: 10pt/12pt Helvetica; } table { border-spacing: 0; }'
            . " ol { counter-reset: item; list-style: none; margin: 0; padding: 0; }</style>$html"
        );
        $dompdf->render();

        $this->assertSame($expected, $numbers);
    }

    public function testDecrementCountersWithoutIncrement(): void
    {
        $value = null;
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([[
            "event" => "begin_page_render",
            "f" => function (AbstractFrameDecorator $frame) use (&$value) {
                $child = $frame->get_first_child();
                $child->reset_counter("test", 10);
                $child->decrement_counters(["test" => 1]);
                $value = $frame->counter_value("test");
            }
        ]]);
        $dompdf->loadHtml("<!DOCTYPE html><p>text</p>");
        $dompdf->render();

        $this->assertSame("9", $value);
    }
}
