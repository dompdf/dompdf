<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\FontStore;

/**
 * Exposes font stores as paths of the form `dompdf-font://<store id>/<key>`
 *
 * The PDF backend and php-font-lib read and write fonts through file paths.
 * This stream wrapper maps those paths to a {@link FontStoreInterface}, so
 * they work unchanged with any store.
 *
 * Opened files are buffered in memory. Written content is passed to the
 * store in a single write when the file is closed or flushed.
 *
 * @internal
 */
class FontStoreStreamWrapper
{
    const PROTOCOL = "dompdf-font";

    private const MODE_DIR = 0040777;
    private const MODE_FILE = 0100666;

    /**
     * @var FontStoreInterface[]
     */
    private static $stores = [];

    /**
     * @var resource|null
     */
    public $context;

    /**
     * @var FontStoreInterface
     */
    private $store;

    /**
     * @var string
     */
    private $key;

    /**
     * @var resource
     */
    private $buffer;

    /**
     * @var bool
     */
    private $writable = false;

    /**
     * @var bool
     */
    private $dirty = false;

    /**
     * Makes a store available through the stream wrapper
     *
     * @param FontStoreInterface $store
     * @return string The base path of the store, without trailing slash
     */
    public static function register(FontStoreInterface $store): string
    {
        if (!in_array(self::PROTOCOL, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::PROTOCOL, self::class);
        }

        $id = spl_object_hash($store);
        self::$stores[$id] = $store;

        return self::PROTOCOL . "://" . $id;
    }

    /**
     * @param string $path
     * @return bool Whether the path points into a font store
     */
    public static function isStorePath(string $path): bool
    {
        return strpos($path, self::PROTOCOL . "://") === 0;
    }

    /**
     * @param string $path
     * @return array|null The store and the key, which is empty for the store
     *                    root, or null if the path does not point into a
     *                    registered store
     */
    private static function resolve(string $path): ?array
    {
        if (!self::isStorePath($path)) {
            return null;
        }

        $parts = explode("/", substr($path, strlen(self::PROTOCOL) + 3), 2);
        if (!isset(self::$stores[$parts[0]])) {
            return null;
        }

        $key = $parts[1] ?? "";
        if (strpos($key, "/") !== false) {
            return null;
        }

        return [self::$stores[$parts[0]], $key];
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        $resolved = self::resolve($path);
        if ($resolved === null || $resolved[1] === "") {
            return false;
        }

        [$this->store, $this->key] = $resolved;
        $mode = str_replace(["b", "t"], "", $mode);
        $type = $mode[0] ?? "r";

        $content = null;
        if ($type === "r" || $type === "a" || $type === "c") {
            $content = $this->store->read($this->key);
            if ($content === null && $type === "r") {
                return false;
            }
        } elseif ($type === "x" && $this->store->has($this->key)) {
            return false;
        } elseif ($type !== "w" && $type !== "x") {
            return false;
        }

        $this->buffer = fopen("php://memory", "w+b");
        if ($content !== null) {
            fwrite($this->buffer, $content);
            if ($type !== "a") {
                rewind($this->buffer);
            }
        }

        $this->writable = $type !== "r" || strpos($mode, "+") !== false;
        // Like on a filesystem, opening for writing creates the file
        $this->dirty = $this->writable && $content === null;

        return true;
    }

    public function stream_read(int $count)
    {
        return fread($this->buffer, $count);
    }

    public function stream_write(string $data): int
    {
        if (!$this->writable) {
            return 0;
        }

        $this->dirty = true;

        return (int) fwrite($this->buffer, $data);
    }

    public function stream_truncate(int $size): bool
    {
        if (!$this->writable) {
            return false;
        }

        $this->dirty = true;

        return ftruncate($this->buffer, $size);
    }

    public function stream_seek(int $offset, int $whence = SEEK_SET): bool
    {
        return fseek($this->buffer, $offset, $whence) === 0;
    }

    public function stream_tell(): int
    {
        return (int) ftell($this->buffer);
    }

    public function stream_eof(): bool
    {
        return feof($this->buffer);
    }

    public function stream_stat(): array
    {
        $stat = fstat($this->buffer);

        return self::stat(self::MODE_FILE, $stat["size"]);
    }

    public function stream_flush(): bool
    {
        if (!$this->dirty) {
            return true;
        }

        $position = ftell($this->buffer);
        rewind($this->buffer);
        $written = $this->store->write($this->key, (string) stream_get_contents($this->buffer));
        fseek($this->buffer, $position);
        $this->dirty = !$written;

        return $written;
    }

    public function stream_close(): void
    {
        $this->stream_flush();
        fclose($this->buffer);
    }

    public function stream_lock(int $operation): bool
    {
        return true;
    }

    public function stream_set_option(int $option, int $arg1, ?int $arg2): bool
    {
        return false;
    }

    /**
     * @return array|false
     */
    public function url_stat(string $path, int $flags)
    {
        $resolved = self::resolve($path);
        if ($resolved === null) {
            return false;
        }

        [$store, $key] = $resolved;
        if ($key === "") {
            return self::stat(self::MODE_DIR, 0);
        }

        // The size is not known without reading the entry, which can be
        // expensive. Callers only need to know whether the file exists
        return $store->has($key) ? self::stat(self::MODE_FILE, 0) : false;
    }

    public function unlink(string $path): bool
    {
        $resolved = self::resolve($path);
        if ($resolved === null || $resolved[1] === "") {
            return false;
        }

        $resolved[0]->delete($resolved[1]);

        return true;
    }

    public function rename(string $from, string $to): bool
    {
        $source = self::resolve($from);
        $target = self::resolve($to);
        if ($source === null || $target === null || $source[1] === "" || $target[1] === "") {
            return false;
        }

        $content = $source[0]->read($source[1]);
        if ($content === null || !$target[0]->write($target[1], $content)) {
            return false;
        }

        $source[0]->delete($source[1]);

        return true;
    }

    private static function stat(int $mode, int $size): array
    {
        $stat = [
            "dev" => 0,
            "ino" => 0,
            "mode" => $mode,
            "nlink" => 1,
            "uid" => 0,
            "gid" => 0,
            "rdev" => 0,
            "size" => $size,
            "atime" => 0,
            "mtime" => 0,
            "ctime" => 0,
            "blksize" => -1,
            "blocks" => -1,
        ];

        return array_merge(array_values($stat), $stat);
    }
}
