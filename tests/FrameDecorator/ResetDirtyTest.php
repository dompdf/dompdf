<?php
namespace Dompdf\Tests\FrameDecorator;

use DOMDocument;
use DOMNode;
use Dompdf\Css\Style;
use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\Frame\Factory;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\FrameDecorator\Block;
use Dompdf\FrameDecorator\Inline;
use Dompdf\FrameDecorator\TableCell;
use Dompdf\FrameDecorator\Text;
use Dompdf\FrameReflower\AbstractFrameReflower;
use Dompdf\Tests\TestCase;
use ReflectionProperty;

class ResetDirtyTest extends TestCase
{
    private function makeFrame(Dompdf $dompdf, DOMNode $node, string $display): AbstractFrameDecorator
    {
        $frame = new Frame($node);
        $style = $dompdf->getCss()->create_style();
        $style->set_prop("display", $display);
        $frame->set_style($style);

        return Factory::decorate_frame($frame, $dompdf);
    }

    private function property($object, string $class, string $name)
    {
        $property = new ReflectionProperty($class, $name);
        if (version_compare(PHP_VERSION, "8.1.0", "<")) {
            $property->setAccessible(true);
        }
        return $property->getValue($object);
    }

    private function isDirty(AbstractFrameDecorator $frame): bool
    {
        return $this->property($frame, AbstractFrameDecorator::class, "_dirty");
    }

    private function assertPristine(AbstractFrameDecorator $frame): void
    {
        $message = "Frame " . $frame->get_id() . " (" . $frame->get_node()->nodeName . ")";
        $this->assertFalse($this->isDirty($frame), $message);
        $this->assertNull($frame->get_position("x"), $message);
        $this->assertNull($frame->get_position("y"), $message);
        foreach (["x", "y", "w", "h"] as $dimension) {
            $this->assertNull($frame->get_containing_block($dimension), $message);
        }
        $this->assertSame([], $this->property($frame->get_style(), Style::class, "non_final_used"), $message);
        $reflower = $frame->get_reflower();
        $this->assertNull($this->property($reflower, AbstractFrameReflower::class, "_min_max_cache"), $message);
        $this->assertNull($this->property($reflower, AbstractFrameReflower::class, "_min_max_child_cache"), $message);
        $this->assertFalse($frame->content_set, $message);
        $this->assertSame([], $frame->_counters, $message);
        $this->assertNull($this->property($frame, AbstractFrameDecorator::class, "_block_parent"), $message);
        $this->assertNull($this->property($frame, AbstractFrameDecorator::class, "_positioned_parent"), $message);

        if ($frame instanceof Block) {
            $lines = $frame->get_line_boxes();
            $this->assertCount(1, $lines, $message);
            $this->assertSame([], $lines[0]->get_frames(), $message);
            $this->assertSame(0, $frame->get_current_line_number(), $message);
            $markers = $this->property($frame, Block::class, "dangling_markers");
            $this->assertTrue($markers === [] || $markers === null, $message);
        }
        if ($frame instanceof TableCell) {
            $this->assertSame(0.0, $frame->get_content_height(), $message);
        }
        if ($frame instanceof Text) {
            $this->assertNull($this->property($frame, Text::class, "mapped_font"), $message);
            $this->assertNull($this->property($frame, Text::class, "trailingWs"), $message);
            $this->assertEquals(0, $frame->get_text_spacing(), $message);
        }

        foreach ($frame->get_children() as $child) {
            $this->assertInstanceOf(AbstractFrameDecorator::class, $child);
            $this->assertPristine($child);
        }
    }

    private function assertCleanSubtrees(AbstractFrameDecorator $frame, int &$checked): void
    {
        if (!$this->isDirty($frame)) {
            $this->assertPristine($frame);
            $checked++;
            return;
        }

        foreach ($frame->get_children() as $child) {
            $this->assertInstanceOf(AbstractFrameDecorator::class, $child);
            $this->assertCleanSubtrees($child, $checked);
        }
    }

    public function testCleanResetSkipsDescendants(): void
    {
        $dompdf = new Dompdf();
        $document = new DOMDocument();
        $parent = $this->makeFrame($dompdf, $document->createElement("div"), "block");
        $child = $this->makeFrame($dompdf, $document->createElement("span"), "inline");
        $parent->append_child($child);

        $reflower = $this->createMock(AbstractFrameReflower::class);
        $reflower->expects($this->never())->method("reset");
        $child->set_reflower($reflower);

        $this->assertPristine($parent);
        $parent->reset();
        $this->assertPristine($parent);
    }

    public function testDirtyDescendantIsResetAndCleanSubtreeIsSkipped(): void
    {
        $dompdf = new Dompdf();
        $document = new DOMDocument();
        $parent = $this->makeFrame($dompdf, $document->createElement("div"), "block");
        $branch = $this->makeFrame($dompdf, $document->createElement("span"), "inline");
        $dirty = $this->makeFrame($dompdf, $document->createElement("span"), "inline");
        $clean = $this->makeFrame($dompdf, $document->createElement("span"), "inline");
        $skipped = $this->makeFrame($dompdf, $document->createElement("span"), "inline");
        $parent->append_child($branch);
        $branch->append_child($dirty);
        $parent->append_child($clean);
        $clean->append_child($skipped);

        $reflower = $this->createMock(AbstractFrameReflower::class);
        $reflower->expects($this->never())->method("reset");
        $skipped->set_reflower($reflower);

        $dirty->set_position(10, 20);
        $dirty->set_containing_block(1, 2, 30, 40);
        $this->assertTrue($this->isDirty($dirty));
        $this->assertTrue($this->isDirty($branch));
        $this->assertTrue($this->isDirty($parent));
        $this->assertFalse($this->isDirty($clean));

        $parent->reset();
        $this->assertPristine($parent);
    }

    public function testAttachingDirtySubtreeMarksNewAncestors(): void
    {
        $dompdf = new Dompdf();
        $document = new DOMDocument();
        $parent = $this->makeFrame($dompdf, $document->createElement("div"), "block");
        $branch = $this->makeFrame($dompdf, $document->createElement("span"), "inline");
        $child = $this->makeFrame($dompdf, $document->createElement("span"), "inline");
        $branch->append_child($child);
        $child->set_position(10, 20);

        $parent->append_child($branch);
        $this->assertTrue($this->isDirty($parent));
        $parent->reset();
        $this->assertPristine($parent);
    }

    public function testInlineSplitResetsMovedSubtrees(): void
    {
        $dompdf = new Dompdf();
        $document = new DOMDocument();
        $block = $this->makeFrame($dompdf, $document->createElement("div"), "block");
        $inline = $this->makeFrame($dompdf, $document->createElement("span"), "inline");
        $kept = $this->makeFrame($dompdf, $document->createElement("span"), "inline");
        $moved = $this->makeFrame($dompdf, $document->createElement("span"), "inline");
        $text = $this->makeFrame($dompdf, $document->createTextNode("continuation"), "inline");
        $untouched = $this->makeFrame($dompdf, $document->createElement("span"), "inline");
        $block->append_child($inline);
        $inline->append_child($kept);
        $inline->append_child($moved);
        $moved->append_child($text);
        $inline->append_child($untouched);

        $this->assertInstanceOf(Inline::class, $inline);
        $this->assertInstanceOf(Text::class, $text);
        $text->set_position(10, 20);
        $text->set_containing_block(1, 2, 30, 40);
        $text->set_text_spacing(3.0);

        $inline->split($moved);
        $continuation = $inline->get_next_sibling();
        $this->assertInstanceOf(Inline::class, $continuation);
        $this->assertSame($kept, $inline->get_first_child());
        $this->assertSame($moved, $continuation->get_first_child());
        $this->assertSame($untouched, $moved->get_next_sibling());
        $this->assertPristine($moved);
        $this->assertPristine($untouched);
    }

    public function testCleanSubtreesAtPageReflow(): void
    {
        $checkedPerPage = [];
        $dompdf = new Dompdf();
        $dompdf->setCallbacks([
            [
                "event" => "begin_page_reflow",
                "f" => function ($frame) use (&$checkedPerPage) {
                    $checked = 0;
                    $this->assertCleanSubtrees($frame, $checked);
                    $checkedPerPage[] = $checked;
                }
            ]
        ]);
        $dompdf->loadHtml(
            "<html><body><p>First page</p>"
            . "<p style='page-break-before: always'><span>Second page</span></p></body></html>"
        );
        $dompdf->render();

        $this->assertCount(2, $checkedPerPage);
        foreach ($checkedPerPage as $checked) {
            $this->assertGreaterThan(0, $checked);
        }
    }
}
