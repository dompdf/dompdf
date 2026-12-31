<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\FontStore;

/**
 * Keeps fonts in memory, for environments without a writable filesystem
 *
 * Share one instance between renders, e.g. as a service in a long-running
 * worker, to reuse fonts across documents. With a size limit, the least
 * recently used entries are dropped when a write exceeds it. Keep the limit
 * well above the size of the fonts a single document uses, as an entry may
 * otherwise be dropped while that document is rendered.
 */
class MemoryFontStore implements FontStoreInterface
{
    /**
     * @var string[]
     */
    private $entries = [];

    /**
     * @var int
     */
    private $size = 0;

    /**
     * @var int
     */
    private $maxBytes;

    /**
     * @param int $maxBytes The maximum total size of all entries, in bytes,
     *                      or 0 for no limit
     */
    public function __construct(int $maxBytes = 0)
    {
        $this->maxBytes = $maxBytes;
    }

    public function has(string $key): bool
    {
        return isset($this->entries[$key]);
    }

    public function read(string $key): ?string
    {
        if (!isset($this->entries[$key])) {
            return null;
        }

        // Move the entry to the end, which holds the most recently used
        $content = $this->entries[$key];
        unset($this->entries[$key]);
        $this->entries[$key] = $content;

        return $content;
    }

    public function write(string $key, string $content): bool
    {
        $length = strlen($content);
        if ($this->maxBytes > 0 && $length > $this->maxBytes) {
            return false;
        }

        $this->delete($key);

        while ($this->maxBytes > 0 && $this->size + $length > $this->maxBytes) {
            reset($this->entries);
            $this->delete(key($this->entries));
        }

        $this->entries[$key] = $content;
        $this->size += $length;

        return true;
    }

    public function delete(string $key): void
    {
        if (isset($this->entries[$key])) {
            $this->size -= strlen($this->entries[$key]);
            unset($this->entries[$key]);
        }
    }

    /**
     * @return int The total size of all entries, in bytes
     */
    public function getSize(): int
    {
        return $this->size;
    }
}
