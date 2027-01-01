<?php
namespace Dompdf\Tests\Css;

use Dompdf\Css\AttributeTranslator;
use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\Tests\TestCase;

final class AttributeTranslatorTest extends TestCase
{
    public static function attributeToStyleTranslationProvider(): array
    {
        return [
            // TODO: Heredocs can be nicely indented starting with PHP 7.3
            "list type ol" => [
                <<<HTML
<ol type="1"></ol>
<ol type="a"></ol>
<ol type="A"></ol>
<ol type="i"></ol>
<ol type="I"></ol>
HTML
,
                [
                    "ol" => [
                        ["list-style-type" => "decimal"],
                        ["list-style-type" => "lower-alpha"],
                        ["list-style-type" => "upper-alpha"],
                        ["list-style-type" => "lower-roman"],
                        ["list-style-type" => "upper-roman"]
                    ]
                ]
            ],
            "list type ul" => [
                <<<HTML
<ul type="1"></ul>
<ul type="a"></ul>
<ul type="A"></ul>
<ul type="i"></ul>
<ul type="I"></ul>
HTML
,
                [
                    "ul" => [
                        ["list-style-type" => "decimal"],
                        ["list-style-type" => "lower-alpha"],
                        ["list-style-type" => "upper-alpha"],
                        ["list-style-type" => "lower-roman"],
                        ["list-style-type" => "upper-roman"]
                    ]
                ]
            ],
            "list type li" => [
                <<<HTML
<ol>
    <li type="1"></li>
    <li type="a"></li>
    <li type="A"></li>
    <li type="i"></li>
    <li type="I"></li>
</ol>
HTML
,
                [
                    "li" => [
                        ["list-style-type" => "decimal"],
                        ["list-style-type" => "lower-alpha"],
                        ["list-style-type" => "upper-alpha"],
                        ["list-style-type" => "lower-roman"],
                        ["list-style-type" => "upper-roman"]
                    ]
                ]
            ],
            "hr size" => [
                <<<HTML
<hr>
<hr size="1">
<hr size="1" noshade>
<hr size="2">
<hr size="5">
<hr size=" 005 ">
HTML
,
                [
                    "hr" => [
                        ["border-top-width" => 0.75, "border-bottom-width" => 0.75],
                        ["border-top-width" => 0.75, "border-bottom-width" => 0.0],
                        ["border-top-width" => 0.75, "border-bottom-width" => 0.0],
                        ["border-top-width" => 0.75, "border-bottom-width" => 0.75],
                        ["border-top-width" => 1.875, "border-bottom-width" => 1.875],
                        ["border-top-width" => 1.875, "border-bottom-width" => 1.875]
                    ]
                ]
            ],
            "hr size invalid" => [
                <<<HTML
<hr size="0">
<hr size="">
<hr size="5abc">
<hr size="5.5">
HTML
,
                [
                    "hr" => [
                        ["border-top-width" => 0.75, "border-bottom-width" => 0.75],
                        ["border-top-width" => 0.75, "border-bottom-width" => 0.75],
                        ["border-top-width" => 0.75, "border-bottom-width" => 0.75],
                        ["border-top-width" => 0.75, "border-bottom-width" => 0.75]
                    ]
                ]
            ]
        ];
    }

    public function testInvalidHrSizeDoesNotTranslateToBorderWidth(): void
    {
        $document = new \DOMDocument();
        $node = $document->createElement("hr");

        foreach (["2abc", "2.5", "5abc", "5.5", "+2", "-2", "2e1"] as $size) {
            $node->setAttribute("size", $size);
            $node->removeAttribute(AttributeTranslator::$_style_attr);
            AttributeTranslator::translate_attributes(new Frame($node));

            $this->assertSame("", $node->getAttribute(AttributeTranslator::$_style_attr), $size);
        }
    }

    /**
     * The expected styles defines the nodes to check by node name. For each
     * name, the corresponding nodes have to match the expected styles in
     * order before render.
     *
     * @dataProvider attributeToStyleTranslationProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('attributeToStyleTranslationProvider')]
    public function testAttributeToStyleTranslation(
        string $body,
        array $expectedStyles
    ): void {
        $styles = array_fill_keys(array_keys($expectedStyles), []);

        // Use callback to inspect frame tree
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_frame",
                "f" => function (AbstractFrameDecorator $frame) use ($expectedStyles, &$styles) {
                    $node = $frame->get_node();
                    $name = $node->nodeName;

                    if (isset($expectedStyles[$name])) {
                        $translateProp = function ($prop) {
                            return str_replace("-", "_", $prop);
                        };

                        $style = $frame->get_style();
                        $index = count($styles[$name]);
                        $keys = array_keys($expectedStyles[$name][$index]);
                        $props = array_map($translateProp, $keys);
                        $values = array_map(function ($prop) use ($style) {
                            return $style->$prop;
                        }, $props);

                        $styles[$name][] = array_combine($keys, $values);
                    }
                }
            ]
        ]);

        $dompdf->loadHtml("<html><body>$body</body></html>");
        $dompdf->render();

        $this->assertSame($expectedStyles, $styles);
    }
}
