<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\FontStore;

use Dompdf\Helpers;

/**
 * Stores fonts as files in a local directory
 *
 * Unlike the default font directory handling, no registry file is kept: a
 * font is found by its file name alone, which is derived from its URL.
 */
class LocalFontStore implements FontStoreInterface
{
    /**
     * @var string
     */
    private $dir;

    /**
     * @param string $dir An existing, writable directory
     */
    public function __construct(string $dir)
    {
        $this->dir = rtrim($dir, "/\\");
    }

    public function has(string $key): bool
    {
        return is_file($this->path($key));
    }

    public function read(string $key): ?string
    {
        $path = $this->path($key);
        $content = is_file($path) ? @file_get_contents($path) : false;

        return $content === false ? null : $content;
    }

    public function write(string $key, string $content): bool
    {
        return Helpers::writeFileAtomic($this->path($key), $content);
    }

    public function delete(string $key): void
    {
        $path = $this->path($key);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function path(string $key): string
    {
        if ($key === "" || basename($key) !== $key || $key === "..") {
            throw new \InvalidArgumentException("Invalid font store key: $key");
        }

        return $this->dir . "/" . $key;
    }
}
