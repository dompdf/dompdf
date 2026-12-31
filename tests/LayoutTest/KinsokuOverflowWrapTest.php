<?php
namespace Dompdf\Tests\LayoutTest;

use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\FrameDecorator\Text as TextFrame;
use Dompdf\Tests\TestCase;

class KinsokuOverflowWrapTest extends TestCase
{
    public static function wrapProvider(): array
    {
        return [
            ["break-word"],
            ["anywhere"],
        ];
    }

    /**
     * @dataProvider wrapProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrapProvider')]
    public function testJapanesePunctuationDoesNotStartLine($wrap)
    {
        $text = "春の気配が漂い始め、まだ少し冷たい風の中で桜が一斉に咲き誇る。";
        $box = $this->renderedWidth("春の気配が漂い始め", $wrap) + 0.5;
        $lines = $this->renderLines($text, $box, $wrap);

        $this->assertGreaterThan(1, count($lines));
        $this->assertSame($text, implode("", $lines));
        $this->assertSame("春の気配が漂い始", $lines[0]);
        $this->assertNotSame("、", mb_substr($lines[1], 0, 1, "UTF-8"));
    }

    /**
     * @dataProvider wrapProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrapProvider')]
    public function testPeriodDoesNotStartLine($wrap)
    {
        $text = "春の気配が漂い始め、まだ少し冷たい風の中で桜が一斉に咲き誇る。";
        $box = $this->renderedWidth("春の気配が漂い始め、", $wrap) + 0.5;
        $lines = $this->renderLines($text, $box, $wrap);

        $this->assertGreaterThan(1, count($lines));
        $this->assertSame($text, implode("", $lines));
        $this->assertNotSame("。", mb_substr($lines[count($lines) - 1], 0, 1, "UTF-8"));
    }

    /**
     * @dataProvider wrapProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrapProvider')]
    public function testOpeningBracketDoesNotEndLine($wrap)
    {
        $text = "あいう「えおかきくけこ";
        $box = $this->renderedWidth("あいう「", $wrap) + 0.5;
        $lines = $this->renderLines($text, $box, $wrap);

        $this->assertGreaterThan(1, count($lines));
        $this->assertSame($text, implode("", $lines));
        $this->assertNotSame("「", mb_substr($lines[0], -1, 1, "UTF-8"));
    }

    /**
     * @dataProvider wrapProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrapProvider')]
    public function testLineWidthStaysWithinBox($wrap)
    {
        $text = "春の気配が漂い始め、まだ少し冷たい風の中で桜が一斉に咲き誇る。";
        $box = $this->renderedWidth("春の気配が漂い始め", $wrap) + 0.5;
        $rows = $this->renderRows($text, $box, $wrap);

        $this->assertGreaterThan(1, count($rows));
        foreach ($rows as $row) {
            $this->assertLessThanOrEqual($box + 0.01, $row["w"]);
        }
    }

    /**
     * @dataProvider wrapProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrapProvider')]
    public function testAsciiOverflowWrapIsUnchanged($wrap)
    {
        $text = "AAAA,BBBB";
        $box = $this->renderedWidth("AAAA", $wrap) + 0.5;
        $lines = $this->renderLines($text, $box, $wrap);

        $this->assertGreaterThan(1, count($lines));
        $this->assertSame($text, implode("", $lines));
        $this->assertSame(",", mb_substr($lines[1], 0, 1, "UTF-8"));
    }

    /**
     * @dataProvider wrapProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrapProvider')]
    public function testOneCharacterLineIsKept($wrap)
    {
        $text = "あ、あい";
        $box = $this->renderedWidth("あ", $wrap) + 0.5;
        $lines = $this->renderLines($text, $box, $wrap);

        $this->assertGreaterThan(1, count($lines));
        $this->assertSame($text, implode("", $lines));
        $this->assertSame("あ", $lines[0]);
    }

    private function renderedWidth($text, $wrap)
    {
        $rows = $this->renderRows($text, 400.0, $wrap);
        $this->assertNotEmpty($rows);

        return $rows[0]["w"];
    }

    private function renderLines($text, $boxPt, $wrap)
    {
        return array_map(function (array $row) {
            return $row["text"];
        }, $this->renderRows($text, $boxPt, $wrap));
    }

    private function renderRows($text, $boxPt, $wrap)
    {
        $safe = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
        $html = "<!DOCTYPE html><html><head><meta charset=\"UTF-8\"><style>
            @page { margin: 0; }
            html, body { margin: 0; padding: 0; }
            body { font-family: \"DejaVu Sans\"; font-size: 12pt; }
            p { margin: 0; width: {$boxPt}pt; overflow-wrap: {$wrap}; }
        </style></head><body><p>{$safe}</p></body></html>";

        $rows = [];
        $dompdf = new Dompdf();
        $dompdf->setPaper([0, 0, $boxPt + 40, 600], "portrait");
        $dompdf->loadHtml($html, "UTF-8");
        $dompdf->setCallbacks([[
            "event" => "end_frame",
            "f" => function (Frame $frame) use (&$rows) {
                if (!$frame instanceof TextFrame) {
                    return;
                }

                $t = $frame->get_text();
                if ($t === null || $t === "") {
                    return;
                }

                $rows[] = ["text" => $t, "w" => $frame->get_margin_width()];
            }
        ]]);
        $dompdf->render();

        return $rows;
    }
}
