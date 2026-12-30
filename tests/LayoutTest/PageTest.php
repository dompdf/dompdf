<?php
namespace Dompdf\Tests\LayoutTest;

use DOMElement;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\Options;
use Dompdf\Tests\TestCase;

class PageTest extends TestCase
{
    public static function pageBreakProvider(): array
    {
        return [
            // TODO: Heredocs can be nicely indented starting with PHP 7.3
            "one page" => [
                <<<HTML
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
        background-color: rgb(0, 0, 0, 0.05);
    }

    .box {
        height: 400pt;
        background-color: lightblue;
    }
</style>
</head>
<body><div class="box"></div></body>
</html>
HTML
,
                1,
                ["box" => 1]
            ],
            "two pages" => [
                <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
    @page {
        size: 400pt 400pt;
        margin: 0;
    }

    @page :first {
        margin-bottom: 100pt;
    }

    body {
        background-color: rgb(0, 0, 0, 0.05);
    }

    .box {
        height: 400pt;
        background-color: lightblue;
    }
</style>
</head>
<body><div class="box"></div></body>
</html>
HTML
,
                2,
                ["box" => 2]
            ],
            "bottom margin does not have to fit" => [
                <<<HTML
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

    .a {
        height: 200pt;
    }

    .b {
        height: 150pt;
        margin-bottom: 100pt;
    }

    .c {
        height: 10pt;
    }
</style>
</head>
<body><div class="a"></div><div class="b"></div><div class="c"></div></body>
</html>
HTML
,
                2,
                ["a" => 1, "b" => 1, "c" => 2]
            ],
            "bottom margin does not hide overflow" => [
                <<<HTML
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

    .a {
        height: 200pt;
    }

    .b {
        height: 250pt;
        margin-bottom: 100pt;
    }

    .c {
        height: 10pt;
    }
</style>
</head>
<body><div class="a"></div><div class="b"></div><div class="c"></div></body>
</html>
HTML
,
                2,
                ["a" => 1, "b" => 2, "c" => 2]
            ],
            "bottom padding of a parent is not reserved before a break" => [
                <<<HTML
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

    .wrap {
        padding-bottom: 100pt;
    }

    .a {
        height: 200pt;
    }

    .b {
        height: 150pt;
    }

    .c {
        height: 100pt;
    }
</style>
</head>
<body>
<div class="wrap">
    <div class="a"></div>
    <div class="b"></div>
    <div class="c"></div>
</div>
</body>
</html>
HTML
,
                2,
                ["a" => 1, "b" => 1, "c" => 2]
            ],
            "bottom padding of a parent has to fit at the end" => [
                <<<HTML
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

    .wrap {
        padding-bottom: 100pt;
    }

    .a {
        height: 200pt;
    }

    .b {
        height: 150pt;
    }

    .c {
        height: 100pt;
    }
</style>
</head>
<body>
<div class="wrap">
    <div class="a"></div>
    <div class="b"></div>
</div>
</body>
</html>
HTML
,
                2,
                ["a" => 1, "b" => 2]
            ],
            "paragraph with a large bottom margin is not moved as a whole" => [
                <<<HTML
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

    .p {
        margin: 0 0 300pt 0;
        font-size: 12pt;
        line-height: 120pt;
    }

    .c {
        height: 10pt;
    }
</style>
</head>
<body>
<p class="p">A<br>B<br>C</p>
<div class="c"></div>
</body>
</html>
HTML
,
                2,
                ["p" => 1, "c" => 2]
            ],
        ];
    }

    /**
     * @dataProvider pageBreakProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('pageBreakProvider')]
    public function testPageBreak(
        string $html,
        int $pageCount,
        array $expectedPages
    ): void {
        $elementPages = [];

        $options = new Options();

        // Use callback to inspect frame tree
        $dompdf = new Dompdf($options);
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame, Canvas $canvas) use ($expectedPages, &$elementPages) {
                    $node = $frame->get_node();

                    if (!($node instanceof DOMElement)) {
                        return;
                    }

                    $class = $node->getAttribute("class");

                    if (isset($expectedPages[$class])) {
                        $elementPages[$class] = $canvas->get_page_number();
                    }
                }
            ]
        ]);

        $dompdf->loadHtml($html);
        $dompdf->render();

        $this->assertSame($pageCount, $dompdf->getCanvas()->get_page_count());

        foreach ($expectedPages as $class => $pageNumber) {
            $this->assertSame($pageNumber, $elementPages[$class] ?? 0);
        }
    }

    /**
     * The page area is 400pt high, images are 100pt wide.
     */
    public static function oversizedContentProvider(): array
    {
        $src = "data:image/svg+xml;base64," . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>');
        $img = function (string $class, int $height, string $style = "display: block;") use ($src): string {
            return "<img class=\"$class\" src=\"$src\" style=\"width: 100pt; height: {$height}pt; $style\">";
        };
        $a = $img("a", 600);
        $b = $img("b", 600);
        $inline = $img("a", 600, "");
        $clip = "height: 300pt; overflow: hidden;";

        return [
            // Nothing on the page before the image
            "image" => [$a, 1, ["a" => 1]],
            "inline image" => [$inline, 1, ["a" => 1]],
            "image in clipped box" => ["<div style=\"$clip\">$a</div>", 1, ["a" => 1]],
            "inline image in clipped box" => ["<div style=\"$clip\">\n$inline\n</div>", 1, ["a" => 1]],
            "nested boxes" => ["<div>\n<div>\n<div style=\"$clip\">\n$a</div></div></div>", 1, ["a" => 1]],
            "relative position" => [
                "<div style=\"$clip position: relative;\">" . $img("a", 600, "display: block; position: relative; left: -50pt; top: -100pt;")
                    . "<div class=\"b\" style=\"position: absolute; left: 0; top: 0;\">B</div></div>",
                1,
                ["a" => 1, "b" => 1]
            ],
            "padding and border" => ["<div style=\"padding: 20pt; border: 5pt solid;\">$a</div>", 1, ["a" => 1]],
            "after absolute box" => ["<div><div style=\"position: absolute;\">B</div>$a</div>", 1, ["a" => 1]],
            "after fixed box" => ["<div style=\"position: fixed;\">B</div><div>$a</div>", 1, ["a" => 1]],
            "list item" => ["<ul><li>$a</li></ul>", 1, ["a" => 1]],
            "table" => ["<table><tr><td>$a</td></tr></table>", 1, ["a" => 1]],
            "table with text in cells" => ["<table><tr><td class=\"b\">B</td><td>C<br>$a</td></tr></table>", 1, ["a" => 1, "b" => 1]],
            "empty box" => ["<div><div class=\"a\" style=\"height: 600pt;\"></div></div>", 1, ["a" => 1]],

            // Content that follows still moves to the next page
            "text after image" => ["<div>$a<p class=\"b\">B</p></div>", 2, ["a" => 1, "b" => 2]],
            "two images" => ["<div>$a$b</div>", 2, ["a" => 1, "b" => 2]],
            "two inline images" => ["<div style=\"width: 150pt;\">" . $inline . $img("b", 600, "") . "</div>", 2, ["a" => 1, "b" => 2]],
            "two clipped boxes" => ["<div style=\"$clip\">$a</div><div style=\"$clip\">$b</div>", 2, ["a" => 1, "b" => 2]],
            "table row after image" => ["<table><tr><td>$a</td></tr><tr class=\"b\"><td>B</td></tr></table>", 2, ["a" => 1, "b" => 2]],
            "image on second page" => ["<div class=\"b\" style=\"page-break-after: always;\">B</div><div>$a</div>", 2, ["a" => 2, "b" => 1]],

            // A break is useful if there is content before the image
            "text before box" => ["<p class=\"b\">B</p><div style=\"$clip\">$a</div>", 2, ["a" => 2, "b" => 1]],
            "text before image" => ["<div><p class=\"b\">B</p>$a</div>", 2, ["a" => 2, "b" => 1]],
            "text before inline image" => ["<div><span class=\"b\">B</span> $inline</div>", 2, ["a" => 2, "b" => 1]],
            "float before image" => ["<div><div class=\"b\" style=\"float: left;\">B</div>$a</div>", 2, ["a" => 2, "b" => 1]],
            "table row before image" => ["<table><tr class=\"b\"><td>B</td></tr><tr><td>$a</td></tr></table>", 2, ["a" => 2, "b" => 1]],

            // Or if the image fits on the next page
            "fits without padding" => ["<div style=\"padding: 50pt 0;\">" . $img("a", 380) . "</div>", 2, ["a" => 2]],
            "fits without margin" => ["<div>" . $img("a", 380, "display: block; margin-top: 50pt;") . "</div>", 2, ["a" => 2]],
            "fits on larger next page" => ["<div>" . $img("a", 380) . "</div>", 2, ["a" => 2], "@page :first { margin-bottom: 100pt; }"],
            "too large for smaller next page" => [
                "<div style=\"padding-top: 50pt;\">" . $img("a", 380) . "</div>",
                1,
                ["a" => 1],
                "@page :left { margin-top: 100pt; }"
            ],
        ];
    }

    /**
     * No page should be left blank because of content that does not fit on any
     * page.
     *
     * @dataProvider oversizedContentProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('oversizedContentProvider')]
    public function testOversizedContent(
        string $content,
        int $pageCount,
        array $expectedPages,
        string $css = ""
    ): void {
        $this->testPageBreak(
            <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
    @page {
        size: 400pt 400pt;
        margin: 0;
    }

    $css

    body, p {
        margin: 0;
    }
</style>
</head>
<body>$content</body>
</html>
HTML
,
            $pageCount,
            $expectedPages
        );
    }
}
