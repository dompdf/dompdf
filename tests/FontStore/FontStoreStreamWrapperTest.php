<?php
namespace Dompdf\Tests\FontStore;

use Dompdf\FontStore\FontStoreStreamWrapper;
use Dompdf\FontStore\LocalFontStore;
use Dompdf\FontStore\MemoryFontStore;
use Dompdf\Helpers;
use Dompdf\Tests\TestCase;

class FontStoreStreamWrapperTest extends TestCase
{
    public function testFileFunctions(): void
    {
        $store = new MemoryFontStore();
        $base = FontStoreStreamWrapper::register($store);

        $this->assertTrue(is_dir($base));
        $this->assertTrue(is_writable($base));
        $this->assertFalse(file_exists("$base/font.ttf"));

        $this->assertSame(10, file_put_contents("$base/font.ttf", "0123456789"));
        $this->assertSame("0123456789", $store->read("font.ttf"));
        $this->assertTrue(file_exists("$base/font.ttf"));
        $this->assertTrue(is_file("$base/font.ttf"));
        $this->assertSame("2345", file_get_contents("$base/font.ttf", false, null, 2, 4));
        $this->assertSame(["0123456789"], file("$base/font.ttf"));

        $handle = fopen("$base/font.ttf", "rb");
        fseek($handle, 8);
        $this->assertSame("89", fread($handle, 10));
        $this->assertTrue(feof($handle));
        $this->assertSame(10, fstat($handle)["size"]);
        fclose($handle);

        $this->assertTrue(rename("$base/font.ttf", "$base/moved.ttf"));
        $this->assertFalse($store->has("font.ttf"));
        $this->assertSame("0123456789", $store->read("moved.ttf"));

        $this->assertTrue(unlink("$base/moved.ttf"));
        $this->assertFalse($store->has("moved.ttf"));
    }

    public function testWritesOnClose(): void
    {
        $store = new MemoryFontStore();
        $base = FontStoreStreamWrapper::register($store);

        $handle = fopen("$base/font.ufm", "w+");
        fwrite($handle, "line 1\n");
        fwrite($handle, "line 2\n");
        $this->assertFalse($store->has("font.ufm"));
        fclose($handle);

        $this->assertSame("line 1\nline 2\n", $store->read("font.ufm"));

        $handle = fopen("$base/font.ufm", "rb+");
        fseek($handle, 5);
        fwrite($handle, "X");
        fclose($handle);
        $this->assertSame("line X\nline 2\n", $store->read("font.ufm"));
    }

    public function testMissingFilesAndUnknownStores(): void
    {
        $base = FontStoreStreamWrapper::register(new MemoryFontStore());

        $this->assertFalse(@fopen("$base/missing.ttf", "r"));
        $this->assertFalse(file_exists("$base/dir/font.ttf"));
        $this->assertFalse(file_exists(FontStoreStreamWrapper::PROTOCOL . "://unknown/font.ttf"));
    }

    public function testWriteFileAtomicWritesToStore(): void
    {
        $store = new MemoryFontStore();
        $base = FontStoreStreamWrapper::register($store);

        $this->assertTrue(Helpers::writeFileAtomic("$base/font.ufm.json", "{}"));
        $this->assertSame("{}", $store->read("font.ufm.json"));
        // No temporary entries are left behind
        $this->assertSame(2, $store->getSize());
    }

    public function testLocalStoreRejectsPaths(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new LocalFontStore(sys_get_temp_dir()))->has("../font.ttf");
    }
}
