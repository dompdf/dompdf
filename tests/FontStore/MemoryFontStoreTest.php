<?php
namespace Dompdf\Tests\FontStore;

use Dompdf\FontStore\CachingFontStore;
use Dompdf\FontStore\MemoryFontStore;
use Dompdf\Tests\TestCase;

class MemoryFontStoreTest extends TestCase
{
    public function testReadWriteDelete(): void
    {
        $store = new MemoryFontStore();

        $this->assertFalse($store->has("a"));
        $this->assertNull($store->read("a"));

        $this->assertTrue($store->write("a", "content"));
        $this->assertTrue($store->has("a"));
        $this->assertSame("content", $store->read("a"));
        $this->assertSame(7, $store->getSize());

        $store->delete("a");
        $this->assertFalse($store->has("a"));
        $this->assertSame(0, $store->getSize());
    }

    public function testEvictsLeastRecentlyUsedEntries(): void
    {
        $store = new MemoryFontStore(10);
        $store->write("a", "aaaa");
        $store->write("b", "bbbb");
        $store->read("a");

        $this->assertTrue($store->write("c", "cccc"));

        $this->assertTrue($store->has("a"));
        $this->assertFalse($store->has("b"));
        $this->assertTrue($store->has("c"));
        $this->assertSame(8, $store->getSize());
    }

    public function testRejectsEntriesLargerThanLimit(): void
    {
        $store = new MemoryFontStore(3);

        $this->assertFalse($store->write("a", "aaaa"));
        $this->assertFalse($store->has("a"));
    }

    public function testCachingStoreFillsCacheOnRead(): void
    {
        $backend = new MemoryFontStore();
        $cache = new MemoryFontStore();
        $store = new CachingFontStore($backend, $cache);

        $backend->write("a", "content");
        $this->assertTrue($store->has("a"));
        $this->assertFalse($cache->has("a"));

        $this->assertSame("content", $store->read("a"));
        $this->assertTrue($cache->has("a"));

        $store->write("b", "written");
        $this->assertSame("written", $backend->read("b"));
        $this->assertSame("written", $cache->read("b"));

        $store->delete("b");
        $this->assertFalse($backend->has("b"));
        $this->assertFalse($cache->has("b"));
    }
}
