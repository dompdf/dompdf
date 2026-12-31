<?php
namespace Dompdf\Tests\LayoutTest;

use DOMElement;
use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\FrameDecorator\Text;
use Dompdf\Tests\TestCase;

class JustifyTest extends TestCase
{
    /**
     * Render the given content into a justified block of 300pt width, and
     * determine for each line where its last visible character or box ends, and
     * the extra spacing applied to its text.
     */
    private function layoutLines(string $content, string $style): array
    {
        $lines = [];

        $dompdf = new Dompdf();
        $dompdf->setBasePath(__DIR__);

        // Use callback to inspect frame tree
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame) use ($dompdf, &$lines) {
                    $node = $frame->get_node();

                    if (!($node instanceof DOMElement) || $node->getAttribute("id") !== "block") {
                        return;
                    }

                    foreach ($frame->get_line_boxes() as $line) {
                        $end = null;
                        $spacing = 0.0;

                        foreach ($line->get_frames() as $child) {
                            $width = $child->get_margin_width();

                            if ($child instanceof Text) {
                                $text = rtrim($child->get_text());

                                if ($text === "") {
                                    continue;
                                }

                                // Only the standard space character is
                                // stretched when text is written to the PDF
                                $childStyle = $child->get_style();
                                $spacing = $child->get_text_spacing();
                                $width = $dompdf->getFontMetrics()->getTextWidth(
                                    $text,
                                    $childStyle->font_family,
                                    $childStyle->font_size
                                ) + substr_count($text, " ") * $spacing;
                            }

                            $end = $child->get_position("x") + $width;
                        }

                        if ($end !== null) {
                            $lines[] = ["end" => $end, "spacing" => $spacing];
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
        size: 400pt 300pt;
        margin: 0;
    }

    body {
        margin: 0;
    }

    #block {
        width: 300pt;
        font: 12pt Courier;
        text-align: justify;
        $style
    }

    img, .box {
        display: inline-block;
        width: 10pt;
        height: 10pt;
    }
</style>
</head>
<body><div id="block">$content</div></body>
</html>
HTML
        );
        $dompdf->render();

        return $lines;
    }

    public static function justifiedLinesProvider(): array
    {
        $rest = "eiusmod tempor incididunt ut labore et dolore magna aliqua";
        $image = "<img src=\"../_files/red-dot.png\">";
        $box = "<span class=\"box\"></span>";

        return [
            "plain text" => ["Lorem ipsum dolor sit amet, consectetur $rest"],
            "inline elements around words" => ["Lorem <b>ipsum</b> dolor <i>sit amet,</i> consectetur $rest"],
            "issue 547" => [
                "asdasdas asasd<span>as</span> <strong>AAA</strong> zxczxczx asdasd asd qweqwe1 2312 dasdasd zxczxczx "
                . "qe qweqweqwasdas dadasd23232 323asdxc zxc a a da3 12312 ad asd as w ew e 23 32 4 4 3 ad d da "
                . "sdasdasdas adasdqe 1231 3asdas ad asd"
            ],
            "inline elements next to punctuation" => ["Lorem (<b>ipsum</b>), \"<i>dolor</i>\", <u>sit</u>; amet $rest"],
            "inline elements inside words" => ["Lo<b>rem</b> ip<i>s<u>u</u></i>m dolor sit amet, $rest"],
            "image with spaces" => ["Lorem $image ipsum dolor $image sit amet, $rest"],
            "image without spaces" => ["Lorem{$image}ipsum dolor{$image} sit amet, $rest"],
            "inline-block with spaces" => ["Lorem $box ipsum dolor $box sit amet, $rest"],
            "inline-block without spaces" => ["Lorem{$box}ipsum dolor {$box}{$box}sit amet, $rest"],
            "inline-block at the end of a line" => [
                "Lorem ipsum dolor sit amet, eiusmod te $box incididuntutlabore x"
            ],
            "no-break space" => ["Lorem&nbsp;ipsum dolor sit amet, $rest"],
            "text indent" => ["Lorem (<b>ipsum</b>) dolor sit amet, $rest", "text-indent: 40pt;"],
            "float left" => ["<div style=\"float: left; width: 50pt; height: 50pt;\"></div>Lorem (<b>ipsum</b>) dolor $rest"],
            "float right" => [
                "<div style=\"float: right; width: 50pt; height: 50pt;\"></div>Lorem (<b>ipsum</b>) dolor $rest",
                "",
                250.0
            ],
            // The preserved space at the end of each line takes up 7.2pt
            "preserved indentation" => [
                "    Lorem ipsum dolor sit amet consect eiusmodtempor",
                "white-space: pre-wrap;",
                292.8
            ],
            "preserved spaces" => [
                "Lorem  (<b>ipsum</b>)   dolor sit    amet, $rest",
                "white-space: pre-wrap;",
                292.8
            ],
        ];
    }

    /**
     * @dataProvider justifiedLinesProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('justifiedLinesProvider')]
    public function testJustifiedLinesEndAtEdge(string $content, string $style = "", float $edge = 300.0): void
    {
        $lines = $this->layoutLines($content, $style);
        $lastLine = array_pop($lines);

        $this->assertNotEmpty($lines);
        foreach ($lines as $i => $line) {
            $this->assertEqualsWithDelta($edge, $line["end"], 0.001, "Line $i");
        }

        $this->assertLessThan($edge, $lastLine["end"]);
        $this->assertSame(0.0, $lastLine["spacing"]);
    }

    public static function unjustifiedLineProvider(): array
    {
        return [
            "forced line break" => ["Lorem (<b>ipsum</b>) dolor<br>sit"],
            "preserved line break after indented word" => ["    Lorem\nipsum", "white-space: pre-wrap;"],
            "preserved line break after inline element" => ["Lo<b>re</b>m <b>ipsum\n</b>dolor", "white-space: pre-wrap;"],
            "preserved line break with collapsed spaces" => ["Lorem  ipsum\n  dolor", "white-space: pre-line;"],
            "preserved line break without wrapping" => ["Lorem  ipsum\n  dolor", "white-space: pre;"],
            "single word" => ["Lo<b>re</b>m <span class=\"box\" style=\"width: 290pt;\"></span>"],
        ];
    }

    /**
     * @dataProvider unjustifiedLineProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unjustifiedLineProvider')]
    public function testLineIsNotJustified(string $content, string $style = ""): void
    {
        $lines = $this->layoutLines($content, $style);

        $this->assertCount(2, $lines);
        $this->assertSame(0.0, $lines[0]["spacing"]);
        $this->assertLessThan(200.0, $lines[0]["end"]);
    }

    public static function overflowingLineProvider(): array
    {
        $longWord = str_repeat("a", 35);

        return [
            "no wrapping" => ["<span style=\"white-space: nowrap;\">Lorem ipsum $longWord</span> sit"],
            "preserved space at the end" => ["Lo<b>re</b>m $longWord sit", "white-space: pre-wrap;"],
        ];
    }

    /**
     * @dataProvider overflowingLineProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('overflowingLineProvider')]
    public function testOverflowingLineIsNotCompressed(string $content, string $style = ""): void
    {
        $lines = $this->layoutLines($content, $style);

        $this->assertCount(2, $lines);
        $this->assertSame(0.0, $lines[0]["spacing"]);
    }
}
