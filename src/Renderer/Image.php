<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\Renderer;

use Dompdf\Frame;
use Dompdf\FrameDecorator\Image as ImageFrameDecorator;
use Dompdf\Helpers;
use Dompdf\Image\Cache;

/**
 * Image renderer
 *
 * @package dompdf
 */
class Image extends Block
{
    /**
     * @param ImageFrameDecorator $frame
     */
    function render(Frame $frame)
    {
        $style = $frame->get_style();
        $node = $frame->get_node();
        $border_box = $frame->get_border_box();

        $this->_set_opacity($frame->get_opacity($style->opacity));

        // Render background & borders
        $this->_render_background($frame, $border_box);
        $this->_render_border($frame, $border_box);
        $this->_render_outline($frame, $border_box);

        $content_box = $frame->get_content_box();
        [$x, $y, $w, $h] = $content_box;

        $src = $frame->get_image_url();

        if (Cache::is_broken($src) && ($alt = $node->getAttribute("alt")) !== "") {
            $font = $style->font_family;
            $size = $style->font_size;
            $word_spacing = $style->word_spacing;
            $letter_spacing = $style->letter_spacing;

            $this->_canvas->text(
                $x,
                $y,
                $alt,
                $font,
                $size,
                $style->color,
                $word_spacing,
                $letter_spacing
            );
        } elseif ($w > 0 && $h > 0) {
            [$img_x, $img_y, $img_w, $img_h] = $this->resolve_object_box($frame, $content_box);

            $has_border_radius = $style->has_border_radius();
            $overflows = Helpers::lengthLess($img_x, $x)
                || Helpers::lengthLess($img_y, $y)
                || Helpers::lengthGreater($img_x + $img_w, $x + $w)
                || Helpers::lengthGreater($img_y + $img_h, $y + $h);

            if ($has_border_radius) {
                [$tl, $tr, $br, $bl] = $style->resolve_border_radius($border_box, $content_box);
                $this->_canvas->clipping_roundrectangle($x, $y, $w, $h, $tl, $tr, $br, $bl);
            } elseif ($overflows) {
                $this->_canvas->clipping_rectangle($x, $y, $w, $h);
            }

            $this->_canvas->image($src, $img_x, $img_y, $img_w, $img_h, $style->image_resolution);

            if ($has_border_radius || $overflows) {
                $this->_canvas->clipping_end();
            }
        }

        $this->addNamedDest($node);
        $this->debugBlockLayout($frame, "blue");
    }

    /**
     * Get the box to draw the image in, according to `object-fit` and
     * `object-position`.
     *
     * @link https://www.w3.org/TR/css-images-3/#sizing-and-positioning
     *
     * @param ImageFrameDecorator $frame
     * @param float[]             $content_box The content box of the frame as `[x, y, width, height]`.
     *
     * @return float[] The box of the image as `[x, y, width, height]`. It can be larger than the content box.
     */
    protected function resolve_object_box(ImageFrameDecorator $frame, array $content_box): array
    {
        $style = $frame->get_style();
        [$x, $y, $w, $h] = $content_box;
        [$img_width, $img_height] = $frame->get_intrinsic_dimensions();

        if (Cache::is_broken($frame->get_image_url()) || $img_width <= 0 || $img_height <= 0) {
            return [$x, $y, $w, $h];
        }

        $img_w = $frame->resample($img_width);
        $img_h = $frame->resample($img_height);
        $contain = min($w / $img_w, $h / $img_h);

        switch ($style->object_fit) {
            case "contain":
                $scale = $contain;
                break;
            case "cover":
                $scale = max($w / $img_w, $h / $img_h);
                break;
            case "none":
                $scale = 1.0;
                break;
            case "scale-down":
                $scale = min($contain, 1.0);
                break;
            default:
                $scale = null;
                break;
        }

        $img_w = $scale === null ? $w : $img_w * $scale;
        $img_h = $scale === null ? $h : $img_h * $scale;

        // A percentage refers to the space that the image leaves in the box
        [$pos_x, $pos_y] = $style->object_position;
        $x += (float) $style->length_in_pt($pos_x, $w - $img_w);
        $y += (float) $style->length_in_pt($pos_y, $h - $img_h);

        return [$x, $y, $img_w, $img_h];
    }
}
