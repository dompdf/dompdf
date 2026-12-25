<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\Positioner;

use Dompdf\FrameDecorator\AbstractFrameDecorator;

/**
 * Positions flex items at the containing block set by the flex container
 *
 * @package dompdf
 */
class FlexItem extends AbstractPositioner
{
    function position(AbstractFrameDecorator $frame): void
    {
        $cb = $frame->get_containing_block();
        $frame->set_position($cb["x"], $cb["y"]);
    }
}
