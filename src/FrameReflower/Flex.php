<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\FrameReflower;

use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\FrameDecorator\Block as BlockFrameDecorator;
use Dompdf\FrameDecorator\Flex as FlexFrameDecorator;
use Dompdf\FrameDecorator\Image as ImageFrameDecorator;
use Dompdf\Helpers;

/**
 * Reflows flex containers
 *
 * https://www.w3.org/TR/css-flexbox-1/
 *
 * All positions of items are relative to the content box of the container.
 *
 * @package dompdf
 */
class Flex extends Block
{
    /**
     * Frame for this reflower
     *
     * @var FlexFrameDecorator
     */
    protected $_frame;

    /**
     * The laid-out items, grouped by line. A column has a single line.
     *
     * @var array[][]
     */
    private $lines = [];

    /**
     * @var float
     */
    private $content_height = 0.0;

    /**
     * Whether percentages refer to the height of the container.
     *
     * @var bool
     */
    private $definite = false;

    function __construct(FlexFrameDecorator $frame)
    {
        parent::__construct($frame);
    }

    public function reset(): void
    {
        parent::reset();

        $this->lines = [];
        $this->content_height = 0.0;
        $this->definite = false;
    }

    public function get_min_max_child_width(): array
    {
        if ($this->_min_max_child_cache !== null) {
            return $this->_min_max_child_cache;
        }

        $this->_frame->normalize();

        $style = $this->_frame->get_style();
        $row = $this->_frame->is_row();
        $wrap = $style->flex_wrap !== "nowrap";
        $items = $this->_frame->get_items();
        $gaps = max(count($items) - 1, 0) * (float) $style->length_in_pt($style->column_gap, 0);
        $height = is_float($style->height) ? $this->clamp_height($style->height, null) : null;
        $low = [];
        $high = [];

        foreach ($items as $item) {
            $reflower = $item->get_reflower();
            $this->set_item_content($item);
            $item_style = $item->get_style();
            $extra = $this->get_extra_width($item);
            [$min_content, $max_content] = $this->get_content_widths($item, $extra, $height);
            $min = $min_content;
            $max = $max_content;

            if (!$item->is_table()) {
                [$min, $max] = $reflower->get_min_max_content_width();
            }

            if ($item instanceof ImageFrameDecorator && $item_style->width === "auto") {
                $max = Helpers::clamp(
                    $max_content,
                    $reflower->resolve_min_width(null),
                    $reflower->resolve_max_width(null)
                );
                $min = min($min, $max);
            }

            if ($row && is_float($item_style->flex_basis)) {
                $basis = Helpers::clamp(
                    $item_style->flex_basis,
                    $this->get_min_width($item, $min_content, null),
                    $reflower->resolve_max_width(null)
                );
                $flexed_min = $min;

                if ($item_style->flex_grow == 0) {
                    $flexed_min = min($flexed_min, $basis);
                    $max = min($max, $basis);
                }
                if ($item_style->flex_shrink == 0) {
                    $flexed_min = max($flexed_min, $basis);
                    $max = max($max, $basis);
                }
                if (!$wrap) {
                    $min = $flexed_min;
                }
            }

            $low[] = $min + $extra;
            $high[] = $max + $extra;
        }

        if ($items === []) {
            $min = $max = 0.0;
        } elseif (!$row) {
            $min = max($low);
            $max = max($high);
        } else {
            $min = $wrap ? max($low) : array_sum($low) + $gaps;
            $max = array_sum($high) + $gaps;
        }

        return $this->_min_max_child_cache = [$min, max($min, $max)];
    }

    protected function reflow_children(float $x, float $y, float $width, float $height): void
    {
        $frame = $this->_frame;
        $page = $frame->get_root();
        $frame->normalize();
        $this->definite = $frame->get_style()->height !== "auto";

        if ($this->definite) {
            $height = $this->clamp_height($height, $frame->get_containing_block("h"));
        }

        foreach ($frame->get_children() as $child) {
            if ($child->is_absolute()) {
                $child->set_containing_block($x, $y, $width, $height);
                $child->reflow($frame);
            }
        }

        // Place the items next to preceding floats. Floats within an item only
        // affect the item itself
        $line_box = $frame->get_current_line_box();
        $x += $line_box->left;
        $width = max($width - $line_box->left - $line_box->right, 0);
        $floats = $page->get_floating_frames();
        $this->remove_floats();

        if ($frame->is_row()) {
            $this->reflow_row($x, $y, $width, $height);
        } else {
            $this->reflow_column($x, $y, $width, $height);
        }

        foreach (array_reverse($floats) as $float) {
            $page->add_floating_frame($float);
        }
    }

    private function clamp_height(float $height, ?float $cbh): float
    {
        return Helpers::clamp($height, $this->resolve_min_height($cbh), $this->resolve_max_height($cbh));
    }

    private function reflow_row(float $x, float $y, float $width, float $height): void
    {
        $style = $this->_frame->get_style();
        $page = $this->_frame->get_root();
        $column_gap = (float) $style->length_in_pt($style->column_gap, $width);
        $row_gap = (float) $style->length_in_pt($style->row_gap, 0);
        $paged = is_finite($page->get_max_y($this->_frame));
        $offset = 0.0;

        foreach ($this->get_row_lines($width, $height, $column_gap) as $line) {
            $line = $this->position_row_items($line, $width, $column_gap);
            $multiple = count($line) > 1;
            $this->_frame->open_line(array_column($line, "frame"));

            if ($page->check_forced_page_break($line[0]["frame"])) {
                return;
            }

            foreach ($line as $i => $item) {
                $line[$i] = $this->reflow_item($item, $x, $y + $offset, $width, $height);

                if ($page->is_full()) {
                    if ($this->is_pushed($line[0]["frame"])) {
                        return;
                    }
                    if ($multiple) {
                        $page->set_full(false);
                    }
                }
            }

            if ($multiple) {
                $this->_frame->close_line(
                    array_column($line, "frame"),
                    array_map([$this, "is_stretched"], $line)
                );
            }

            // Items without any content on this page have been moved
            $line = array_values(array_filter($line, function (array $item) {
                return !$this->is_pushed($item["frame"]);
            }));

            $available = $paged ? $page->get_bottom_page_edge() - $y - $offset : INF;
            $split = $page->is_full();

            foreach ($line as $item) {
                $split = $split || $item["frame"]->is_split_off;
            }

            foreach ($line as $i => $item) {
                $line[$i]["split"] = $split;
                $line[$i]["y"] = $offset;
                $line[$i]["height"] = $item["frame"]->get_margin_height();
                $line[$i]["used_height"] = $item["frame"]->get_style()->height;

                if ($this->_frame->is_split) {
                    // Margins do not take up space at a page break
                    $line[$i]["height"] -= $item["frame"]->get_style()->margin_bottom;
                }

                if ($item["frame"]->is_split) {
                    $line[$i]["height"] = min($line[$i]["height"], $available);
                }

                $line[$i]["baseline"] = !$split && $this->get_align($item["frame"]) === "baseline"
                    && !$item["auto"]["margin_top"] && !$item["auto"]["margin_bottom"]
                    ? $this->get_baseline($item["frame"])
                    : null;
            }

            $baseline = max(array_merge([0.0], array_column($line, "baseline")));
            $overflow = false;

            foreach ($line as $i => $item) {
                $shift = $baseline - ($item["baseline"] ?? $baseline);

                if ($shift > 0) {
                    $line[$i]["y"] += $shift;
                    $this->move_item($item["frame"], $shift);

                    if (!$page->is_at_top($item["frame"]) && $page->check_page_break($item["frame"])) {
                        return;
                    }

                    $bottom = $line[$i]["y"] + $item["frame"]->get_margin_height()
                        - $item["frame"]->get_style()->margin_bottom;
                    $overflow = $overflow || Helpers::lengthGreater($bottom, $offset + $available);
                }
            }

            if ($overflow) {
                // The line is at the top of the page already
                foreach ($line as $i => $item) {
                    $this->move_item($item["frame"], $offset - $item["y"]);
                    $line[$i]["y"] = $offset;
                    $line[$i]["baseline"] = null;
                    $line[$i]["split"] = true;
                }
            }

            $this->lines[] = $line;
            $this->content_height = $offset + $this->get_line_height($line);
            $offset = $this->content_height + $row_gap;

            if ($page->is_full()) {
                return;
            }
        }
    }

    private function reflow_column(float $x, float $y, float $width, float $height): void
    {
        $style = $this->_frame->get_style();
        $page = $this->_frame->get_root();
        $gap = (float) $style->length_in_pt($style->row_gap, 0);
        $offset = 0.0;
        $this->lines = [[]];

        foreach ($this->_frame->get_items() as $child) {
            $this->_frame->open_line([$child]);

            if ($page->check_forced_page_break($child)) {
                return;
            }

            $item = $this->create_item($child, $width, $height);
            $item["size"] = $this->get_column_item_width($item, $width);
            $item["x"] = $this->get_cross_offset(
                $this->get_align($child),
                $width - $item["size"] - $item["extra"],
                $item["auto"]["margin_left"],
                $item["auto"]["margin_right"]
            );
            $item = $this->reflow_item($item, $x, $y + $offset, $width, $height);

            if ($page->is_full() && $this->is_pushed($child)) {
                return;
            }

            $item["y"] = $offset;
            $item["height"] = $child->get_margin_height();
            $this->lines[0][] = $item;
            $this->content_height = $offset + $item["height"];
            $offset = $this->content_height + $gap;

            if ($page->is_full()) {
                return;
            }
        }
    }

    /**
     * Resolve margins and padding of an item, and determine its flex base size
     * and its minimum and maximum width.
     *
     * Widths refer to the content box, except for tables, where they refer to
     * the border box.
     *
     * @param AbstractFrameDecorator $child
     * @param float                  $width  The inner width of the container.
     * @param float                  $height The inner height of the container.
     *
     * @return array
     */
    private function create_item(AbstractFrameDecorator $child, float $width, float $height): array
    {
        $style = $child->get_style();
        $reflower = $child->get_reflower();
        $auto = [];

        foreach (["margin", "padding"] as $type) {
            foreach (["top", "right", "bottom", "left"] as $side) {
                $prop = "{$type}_$side";
                $length = $style->length_in_pt($style->$prop, $width);
                $auto[$prop] = $length === "auto";
                $style->set_used($prop, $length === "auto" ? 0.0 : $length);
            }
        }

        foreach (["left", "right"] as $side) {
            if (Helpers::is_percent($style->$side)) {
                $style->set_used($side, (float) $style->length_in_pt($style->$side, $width));
            }
        }

        $specified_height = $style->height;
        $percentages = [];

        foreach (["height" => "auto", "min_height" => 0.0, "max_height" => "none"] as $prop => $initial) {
            if (Helpers::is_percent($style->$prop)) {
                $percentages[$prop] = $style->$prop;

                if ($this->_frame->get_style()->height === "auto") {
                    $style->set_used($prop, $initial);
                }
            }
        }

        $extra = $this->get_extra_width($child);

        if ($this->has_kept_width($child)) {
            $reflower->_set_content();
        } else {
            $this->set_item_content($child);
        }

        [$min_content, $max_content] = $this->get_content_widths($child, $extra, $this->definite ? $height : null);
        $basis = $style->flex_basis === "auto" ? $style->width : $style->flex_basis;

        return [
            "frame" => $child,
            "auto" => $auto,
            "extra" => $extra,
            "specified" => $style->length_in_pt($style->width, $width),
            "specified_height" => $specified_height,
            "percentages" => $percentages,
            "min_content" => $min_content,
            "max_content" => $max_content,
            "base" => in_array($basis, ["auto", "content"], true)
                ? $max_content
                : (float) $style->length_in_pt($basis, $width),
            "min" => $this->get_min_width($child, $min_content, $width),
            "max" => $reflower->resolve_max_width($width),
            "grow" => $style->flex_grow,
            "shrink" => $style->flex_shrink
        ];
    }

    /**
     * Set the counters and generated content of an item in document order.
     * Measuring skips the content of frames with a fixed width.
     *
     * @param AbstractFrameDecorator $frame
     */
    private function set_item_content(AbstractFrameDecorator $frame): void
    {
        $frame->get_reflower()->_set_content();

        foreach ($frame->get_children() as $child) {
            $this->set_item_content($child);
        }
    }

    /**
     * Whether the frame is a split-off part that keeps the width of its item.
     * There is no need to go through its remaining content on every page.
     *
     * @param AbstractFrameDecorator $child
     *
     * @return bool
     */
    private function has_kept_width(AbstractFrameDecorator $child): bool
    {
        return $child->is_split_off && is_float($child->get_style()->width);
    }

    /**
     * Get the minimum and maximum width of the content of an item, regardless
     * of its specified width.
     *
     * @param AbstractFrameDecorator $child
     * @param float                  $extra
     * @param float|null             $height The height that percentage heights refer to.
     *
     * @return float[]
     */
    private function get_content_widths(AbstractFrameDecorator $child, float $extra, ?float $height): array
    {
        $style = $child->get_style();

        if ($this->has_kept_width($child)) {
            return [$style->width, $style->width];
        }

        $min_max_width = $child->get_min_max_width();

        if ($child->is_table()) {
            return [$min_max_width["min"] - $extra, $min_max_width["max"] - $extra];
        }

        if ($child instanceof ImageFrameDecorator) {
            $width = $this->get_image_width($child, $height);

            return [$width, $width];
        }

        return $child->get_reflower()->get_min_max_child_width();
    }

    /**
     * Get the width that follows from the height of an image.
     *
     * @param ImageFrameDecorator $child
     * @param float|null          $height The height that percentage heights refer to.
     *
     * @return float
     */
    private function get_image_width(ImageFrameDecorator $child, ?float $height): float
    {
        $style = $child->get_style();
        [$image_width, $image_height] = $child->get_intrinsic_dimensions();
        $used_height = $height === null && Helpers::is_percent($style->height)
            ? "auto"
            : $style->length_in_pt($style->height, $height ?? 0);

        if ($used_height === "auto") {
            $used_height = $height !== null && $this->has_definite_stretch($child)
                ? $height - $this->get_extra_height($child)
                : $child->resample($image_height);
        }

        $used_height = Helpers::clamp(
            $used_height,
            $child->get_reflower()->resolve_min_height($height),
            $child->get_reflower()->resolve_max_height($height)
        );

        return $image_height > 0
            ? $used_height * $image_width / $image_height
            : $child->resample($image_width);
    }

    /**
     * Whether an item with an automatic height gets the height of the container.
     *
     * https://www.w3.org/TR/css-flexbox-1/#definite-sizes
     *
     * @param AbstractFrameDecorator $child
     *
     * @return bool
     */
    public function has_definite_stretch(AbstractFrameDecorator $child): bool
    {
        $container = $this->_frame->get_style();
        $style = $child->get_style();

        return $this->_frame->is_row()
            && $container->flex_wrap === "nowrap"
            && ($container->height !== "auto" || $this->is_stretched_flex_item($this->_frame))
            && $this->get_align($child) === "stretch"
            && $style->get_specified("margin_top") !== "auto"
            && $style->get_specified("margin_bottom") !== "auto";
    }

    /**
     * https://www.w3.org/TR/css-flexbox-1/#min-size-auto
     *
     * @param AbstractFrameDecorator $child
     * @param float                  $min_content
     * @param float|null             $width The inner width of the container.
     *
     * @return float
     */
    private function get_min_width(AbstractFrameDecorator $child, float $min_content, ?float $width): float
    {
        $style = $child->get_style();
        $reflower = $child->get_reflower();

        if ($style->min_width !== "auto") {
            return $reflower->resolve_min_width($width);
        }
        if ($style->overflow === "hidden") {
            return 0.0;
        }

        $specified = $style->width === "auto" || ($width === null && Helpers::is_percent($style->width))
            ? INF
            : (float) $style->length_in_pt($style->width, $width);

        return min($min_content, $specified, $reflower->resolve_max_width($width));
    }

    /**
     * Margins, borders, and padding of an item, as far as they are not part of
     * its width.
     *
     * @param AbstractFrameDecorator $child
     *
     * @return float
     */
    private function get_extra_width(AbstractFrameDecorator $child): float
    {
        $style = $child->get_style();
        $margins = (float) $style->length_in_pt($style->margin_left, 0)
            + (float) $style->length_in_pt($style->margin_right, 0);

        if ($child->is_table()) {
            return $margins;
        }

        return $margins + (float) $style->length_in_pt([
            $style->border_left_width,
            $style->border_right_width,
            $style->padding_left,
            $style->padding_right
        ], 0);
    }

    private function get_extra_height(AbstractFrameDecorator $child): float
    {
        $style = $child->get_style();

        return (float) $style->length_in_pt([
            $style->margin_top,
            $style->border_top_width,
            $style->padding_top,
            $style->padding_bottom,
            $style->border_bottom_width,
            $style->margin_bottom
        ], 0);
    }

    /**
     * Get the lines one by one, so that only the items on the current page are
     * measured.
     *
     * https://www.w3.org/TR/css-flexbox-1/#algo-line-break
     *
     * @param float $width  The inner width of the container.
     * @param float $height The inner height of the container.
     * @param float $gap
     *
     * @return \Generator
     */
    private function get_row_lines(float $width, float $height, float $gap): \Generator
    {
        $wrap = $this->_frame->get_style()->flex_wrap !== "nowrap";
        $line = [];
        $used = 0.0;

        foreach ($this->_frame->get_items() as $child) {
            $item = $this->create_item($child, $width, $height);
            $item_width = Helpers::clamp($item["base"], $item["min"], $item["max"]) + $item["extra"];

            if ($line !== [] && $wrap && Helpers::lengthGreater($used + $gap + $item_width, $width)) {
                yield $line;
                $line = [];
            }

            $used = $line === [] ? $item_width : $used + $gap + $item_width;
            $line[] = $item;
        }

        if ($line !== []) {
            yield $line;
        }
    }

    /**
     * Determine the width and horizontal position of the items in a line.
     *
     * @param array[] $line
     * @param float   $width The inner width of the container.
     * @param float   $gap
     *
     * @return array[]
     */
    private function position_row_items(array $line, float $width, float $gap): array
    {
        $style = $this->_frame->get_style();
        $reverse = $style->flex_direction === "row-reverse";
        $space = $width - $gap * (count($line) - 1) - array_sum(array_column($line, "extra"));
        $sizes = $this->resolve_flexible_lengths($line, $space);
        $free = $space - array_sum($sizes);
        $autos = 0;

        foreach ($line as $item) {
            $autos += $item["auto"]["margin_left"] + $item["auto"]["margin_right"];
        }

        $auto_margin = $autos > 0 ? max($free, 0) / $autos : 0.0;
        $free = $autos > 0 ? min($free, 0) : $free;
        $justify = $style->justify_content;

        if ($reverse) {
            $physical = ["start" => "end", "left" => "end", "end" => "start", "right" => "start"];

            if ($free < 0) {
                $physical += ["space-around" => "end", "space-evenly" => "end"];
            }

            $justify = $physical[$justify] ?? $justify;
        }

        [$offset, $spacing] = $this->distribute($justify, $free, count($line));

        foreach ($line as $i => $item) {
            $outer = $sizes[$i] + $item["extra"];
            $before = $item["auto"][$reverse ? "margin_right" : "margin_left"] ? $auto_margin : 0.0;
            $after = $item["auto"][$reverse ? "margin_left" : "margin_right"] ? $auto_margin : 0.0;
            $offset += $before;
            $line[$i]["size"] = $sizes[$i];
            $line[$i]["x"] = $reverse ? $width - $offset - $outer : $offset;
            $offset += $outer + $after + $spacing + $gap;
        }

        return $line;
    }

    /**
     * https://www.w3.org/TR/css-flexbox-1/#resolve-flexible-lengths
     *
     * @param array[] $items
     * @param float   $space The space for the items, excluding their margins, borders, and padding.
     *
     * @return float[]
     */
    private function resolve_flexible_lengths(array $items, float $space): array
    {
        $sizes = array_map(function (array $item) {
            return Helpers::clamp($item["base"], $item["min"], $item["max"]);
        }, $items);
        $growing = array_sum($sizes) < $space;
        $factor = $growing ? "grow" : "shrink";
        $flexible = array_filter($items, function (array $item, int $i) use ($sizes, $growing, $factor) {
            return $item[$factor] > 0
                && ($growing ? $item["base"] <= $sizes[$i] : $item["base"] >= $sizes[$i]);
        }, ARRAY_FILTER_USE_BOTH);
        $initial_free = null;

        while ($flexible !== []) {
            $free = $space - array_sum(array_diff_key($sizes, $flexible)) - array_sum(array_column($flexible, "base"));
            $initial_free = $initial_free ?? $free;
            $factors = array_sum(array_column($flexible, $factor));

            if ($factors < 1 && abs($initial_free * $factors) < abs($free)) {
                $free = $initial_free * $factors;
            }

            $weights = array_map(function (array $item) use ($growing) {
                return $growing ? $item["grow"] : $item["shrink"] * $item["base"];
            }, $flexible);
            $total_weight = array_sum($weights);
            $violations = [];

            foreach ($flexible as $i => $item) {
                $size = $item["base"] + ($total_weight > 0 ? $free * $weights[$i] / $total_weight : 0);
                $sizes[$i] = Helpers::clamp($size, $item["min"], $item["max"]);
                $violations[$i] = $sizes[$i] - $size;
            }

            $total = array_sum($violations);

            if (Helpers::lengthEqual($total, 0)) {
                break;
            }

            // Items that violate their minimum (or maximum) keep that size
            $flexible = array_filter($flexible, function (int $i) use ($violations, $total) {
                return $total > 0 ? $violations[$i] <= 0 : $violations[$i] >= 0;
            }, ARRAY_FILTER_USE_KEY);
        }

        return $sizes;
    }

    /**
     * Distribute free space according to `justify-content` or `align-content`.
     *
     * @param string $mode
     * @param float  $free
     * @param int    $count
     *
     * @return float[] The offset of the first item and the additional space between items.
     */
    private function distribute(string $mode, float $free, int $count): array
    {
        if ($mode === "space-between flex-end") {
            // `flex-end` is the fallback alignment if there is nothing to distribute
            $mode = $free < 0 || $count === 1 ? "flex-end" : "space-between";
        }

        switch ($mode) {
            case "center":
                return [$free / 2, 0.0];
            case "flex-end":
            case "end":
            case "right":
                return [$free, 0.0];
        }

        if ($free > 0) {
            switch ($mode) {
                case "space-between":
                    return [0.0, $count > 1 ? $free / ($count - 1) : 0.0];
                case "space-around":
                    return [$free / $count / 2, $free / $count];
                case "space-evenly":
                    return [$free / ($count + 1), $free / ($count + 1)];
            }
        }

        return [0.0, 0.0];
    }

    /**
     * @param array $item
     * @param float $x      Left edge of the container's content box.
     * @param float $y      Top edge of the item.
     * @param float $width  The inner width of the container.
     * @param float $height The inner height of the container.
     *
     * @return array
     */
    private function reflow_item(array $item, float $x, float $y, float $width, float $height): array
    {
        $child = $item["frame"];
        $style = $child->get_style();
        $page = $this->_frame->get_root();
        $cbh = $this->definite ? $height : null;

        $style->set_used("width", $item["size"]);
        $style->set_used("min_width", 0.0);
        $style->set_used("max_width", "none");

        $item["auto_height"] = $style->height === "auto";

        if ($child instanceof BlockFrameDecorator) {
            $child->inherit_dangling_markers($this->_frame);
        }

        $child->set_containing_block($x + $item["x"], $y, $item["size"] + $item["extra"], $height);
        $child->reflow();

        if ($this->is_pushed($child)) {
            return $item;
        }

        $child->set_containing_block($x, $y, $width, $height);

        $item["content_height"] = $this->get_item_content_height($child);
        $this->remove_floats();

        if ($item["auto_height"]) {
            $style->set_used("height", max($style->height, Helpers::clamp(
                $item["content_height"],
                $child->get_reflower()->resolve_min_height($cbh),
                $child->get_reflower()->resolve_max_height($cbh)
            )));
        }

        if (!$this->_frame->is_row()) {
            $item["column"] = $this->get_column_item($item, $cbh);
            $style->set_used("height", Helpers::clamp(
                $item["column"]["base"],
                $item["column"]["min"],
                $item["column"]["max"]
            ));
        }

        $page->check_page_break($child);

        return $item;
    }

    /**
     * Whether the frame has been moved to the next page.
     *
     * @param AbstractFrameDecorator $child
     *
     * @return bool
     */
    private function is_pushed(AbstractFrameDecorator $child): bool
    {
        return $child->get_position("x") === null;
    }

    private function remove_floats(): void
    {
        $page = $this->_frame->get_root();

        foreach (array_keys($page->get_floating_frames()) as $key) {
            $page->remove_floating_frame($key);
        }
    }

    /**
     * Get the height of the content of an item, including its floats.
     *
     * @param AbstractFrameDecorator $child
     *
     * @return float
     */
    private function get_item_content_height(AbstractFrameDecorator $child): float
    {
        $reflower = $child->get_reflower();
        $content_box = $child->get_content_box();
        $height = $reflower instanceof Block ? $reflower->_calculate_content_height() : $content_box["h"];

        foreach ($this->_frame->get_root()->get_floating_frames() as $float) {
            $height = max($height, $float->get_position("y") + $float->get_margin_height() - $content_box["y"]);
        }

        return $height;
    }

    /**
     * Determine the flex base size and the minimum and maximum height of an
     * item in a column, after it has been laid out.
     *
     * @param array      $item
     * @param float|null $height The height that percentages refer to.
     *
     * @return array
     */
    private function get_column_item(array $item, ?float $height): array
    {
        $child = $item["frame"];
        $style = $child->get_style();
        $reflower = $child->get_reflower();
        $used = $style->height;
        $extra = $child->get_margin_height() - $used;

        if ($child->is_table()) {
            return [
                "base" => $used,
                "min" => $used,
                "max" => $used,
                "extra" => $extra,
                "grow" => 0.0,
                "shrink" => 0.0
            ];
        }

        $content = $item["content_height"];
        $resolve = function ($value) use ($style, $content, $height) {
            return in_array($value, ["auto", "content"], true) || ($height === null && Helpers::is_percent($value))
                ? $content
                : (float) $style->length_in_pt($value, $height ?? 0);
        };
        $specified = $resolve($item["specified_height"]);
        $max = $reflower->resolve_max_height($height);

        if ($child->is_split) {
            $base = $content;
        } else {
            $base = $style->flex_basis === "auto" ? $specified : $resolve($style->flex_basis);
        }

        if ($style->min_height !== "auto") {
            $min = $reflower->resolve_min_height($height);
        } else {
            $min = $style->overflow === "hidden" ? 0.0 : min($content, $specified, $max);
        }

        return [
            "base" => $base,
            "min" => $min,
            "max" => $max,
            "extra" => $extra,
            "grow" => $style->flex_grow,
            "shrink" => $style->flex_shrink
        ];
    }

    private function get_column_item_width(array $item, float $width): float
    {
        $available = $width - $item["extra"];

        if ($item["specified"] !== "auto") {
            $size = $item["specified"];
        } elseif ($this->get_align($item["frame"]) === "stretch"
            && !$item["auto"]["margin_left"] && !$item["auto"]["margin_right"]
        ) {
            $size = $available;
        } else {
            $size = min(max($item["min_content"], $available), $item["max_content"]);
        }

        $min = $item["frame"]->get_reflower()->resolve_min_width($width);

        return Helpers::clamp($size, $min, $item["max"]);
    }

    /**
     * Get the used `align-self` value of an item.
     *
     * @param AbstractFrameDecorator $child
     *
     * @return string `stretch`, `flex-start`, `flex-end`, `center`, or `baseline`
     */
    private function get_align(AbstractFrameDecorator $child): string
    {
        $align = $child->get_style()->align_self;

        if ($align === "auto") {
            $align = $this->_frame->get_style()->align_items;
        }

        $aliases = [
            "normal" => "stretch",
            "start" => "flex-start",
            "self-start" => "flex-start",
            "end" => "flex-end",
            "self-end" => "flex-end"
        ];

        return $aliases[$align] ?? $align;
    }

    /**
     * Whether an item in a row is stretched to the height of its line.
     *
     * @param array $item
     *
     * @return bool
     */
    private function is_stretched(array $item): bool
    {
        return $this->get_align($item["frame"]) === "stretch"
            && $item["specified_height"] === "auto"
            && !$item["frame"]->is_table()
            && !$item["auto"]["margin_top"]
            && !$item["auto"]["margin_bottom"];
    }

    /**
     * Limit the free space so that no item is moved up over the start of the page.
     *
     * @param float $free
     *
     * @return float
     */
    private function get_vertical_space(float $free): float
    {
        return $this->_frame->is_split_off ? max($free, 0.0) : $free;
    }

    private function get_cross_offset(string $align, float $free, bool $auto_before, bool $auto_after): float
    {
        if ($auto_before || $auto_after) {
            return $auto_before ? max($free, 0) / ($auto_after ? 2 : 1) : 0.0;
        }

        switch ($align) {
            case "center":
                return $free / 2;
            case "flex-end":
                return $free;
            default:
                return 0.0;
        }
    }

    /**
     * Get the distance of the first baseline of an item from its top edge.
     *
     * @param AbstractFrameDecorator $child
     *
     * @return float
     */
    private function get_baseline(AbstractFrameDecorator $child): float
    {
        $font_metrics = $this->get_dompdf()->getFontMetrics();

        $text = $this->get_first_text($child);

        if ($text === null) {
            return $child->get_margin_height() - $child->get_style()->margin_bottom;
        }

        $style = $text->get_style();

        return $text->get_position("y") - $child->get_position("y")
            + $font_metrics->getFontBaseline($style->font_family, $style->font_size);
    }

    private function get_first_text(AbstractFrameDecorator $frame): ?AbstractFrameDecorator
    {
        if ($frame->is_text_node() && $frame->get_node()->nodeValue !== "") {
            return $frame;
        }

        foreach ($frame->get_children() as $child) {
            $text = $child->is_in_flow() ? $this->get_first_text($child) : null;

            if ($text !== null) {
                return $text;
            }
        }

        return null;
    }

    /**
     * https://www.w3.org/TR/css-flexbox-1/#algo-cross-line
     *
     * @param array[] $line
     *
     * @return float
     */
    private function get_line_height(array $line): float
    {
        $height = 0.0;
        $ascent = 0.0;
        $descent = 0.0;

        foreach ($line as $item) {
            if ($item["baseline"] !== null) {
                $ascent = max($ascent, $item["baseline"]);
                $descent = max($descent, $item["height"] - $item["baseline"]);
            } else {
                $height = max($height, $item["height"]);
            }
        }

        return max($height, $ascent + $descent);
    }

    protected function _calculate_content_height(): float
    {
        return $this->content_height;
    }

    /**
     * Distribute the items within the final height of the container.
     */
    function vertical_align()
    {
        $style = $this->_frame->get_style();
        $height = $this->align((float) $style->height);

        if (!$this->_frame->is_split && $this->_frame->get_root()->is_at_top($this->_frame)) {
            // Avoid a page break within a container whose content fits on the page
            $style->set_used("height", $height);
        }
    }

    /**
     * @param float $height
     *
     * @return float The part of the height that the items have been distributed in.
     */
    private function align(float $height): float
    {
        $cbh = $this->definite && !$this->_frame->is_split ? $height : null;
        $page = $this->_frame->get_root();
        // Items must not be moved over the end of the page
        $page_end = $height + $page->get_bottom_page_edge() - $page->get_max_y($this->_frame);

        if ($this->_frame->is_split) {
            $this->remove_pushed_items();
            $height = $this->content_height;
        } else {
            $height = min($height, max($page_end, $this->content_height));
        }

        if ($cbh !== null) {
            $this->restore_limits();
        }

        if ($this->_frame->is_row()) {
            $this->align_row($height, $cbh, $page_end);
        } else {
            $this->align_column($height, $cbh, $page_end);
        }

        return $height;
    }

    /**
     * Remove items that a page break has moved after the layout of the container.
     */
    private function remove_pushed_items(): void
    {
        $lines = [];

        foreach ($this->lines as $line) {
            $lines[] = array_values(array_filter($line, function (array $item) {
                return !$this->is_pushed($item["frame"]);
            }));
        }

        $lines = array_values(array_filter($lines));

        if (count(array_merge([], ...$lines)) === count(array_merge([], ...$this->lines))) {
            return;
        }

        $style = $this->_frame->get_style();
        $heights = $this->_frame->is_row()
            ? array_map([$this, "get_line_height"], $lines)
            : array_column($lines[0] ?? [], "height");
        $gaps = (float) $style->length_in_pt($style->row_gap, 0) * max(count($heights) - 1, 0);

        $this->lines = $lines;
        $this->content_height = array_sum($heights) + $gaps;
    }

    /**
     * Restore percentage limits, which are not set in a container without a height.
     */
    private function restore_limits(): void
    {
        foreach (array_merge([], ...$this->lines) as $item) {
            foreach (array_diff_key($item["percentages"], ["height" => null]) as $prop => $limit) {
                $item["frame"]->get_style()->set_used($prop, $limit);
            }
        }
    }

    /**
     * Resolve percentage heights of the items in a row against the final height
     * of the container.
     *
     * @param float $cbh
     * @param float $page_end
     *
     * @return array[][]|null The resulting lines, or `null` if percentages are
     *                        treated as `auto`.
     */
    private function resolve_percentages(float $cbh, float $page_end): ?array
    {
        $lines = $this->lines;

        foreach ($lines as $i => $line) {
            foreach ($line as $k => $item) {
                $child = $item["frame"];

                if ($item["percentages"] === [] || $child instanceof ImageFrameDecorator) {
                    continue;
                }

                $size = $this->clamp_item_height(
                    $child,
                    $item["specified_height"] === "auto"
                        ? $item["content_height"]
                        : (float) $child->get_style()->length_in_pt($item["specified_height"], $cbh),
                    $cbh
                );

                if ($child->is_table()) {
                    $size = max($size, $item["content_height"]);
                }

                $lines[$i][$k]["used_height"] = $size;
                $lines[$i][$k]["height"] = $size + $child->get_margin_height() - $child->get_style()->height;
            }
        }

        $style = $this->_frame->get_style();
        $gaps = (float) $style->length_in_pt($style->row_gap, 0) * (count($lines) - 1);
        $height = array_sum(array_map([$this, "get_line_height"], $lines));
        $current_height = array_sum(array_map([$this, "get_line_height"], $this->lines));

        // Lines must not be moved over the end of the page
        return Helpers::lengthGreater($height, max($page_end - $gaps, $current_height)) ? null : $lines;
    }

    private function align_row(float $height, ?float $cbh, float $page_end): void
    {
        $lines = $cbh !== null ? $this->resolve_percentages($cbh, $page_end) : null;

        if ($lines === null) {
            $lines = $this->lines;
            $cbh = null;
        }

        $style = $this->_frame->get_style();
        $gap = (float) $style->length_in_pt($style->row_gap, 0);
        $count = count($lines);
        $heights = array_map([$this, "get_line_height"], $lines);
        $offset = 0.0;
        $spacing = 0.0;

        if ($style->flex_wrap === "nowrap") {
            $heights = array_fill(0, $count, $height);
        } elseif ($count > 0) {
            $free = $this->get_vertical_space($height - array_sum($heights) - $gap * ($count - 1));

            if (in_array($style->align_content, ["normal", "stretch"], true)) {
                foreach ($heights as $i => $line_height) {
                    $heights[$i] = $line_height + max($free, 0) / $count;
                }
            } else {
                [$offset, $spacing] = $this->distribute($style->align_content, $free, $count);
            }
        }

        foreach ($lines as $i => $line) {
            $baseline = max(array_merge([0.0], array_column($line, "baseline")));

            foreach ($line as $k => $item) {
                $child = $item["frame"];
                $align = $this->get_align($child);
                $auto = $item["auto"];
                $item_height = $item["height"];
                $size = $item["used_height"];
                $stretched = $this->is_stretched($item);

                if ($stretched) {
                    $extra = $child->get_margin_height() - $child->get_style()->height;
                    $size = $this->clamp_item_height($child, max($heights[$i] - $extra, 0), $cbh);
                    $item_height = $size + $extra;
                }

                if ($item["split"]) {
                    // Any other position can be below the end of the page
                    $y = 0.0;
                } elseif ($item["baseline"] !== null) {
                    $y = $baseline - $item["baseline"];
                } else {
                    $space = min($heights[$i], max($page_end - $offset, $item_height));
                    $free = $this->get_vertical_space($space - $item_height);
                    $y = $this->get_cross_offset($align, $free, $auto["margin_top"], $auto["margin_bottom"]);
                }

                $this->move_item($child, $offset + $y - $item["y"]);
                $this->lines[$i][$k]["y"] = $offset + $y;
                $definite = $stretched || ($cbh !== null && isset($item["percentages"]["height"]));

                if ($definite || !Helpers::lengthEqual($size, $child->get_style()->height)) {
                    $this->set_height($child, $size, $definite || !$item["auto_height"]);
                }
            }

            $offset += $heights[$i] + $spacing + $gap;
        }
    }

    private function align_column(float $height, ?float $cbh, float $page_end): void
    {
        $items = $this->lines[0] ?? [];

        if ($items === []) {
            return;
        }

        $style = $this->_frame->get_style();
        $gap = (float) $style->length_in_pt($style->row_gap, 0);
        $columns = array_column($items, "column");

        if ($cbh !== null) {
            foreach ($items as $i => $item) {
                $columns[$i] = $this->get_column_item($item, $cbh);
            }
        }

        $outer = $gap * (count($items) - 1) + array_sum(array_column($columns, "extra"));
        $space = $height - $outer;
        $sizes = $this->resolve_flexible_lengths($columns, $space);
        $current_height = array_sum(array_column($items, "height")) - array_sum(array_column($columns, "extra"));

        // Items must not be moved over the end of the page
        if (Helpers::lengthGreater(array_sum($sizes), max($page_end - $outer, $current_height))) {
            $columns = array_column($items, "column");
            $sizes = $this->resolve_flexible_lengths($columns, $space);
        }

        $free = $this->_frame->is_split ? 0.0 : $this->get_vertical_space($space - array_sum($sizes));
        $autos = 0;

        foreach ($items as $item) {
            $autos += $item["auto"]["margin_top"] + $item["auto"]["margin_bottom"];
        }

        $auto_margin = $autos > 0 ? max($free, 0) / $autos : 0.0;
        [$offset, $spacing] = $this->distribute(
            $style->justify_content === "right" ? "start" : $style->justify_content,
            $autos > 0 ? min($free, 0) : $free,
            count($items)
        );

        foreach ($items as $i => $item) {
            $offset += $item["auto"]["margin_top"] ? $auto_margin : 0.0;
            $this->move_item($item["frame"], $offset - $item["y"]);
            $this->set_height($item["frame"], $sizes[$i], $this->definite || !$item["auto_height"]);
            $this->lines[0][$i]["y"] = $offset;
            $offset += $sizes[$i] + $columns[$i]["extra"] + $spacing + $gap;
            $offset += $item["auto"]["margin_bottom"] ? $auto_margin : 0.0;
        }
    }

    private function clamp_item_height(AbstractFrameDecorator $child, float $height, ?float $cbh): float
    {
        return Helpers::clamp(
            $height,
            $child->get_reflower()->resolve_min_height($cbh),
            $child->get_reflower()->resolve_max_height($cbh)
        );
    }

    private function move_item(AbstractFrameDecorator $child, float $offset): void
    {
        if (!Helpers::lengthEqual($offset, 0)) {
            $child->move(0, $offset);
        }
    }

    private function set_height(AbstractFrameDecorator $child, float $height, bool $definite): void
    {
        $reflower = $child->get_reflower();
        $child->get_style()->set_used("height", $height);

        if ($reflower instanceof self) {
            $reflower->definite = $definite;
            $reflower->align($height);
        }
    }
}
