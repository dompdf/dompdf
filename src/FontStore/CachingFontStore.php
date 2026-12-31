<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\FontStore;

/**
 * Puts a fast store, usually a {@link MemoryFontStore}, in front of a slower
 * one such as a remote filesystem
 *
 * Reads are served from the cache when possible and fill it otherwise.
 * Writes go to both stores.
 */
class CachingFontStore implements FontStoreInterface
{
    /**
     * @var FontStoreInterface
     */
    private $store;

    /**
     * @var FontStoreInterface
     */
    private $cache;

    public function __construct(FontStoreInterface $store, ?FontStoreInterface $cache = null)
    {
        $this->store = $store;
        $this->cache = $cache ?? new MemoryFontStore();
    }

    public function has(string $key): bool
    {
        return $this->cache->has($key) || $this->store->has($key);
    }

    public function read(string $key): ?string
    {
        $content = $this->cache->read($key);
        if ($content !== null) {
            return $content;
        }

        $content = $this->store->read($key);
        if ($content !== null) {
            $this->cache->write($key, $content);
        }

        return $content;
    }

    public function write(string $key, string $content): bool
    {
        if (!$this->store->write($key, $content)) {
            return false;
        }

        $this->cache->write($key, $content);

        return true;
    }

    public function delete(string $key): void
    {
        $this->cache->delete($key);
        $this->store->delete($key);
    }
}
