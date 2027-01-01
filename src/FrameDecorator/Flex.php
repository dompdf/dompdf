<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\FrameDecorator;

use Dompdf\Frame;
use Dompdf\Positioner\FlexItem;

/**
 * Decorates frames for flex container layout
 *
 * @package dompdf
 */
class Flex extends Block
{
    /**
     * The flex items, grouped by line.
     *
     * @var AbstractFrameDecorator[][]
     */
    private $lines = [];

    /**
     * Whether the items of a line with multiple items are being laid out.
     *
     * @var bool
     */
    private $line_open = false;

    /**
     * Items (or their split-off parts) of the open line that continue on the
     * next page.
     *
     * @var AbstractFrameDecorator[]
     */
    private $fragments = [];

    function reset()
    {
        parent::reset();

        $this->lines = [];
        $this->line_open = false;
        $this->fragments = [];
    }

    public function is_row(): bool
    {
        return strncmp($this->get_style()->flex_direction, "row", 3) === 0;
    }

    /**
     * Wrap text in anonymous flex items and sort the items by their `order`.
     *
     * https://www.w3.org/TR/css-flexbox-1/#flex-items
     */
    public function normalize(): void
    {
        $anonymous = null;

        foreach (iterator_to_array($this->get_children()) as $child) {
            if (!$child->is_text_node() && $child->get_style()->display !== "-dompdf-br") {
                $anonymous = null;
                continue;
            }

            if ($anonymous === null) {
                // Same pattern for collapsible white space as in `FrameReflower\Text`
                if ($child->is_text_node()
                    && preg_match('/^[^\S\xA0\x{202F}\x{2007}]*$/u', $child->get_node()->nodeValue)
                ) {
                    $this->remove_child($child);
                    continue;
                }

                $anonymous = $this->create_anonymous_child("div", "block");
                $this->insert_child_before($anonymous, $child);
            }

            $anonymous->append_child($child);
        }

        $children = iterator_to_array($this->get_children(), false);
        $orders = array_map(function (AbstractFrameDecorator $child) {
            return $child->get_style()->order;
        }, $children);
        $sorted = $orders;
        sort($sorted);
        $reverse = $this->get_style()->flex_direction === "column-reverse";

        if ($sorted === $orders && !$reverse) {
            return;
        }

        $indices = array_keys($children);
        array_multisort($orders, $indices);

        if ($reverse) {
            // Page breaks need the frames in visual order
            $style = $this->get_style();
            $flipped = [
                "normal" => "flex-end",
                "stretch" => "flex-end",
                "flex-start" => "flex-end",
                "flex-end" => "flex-start",
                "space-between" => "space-between flex-end"
            ];

            $style->flex_direction = "column";
            $style->justify_content = $flipped[$style->justify_content] ?? $style->justify_content;
            $indices = array_reverse($indices);
        }

        foreach ($indices as $index) {
            $children[$index]->get_style()->order = 0;
            $this->append_child($children[$index]);
        }
    }

    /**
     * @return AbstractFrameDecorator[]
     */
    public function get_items(): array
    {
        $items = [];

        foreach ($this->get_children() as $child) {
            if (!$child->is_absolute() && !($child instanceof NullFrameDecorator)) {
                $child->set_positioner(new FlexItem());
                $items[] = $child;
            }
        }

        return $items;
    }

    /**
     * Get the line that contains the given item.
     *
     * @param Frame $item
     *
     * @return AbstractFrameDecorator[]|null
     */
    public function get_line(Frame $item): ?array
    {
        foreach ($this->lines as $line) {
            if (in_array($item, $line, true)) {
                return $line;
            }
        }

        return null;
    }

    /**
     * Get the last line that has been laid out.
     *
     * @return AbstractFrameDecorator[]
     */
    public function get_last_line(): array
    {
        return end($this->lines) ?: [];
    }

    /**
     * @param AbstractFrameDecorator[] $line
     */
    public function open_line(array $line): void
    {
        $this->lines[] = $line;
        $this->line_open = count($line) > 1;
    }

    /**
     * Whether an item of the open line continues on the next page.
     *
     * @return bool
     */
    public function has_fragments(): bool
    {
        return $this->fragments !== [];
    }

    /**
     * Finish a line and move the parts of its items that did not fit on the
     * page to the next page.
     *
     * @param AbstractFrameDecorator[] $line
     * @param bool[]                   $stretched Whether the items extend to the end of the line.
     */
    public function close_line(array $line, array $stretched): void
    {
        $this->line_open = false;

        if ($this->fragments === []) {
            return;
        }

        $fragments = $this->fragments;
        $this->fragments = [];
        $parts = [];
        $next_item = end($line)->get_next_sibling();

        // Absolutely positioned children have their place on this page already
        while ($next_item !== null
            && (in_array($next_item, $fragments, true)
                || $next_item->is_absolute()
                || $next_item instanceof NullFrameDecorator)
        ) {
            $next_item = $next_item->get_next_sibling();
        }

        foreach ($line as $i => $item) {
            $next = $item->get_next_sibling();

            if (in_array($item, $fragments, true)) {
                $parts[] = $item;
                continue;
            }

            if (in_array($next, $fragments, true) && !in_array($next, $line, true)) {
                $part = $next;
            } elseif ($stretched[$i] && !$this->is_monolithic($item)) {
                $part = $this->create_empty_part($item);
            } else {
                $parts[] = $this->create_placeholder($item);
                continue;
            }

            $this->keep_width($item, $part);
            $parts[] = $part;
        }

        foreach ($parts as $part) {
            if ($next_item !== null) {
                $this->insert_child_before($part, $next_item);
            } else {
                $this->append_child($part);
            }
        }

        parent::split($parts[0], true, true);
        $this->get_root()->set_full(true);
    }

    private function is_monolithic(AbstractFrameDecorator $item): bool
    {
        return $item instanceof Image
            || in_array($item->get_node()->nodeName, ["button", "input", "select", "textarea"], true);
    }

    /**
     * Continue the background and borders of an item whose content is complete.
     *
     * @param AbstractFrameDecorator $item
     *
     * @return AbstractFrameDecorator
     */
    private function create_empty_part(AbstractFrameDecorator $item): AbstractFrameDecorator
    {
        $part = $item->copy($item->get_node()->cloneNode());
        $part->is_split_off = true;
        $style = $part->get_style();
        $this->truncate_decoration($item->get_style(), $style);
        $style->min_height = 0.0;
        $style->content = "normal";
        $style->counter_reset = "none";
        $style->counter_increment = "none";

        foreach (iterator_to_array($part->get_children()) as $bullet) {
            $part->remove_child($bullet);
        }

        return $part;
    }

    /**
     * Keep the space of a complete item occupied.
     *
     * @param AbstractFrameDecorator $item
     *
     * @return AbstractFrameDecorator
     */
    private function create_placeholder(AbstractFrameDecorator $item): AbstractFrameDecorator
    {
        $part = $this->create_anonymous_child("div", "block");
        $part->is_split_off = true;
        $style = $part->get_style();
        $style->width = $item->get_margin_width();
        $style->flex_shrink = 0.0;
        $style->page_break_after = $item->get_style()->page_break_after;

        foreach (["margin_left", "margin_right"] as $margin) {
            if ($item->get_style()->get_specified($margin) === "auto") {
                $style->$margin = "auto";
            }
        }

        return $part;
    }

    public function split(?Frame $child = null, bool $page_break = false, bool $forced = false): void
    {
        if ($child === null) {
            parent::split(null, $page_break, $forced);
            return;
        }

        $line = $this->get_line($child);

        if ($this->line_open && ($this->fragments !== [] || $line === null)) {
            if ($line !== null) {
                $this->keep_width($child, $child);
                $child->reset();
            }

            $this->fragments[] = $child;
            return;
        }

        if ($line === null) {
            $this->keep_width($child->get_prev_sibling(), $child);
        } elseif (count($line) > 1) {
            $child = $line[0];

            foreach ($line as $item) {
                $item->_already_pushed = true;
            }
        }

        // The margins of the items in a row are kept, so that the items of the
        // line stay aligned
        parent::split($child, $page_break, $forced || $this->is_row());
    }

    /**
     * Let the split-off part of an item have the same width as the item.
     *
     * @param AbstractFrameDecorator $item
     * @param AbstractFrameDecorator $part
     */
    private function keep_width(AbstractFrameDecorator $item, AbstractFrameDecorator $part): void
    {
        $item_style = $item->get_style();
        $style = $part->get_style();
        $width = $item_style->width;

        if ($item->is_table()) {
            // The specified width of a table includes its borders and padding
            $width = (float) $item_style->length_in_pt([
                $width,
                $item_style->border_left_width,
                $item_style->border_right_width,
                $item_style->padding_left,
                $item_style->padding_right
            ]);
        }

        $style->width = $width;
        $style->min_width = 0.0;
        $style->max_width = "none";

        if ($this->is_row()) {
            $style->flex_grow = 0.0;
            $style->flex_shrink = 0.0;
            $style->flex_basis = "auto";
        }
    }
}
