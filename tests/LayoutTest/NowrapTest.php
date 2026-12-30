<?php
namespace Dompdf\Tests\LayoutTest;

use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\FrameDecorator\Text;
use Dompdf\Tests\TestCase;

class NowrapTest extends TestCase
{
    /**
     * All text is set in 10pt Courier, so that every character is 6pt wide.
     */
    public static function nowrapProvider(): array
    {
        $img = "<img src=\"data:image/svg+xml;base64," . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>') . "\" style=\"width: 12pt; height: 5pt;\">";

        return [
            // The unbreakable part is `"Terms")`, 8 characters
            "break before text" => [12, 'aaa (the <span class="n">"<u>Terms</u>")</span> bbb', ['aaa (the', '"Terms") bbb']],
            "break before inline" => [16, 'aaa (the <span class="n">"<u>Terms</u>")</span> bbb', ['aaa (the', '"Terms") bbb']],
            "exact fit" => [17, 'aaa (the <span class="n">"<u>Terms</u>")</span> bbb', ['aaa (the "Terms")', 'bbb']],
            "nobr" => [16, 'aaa (the <nobr>"<u>Terms</u>")</nobr> bbb', ['aaa (the', '"Terms") bbb']],
            "inline first" => [8, 'aaa <span class="n"><u>bbb</u>cc</span> d', ['aaa', 'bbbcc d']],
            "inline last" => [8, 'aaa <span class="n">bb<u>ccc</u></span> d', ['aaa', 'bbccc d']],
            "nested inlines" => [10, 'aaa <span class="n"><b>b<i>c<u>d</u>e</i>f</b><i>gh</i></span> i', ['aaa', 'bcdefgh i']],
            "start of inline parent" => [8, '<b>aaa <span class="n">bb<u>ccc</u></span> d</b>', ['aaa', 'bbccc d']],
            "generated content" => [10, 'aaa <span class="n q">bbbbb</span> c', ['aaa', '<bbbbb> c']],
            "empty inline" => [8, 'aaa <span class="n">bb<a></a><u>ccc</u></span> d', ['aaa', 'bbccc d']],

            // White space
            "inner spaces" => [12, 'aaa <span class="n">b <u>c d</u> e f</span> g', ['aaa', 'b c d e f g']],
            "space at start" => [8, 'aaa<span class="n"> bb<u>ccc</u></span> d', ['aaa', 'bbccc d']],
            "hanging space at end" => [9, 'aaa <span class="n">bb<u>ccc</u> </span>', ['aaa bbccc']],
            "separate parts" => [8, 'aaa <span class="n">b<u>b</u></span> <span class="n">c<u>c</u></span> d', ['aaa bb', 'cc d']],

            // Longer than the line
            "overflow" => [6, 'aaa <span class="n">bbbb<u>cccc</u>dd</span> eee', ['aaa', 'bbbbccccdd', 'eee']],
            "overflow at start" => [6, '<span class="n">bbbb<u>cccc</u><a></a>dd</span> eee', ['bbbbccccdd', 'eee']],
            "overflow in block" => [6, '<div class="n">aaa <u>bbb</u> ccc</div>', ['aaa bbb ccc']],

            // Decorations of inline elements take up space
            "padding of parent" => [10, 'aaa <span class="n" style="padding-right: 6pt;">bb<u>ccc</u>d</span> e', ['aaa', 'bbcccd e']],
            "padding and border of child" => [9, 'aaa <span class="n">bb<u style="padding: 0 2pt; border: 1pt solid;">ccc</u></span> d', ['aaa', 'bbccc d']],
            "decorations fit" => [10, 'aaa <span class="n">bb<u style="padding: 0 2pt; border: 1pt solid;">cc</u></span> d', ['aaa bbcc', 'd']],

            // Text indent of 3 characters
            "text indent" => [11, '<div style="text-indent: 18pt;">aaa <span class="n">bb<u>ccc</u></span> d</div>', ['aaa', 'bbccc d']],

            // Forced breaks
            "br in nowrap" => [8, 'aaa <span class="n">bb<br><u>cccccc</u></span> d', ['aaa bb', 'cccccc d']],
            "pre" => [8, 'aaa <span style="white-space: pre;">b<u>b' . "\n" . 'ccc</u>ddd</span> e', ['aaa bb', 'cccddd e']],
            "pre moved" => [8, 'aaa <span style="white-space: pre;">bbb<u>bb' . "\n" . 'c</u>d</span> e', ['aaa', 'bbbbb', 'cd e']],
            "pre overflow" => [6, '<pre>aaa <b>bbb</b> <i>ccc</i>' . "\n" . 'd</pre>', ['aaa bbb ccc', 'd']],

            // Text next to images can still be separated from them
            "image" => [8, 'aaa <span class="n">b<u>b</u>' . $img . '<u>c</u>c</span> d', ['aaa bb', 'cc d']],

            // Regular text
            "normal text" => [8, 'aaa <u>bbb</u> ccc ddd', ['aaa bbb', 'ccc ddd']],
            "normal text in nowrap" => [8, '<span class="n">aa<span style="white-space: normal;"> bbb ccc ddd</span></span>', ['aa bbb', 'ccc ddd']],
            "single nowrap text" => [8, 'aaa <span class="n">bb ccc</span> d', ['aaa', 'bb ccc d']],
        ];
    }

    /**
     * @dataProvider nowrapProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('nowrapProvider')]
    public function testNowrap(int $width, string $content, array $expected): void
    {
        foreach (["left", "right", "justify"] as $align) {
            $lines = $this->getLines("text-align: $align; width: " . ($width * 6) . "pt;", $content);
            $this->assertSame($expected, array_column($lines, "text"), "text-align: $align");
        }
    }

    public function testNowrapMovesBelowFloat(): void
    {
        $lines = $this->getLines(
            "width: 72pt;",
            '<div style="float: left; width: 36pt; height: 15pt;"></div><span class="n">bbbb<u>cccc</u></span> d'
        );

        $this->assertSame(["bbbbcccc d"], array_column($lines, "text"));
        $this->assertGreaterThanOrEqual(15.0, $lines[0]["y"]);
    }

    public function testNowrapInTableCell(): void
    {
        $lines = $this->getLines(
            "width: 60pt;",
            '<table style="border-spacing: 0;"><tr><td style="padding: 0;" class="n">aa <b>bb</b> <i>cc</i> </td></tr></table>'
        );

        $this->assertSame(["aa bb cc"], array_column($lines, "text"));
    }

    private function getLines(string $style, string $content): array
    {
        $lines = [];

        // Use callback to inspect frame tree
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame) use (&$lines) {
                    if ($frame instanceof Text && $frame->get_text() !== "") {
                        $y = $frame->get_position("y");
                        $key = (string) round($y, 2);
                        $lines[$key]["y"] = $y;
                        $lines[$key]["text"] = ($lines[$key]["text"] ?? "") . $frame->get_text();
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
        font: 10pt Courier;
    }

    b, i {
        font-weight: normal;
        font-style: normal;
    }

    pre {
        margin: 0;
        font: 10pt Courier;
    }

    .n {
        white-space: nowrap;
    }

    .q::before {
        content: "<";
    }

    .q::after {
        content: ">";
    }
</style>
</head>
<body><div style="$style">$content</div></body>
</html>
HTML
        );
        $dompdf->render();

        return array_map(function (array $line) {
            $line["text"] = rtrim($line["text"]);
            return $line;
        }, array_values($lines));
    }
}
