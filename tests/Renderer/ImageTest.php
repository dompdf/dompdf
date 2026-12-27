<?php
namespace Dompdf\Tests\Renderer;

use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Dompdf\Options;
use Dompdf\Tests\TestCase;

class ImageTest extends TestCase
{
    private const CLIP = [0.0, 0.0, 60.0, 60.0];

    public static function objectFitProvider(): array
    {
        // The image is 60pt wide and 30pt high
        return [
            "initial" => ["width: 60pt; height: 60pt", [0.0, 0.0, 60.0, 60.0], null],
            "fill" => ["width: 60pt; height: 60pt; object-fit: fill", [0.0, 0.0, 60.0, 60.0], null],
            "contain" => ["width: 60pt; height: 60pt; object-fit: contain", [0.0, 15.0, 60.0, 30.0], null],
            "contain scale up" => ["width: 180pt; height: 60pt; object-fit: contain", [30.0, 0.0, 120.0, 60.0], null],
            "cover" => ["width: 60pt; height: 60pt; object-fit: cover", [-30.0, 0.0, 120.0, 60.0], self::CLIP],
            "cover same ratio" => ["width: 120pt; height: 60pt; object-fit: cover", [0.0, 0.0, 120.0, 60.0], null],
            "none" => ["width: 80pt; height: 60pt; object-fit: none", [10.0, 15.0, 60.0, 30.0], null],
            "none overflow" => ["width: 20pt; height: 20pt; object-fit: none", [-20.0, -5.0, 60.0, 30.0], [0.0, 0.0, 20.0, 20.0]],
            "scale-down small box" => ["width: 30pt; height: 30pt; object-fit: scale-down", [0.0, 7.5, 30.0, 15.0], null],
            "scale-down large box" => ["width: 80pt; height: 60pt; object-fit: scale-down", [10.0, 15.0, 60.0, 30.0], null],
            "auto size" => ["object-fit: cover", [0.0, 0.0, 60.0, 30.0], null],
            "position keyword" => ["width: 60pt; height: 60pt; object-fit: cover; object-position: right", [-60.0, 0.0, 120.0, 60.0], self::CLIP],
            "position percentage" => ["width: 60pt; height: 60pt; object-fit: cover; object-position: 25%", [-15.0, 0.0, 120.0, 60.0], self::CLIP],
            "position length" => ["width: 60pt; height: 60pt; object-fit: contain; object-position: 0 20pt", [0.0, 20.0, 60.0, 30.0], null],
            "position calc" => ["width: 60pt; height: 60pt; object-fit: contain; object-position: 0 calc(100% - 5pt)", [0.0, 25.0, 60.0, 30.0], null],
            "position out of the box" => ["width: 60pt; height: 60pt; object-position: 10pt 0", [10.0, 0.0, 60.0, 60.0], self::CLIP],
            "content box" => ["width: 60pt; height: 60pt; padding: 5pt; object-fit: cover", [-25.0, 5.0, 120.0, 60.0], [5.0, 5.0, 60.0, 60.0]]
        ];
    }

    /**
     * @dataProvider objectFitProvider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('objectFitProvider')]
    public function testObjectFit(string $style, array $expectedImage, ?array $expectedClip): void
    {
        $svg = base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="80" height="40"></svg>');
        $dompdf = new Dompdf(new Options(["dpi" => 96]));
        $canvas = new class([0.0, 0.0, 400.0, 300.0], "portrait", $dompdf) extends CPDF {
            public $images = [];
            public $clips = [];

            public function image($img, $x, $y, $w, $h, $resolution = "normal")
            {
                $this->images[] = [$x, $y, $w, $h];
            }

            public function clipping_rectangle($x1, $y1, $w, $h)
            {
                $this->clips[] = [$x1, $y1, $w, $h];
                parent::clipping_rectangle($x1, $y1, $w, $h);
            }
        };
        $dompdf->setCanvas($canvas);
        $dompdf->loadHtml(
            "<style>@page { size: 400pt 300pt; margin: 0; } body { margin: 0; } img { display: block; }</style>"
            . "<img src=\"data:image/svg+xml;base64,$svg\" style=\"$style\">"
        );
        $dompdf->render();

        $this->assertCount(1, $canvas->images);
        $this->assertEqualsWithDelta($expectedImage, $canvas->images[0], 0.001);
        $this->assertCount($expectedClip === null ? 0 : 1, $canvas->clips);

        if ($expectedClip !== null) {
            $this->assertEqualsWithDelta($expectedClip, $canvas->clips[0], 0.001);
        }
    }
}
