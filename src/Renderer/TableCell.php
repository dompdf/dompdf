<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\Renderer;

use Dompdf\Exception;
use Dompdf\Frame;
use Dompdf\FrameDecorator\Table;

/**
 * Renders table cells
 *
 * @package dompdf
 */
class TableCell extends Block
{
    /**
     * The inner borders which have been drawn already in the collapsed model.
     *
     * @var bool[][][][] By table frame ID, orientation, row, and column.
     */
    private $drawnBorders = [];

    /**
     * @param Frame $frame
     */
    function render(Frame $frame)
    {
        $style = $frame->get_style();
        $node = $frame->get_node();

        if (trim($node->nodeValue) === "" && $style->empty_cells === "hide") {
            return;
        }

        $this->_set_opacity($frame->get_opacity($style->opacity));

        $border_box = $frame->get_border_box();
        $table = Table::find_parent_table($frame);
        if ($table === null) {
            throw new Exception("Parent table not found for table cell");
        }

        if ($table->get_style()->border_collapse !== "collapse") {
            $this->_render_background($frame, $border_box);
            $this->_render_border($frame, $border_box);
            $this->_render_outline($frame, $border_box);
        } else {
            // The collapsed case is slightly complicated...

            $cells = $table->get_cellmap()->get_spanned_cells($frame);

            if (is_null($cells)) {
                return;
            }

            $background_box = $this->get_collapsed_background_box($frame, $table);

            $this->_render_background($frame, $background_box);
            $this->_render_collapsed_border($frame, $table);

            // FIXME: Outline should be drawn over other cells
            $this->_render_outline($frame, $border_box);
        }

        $this->addNamedDest($node);
        $this->addHyperlink($node, $border_box);
        $this->debugBlockLayout($frame, "red", false);
    }

    /**
     * Get the background area of a cell in the collapsed model.
     *
     * This is the padding box, extended to the center of the border on each
     * side where the background is visible through the border. A side is not
     * extended if the background would overlap an opaque border, or a border
     * which has been drawn already by an adjacent cell, e.g. one with a rowspan.
     *
     * @param Frame $frame
     * @param Table $table
     *
     * @return float[]
     */
    private function get_collapsed_background_box(Frame $frame, Table $table): array
    {
        $style = $frame->get_style();
        $cellmap = $table->get_cellmap();
        $cells = $cellmap->get_spanned_cells($frame);
        $drawn = $this->drawnBorders[$table->get_id()] ?? [];
        $top_row = min($cells["rows"]);
        $bottom_row = max($cells["rows"]);
        $left_col = min($cells["columns"]);
        $right_col = max($cells["columns"]);
        $top = $right = $bottom = $left = true;

        foreach ($cells["columns"] as $j) {
            $top = $top && $this->is_see_through($cellmap->get_border_properties($top_row, $j)["top"]);
            $bottom = $bottom && !isset($drawn["horizontal"][$bottom_row + 1][$j])
                && $this->is_see_through($cellmap->get_border_properties($bottom_row, $j)["bottom"]);
        }

        foreach ($cells["rows"] as $i) {
            $left = $left && $this->is_see_through($cellmap->get_border_properties($i, $left_col)["left"]);
            $right = $right && !isset($drawn["vertical"][$i][$right_col + 1])
                && $this->is_see_through($cellmap->get_border_properties($i, $right_col)["right"]);
        }

        $top_width = $top ? (float) $style->border_top_width : 0.0;
        $right_width = $right ? (float) $style->border_right_width : 0.0;
        $bottom_width = $bottom ? (float) $style->border_bottom_width : 0.0;
        $left_width = $left ? (float) $style->border_left_width : 0.0;

        [$x, $y, $w, $h] = $frame->get_padding_box();

        return [
            $x - $left_width,
            $y - $top_width,
            $w + $left_width + $right_width,
            $h + $top_width + $bottom_width
        ];
    }

    /**
     * Whether the background is visible through the given border.
     *
     * @param array $border
     *
     * @return bool
     */
    private function is_see_through(array $border): bool
    {
        return $border["width"] <= 0
            || in_array($border["style"], ["dashed", "dotted", "double"], true)
            || ($border["color"]["alpha"] ?? 1) < 1;
    }

    /**
     * @param Frame $frame
     * @param Table $table
     */
    protected function _render_collapsed_border(Frame $frame, Table $table): void
    {
        $cellmap = $table->get_cellmap();
        $cells = $cellmap->get_spanned_cells($frame);
        $num_rows = $cellmap->get_num_rows();
        $num_cols = $cellmap->get_num_cols();

        [$table_x, $table_y] = $table->get_position();

        // Determine the top row spanned by this cell
        $i = $cells["rows"][0];
        $top_row = $cellmap->get_row($i);

        // Determine if this cell borders on the bottom of the table.  If so,
        // then we draw its bottom border.  Otherwise the next row down will
        // draw its top border instead.
        if (in_array($num_rows - 1, $cells["rows"])) {
            $draw_bottom = true;
            $bottom_row = $cellmap->get_row($num_rows - 1);
        } else {
            $draw_bottom = false;
        }

        // Draw the horizontal borders
        foreach ($cells["columns"] as $j) {
            $bp = $cellmap->get_border_properties($i, $j);
            $col = $cellmap->get_column($j);

            $x = $table_x + $col["x"] - $bp["left"]["width"] / 2;
            $y = $table_y + $top_row["y"] - $bp["top"]["width"] / 2;
            $w = $col["used-width"] + ($bp["left"]["width"] + $bp["right"]["width"]) / 2;

            if ($bp["top"]["width"] > 0) {
                $widths = [
                    (float)$bp["top"]["width"],
                    (float)$bp["right"]["width"],
                    (float)$bp["bottom"]["width"],
                    (float)$bp["left"]["width"]
                ];

                $method = "_border_" . $bp["top"]["style"];
                $this->$method($x, $y, $w, $bp["top"]["color"], $widths, "top", "square");
                $this->drawnBorders[$table->get_id()]["horizontal"][$i][$j] = true;
            }

            if ($draw_bottom) {
                $bp = $cellmap->get_border_properties($num_rows - 1, $j);
                if ($bp["bottom"]["width"] <= 0) {
                    continue;
                }
                
                $widths = [
                    (float)$bp["top"]["width"],
                    (float)$bp["right"]["width"],
                    (float)$bp["bottom"]["width"],
                    (float)$bp["left"]["width"]
                ];

                $y = $table_y + $bottom_row["y"] + $bottom_row["height"] + $bp["bottom"]["width"] / 2;

                $method = "_border_" . $bp["bottom"]["style"];
                $this->$method($x, $y, $w, $bp["bottom"]["color"], $widths, "bottom", "square");
            }
        }

        $j = $cells["columns"][0];
        $left_col = $cellmap->get_column($j);

        if (in_array($num_cols - 1, $cells["columns"])) {
            $draw_right = true;
            $right_col = $cellmap->get_column($num_cols - 1);
        } else {
            $draw_right = false;
        }

        // Draw the vertical borders
        foreach ($cells["rows"] as $i) {
            $bp = $cellmap->get_border_properties($i, $j);
            $row = $cellmap->get_row($i);

            $x = $table_x + $left_col["x"] - $bp["left"]["width"] / 2;
            $y = $table_y + $row["y"] - $bp["top"]["width"] / 2;
            $h = $row["height"] + ($bp["top"]["width"] + $bp["bottom"]["width"]) / 2;

            if ($bp["left"]["width"] > 0) {
                $widths = [
                    (float)$bp["top"]["width"],
                    (float)$bp["right"]["width"],
                    (float)$bp["bottom"]["width"],
                    (float)$bp["left"]["width"]
                ];

                $method = "_border_" . $bp["left"]["style"];
                $this->$method($x, $y, $h, $bp["left"]["color"], $widths, "left", "square");
                $this->drawnBorders[$table->get_id()]["vertical"][$i][$j] = true;
            }

            if ($draw_right) {
                $bp = $cellmap->get_border_properties($i, $num_cols - 1);
                if ($bp["right"]["width"] <= 0) {
                    continue;
                }

                $widths = [
                    (float)$bp["top"]["width"],
                    (float)$bp["right"]["width"],
                    (float)$bp["bottom"]["width"],
                    (float)$bp["left"]["width"]
                ];

                $x = $table_x + $right_col["x"] + $right_col["used-width"] + $bp["right"]["width"] / 2;

                $method = "_border_" . $bp["right"]["style"];
                $this->$method($x, $y, $h, $bp["right"]["color"], $widths, "right", "square");
            }
        }
    }
}
