<?php
/**
 * @package dompdf
 * @link    https://github.com/dompdf/dompdf
 * @license http://www.gnu.org/copyleft/lesser.html GNU Lesser General Public License
 */
namespace Dompdf\FontStore;

/**
 * Storage for fonts loaded via @font-face and their metrics
 *
 * Keys are flat file names such as `family_normal_<hash>.ttf`, without
 * directory separators. Implementations must make each write atomic: a
 * concurrent read returns either the previous content or the complete new
 * content, never a partial one.
 *
 * Set a store with {@link \Dompdf\Options::setFontStore()}. Font files are
 * then read and written through the store instead of the font directory,
 * and no font registry file is maintained for them.
 */
interface FontStoreInterface
{
    /**
     * @param string $key
     * @return bool Whether an entry exists for the key
     */
    public function has(string $key): bool;

    /**
     * @param string $key
     * @return string|null The content, or null if there is no entry
     */
    public function read(string $key): ?string;

    /**
     * @param string $key
     * @param string $content
     * @return bool Whether the content was stored
     */
    public function write(string $key, string $content): bool;

    /**
     * @param string $key
     */
    public function delete(string $key): void;
}
