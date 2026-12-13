<?php

/**
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lycorax\Component\Lycoraxalt\Administrator\Helper;

\defined('_JEXEC') or die;

/**
 * Finds <img> tags in stored HTML and changes only their alt attribute.
 *
 * Why not DOMDocument: loading and saving a whole article would re-format the owner's HTML.
 * Here only the bytes of the one <img> tag change, so Undo can put back the exact original tag.
 *
 * @since  1.0.0
 */
final class HtmlImages
{
    /** One <img> tag, with quoted attribute values that may contain ">". */
    private const TAG_RE = '/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i';

    /** One attribute: name, then an optional value. */
    private const ATTR_RE = '/\s([a-zA-Z_:][-a-zA-Z0-9_:.]*)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?/';

    /**
     * @return array<int,array{offset:int,tag:string,src:string,alt:?string,title:string,decorative:bool}>
     */
    public static function find(string $html): array
    {
        $out = [];

        if (!preg_match_all(self::TAG_RE, $html, $m, PREG_OFFSET_CAPTURE)) {
            return $out;
        }

        foreach ($m[0] as [$tag, $offset]) {
            $attrs = self::attributes($tag);
            $out[] = [
                'offset'     => (int) $offset,
                'tag'        => $tag,
                'src'        => $attrs['src'] ?? '',
                'alt'        => \array_key_exists('alt', $attrs) ? $attrs['alt'] : null,
                'title'      => $attrs['title'] ?? '',
                // Why: role="presentation" / aria-hidden="true" is the owner saying "decorative".
                'decorative' => \in_array(strtolower($attrs['role'] ?? ''), ['presentation', 'none'], true)
                    || strtolower($attrs['aria-hidden'] ?? '') === 'true',
            ];
        }

        return $out;
    }

    /** @return array<string,string> Lowercase attribute name => decoded value. */
    public static function attributes(string $tag): array
    {
        $inner = (string) preg_replace('/^<img\b|\/?>$/i', '', $tag);
        $out   = [];

        if (preg_match_all(self::ATTR_RE, ' ' . $inner, $m, PREG_SET_ORDER)) {
            foreach ($m as $a) {
                $name = strtolower($a[1]);

                if (isset($out[$name])) {
                    continue;
                }

                $v          = $a[2] ?? '';
                $v          = ($v !== '' && ($v[0] === '"' || $v[0] === "'")) ? substr($v, 1, -1) : $v;
                $out[$name] = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return $out;
    }

    /** Returns the tag with its alt set to $alt, or with the alt attribute removed when $alt is null. */
    public static function setAlt(string $tag, ?string $alt): string
    {
        $attr = $alt === null ? '' : ' alt="' . htmlspecialchars($alt, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';

        // Why walk the attributes: quoted values are consumed whole, so "alt=" inside a title is never touched.
        if (preg_match_all(self::ATTR_RE, $tag, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, 4)) {
            foreach ($m as $a) {
                if (strtolower($a[1][0]) === 'alt') {
                    return substr_replace($tag, $attr, $a[0][1], \strlen($a[0][0]));
                }
            }
        }

        if ($alt === null) {
            return $tag;
        }

        return substr($tag, 0, 4) . $attr . substr($tag, 4);
    }

    /** Caption of the <figure> the image sits in, if any. */
    public static function figcaption(string $html, int $offset): string
    {
        $before = substr($html, 0, $offset);
        $open   = strripos($before, '<figure');

        if ($open === false || stripos($before, '</figure>', $open) !== false) {
            return '';
        }

        $after = substr($html, $offset);
        $close = stripos($after, '</figure>');

        if ($close === false) {
            return '';
        }

        return preg_match('/<figcaption\b[^>]*>(.*?)<\/figcaption>/is', substr($after, 0, $close), $m) ? Rules::clean($m[1]) : '';
    }

    /**
     * Locates one image again at write time: same position and same src, else the first image
     * with that src. Returns its index in find() or null when it is gone.
     *
     * @param  array  $images  Result of find().
     * @param  array<int,array<string,mixed>>  $images
     */
    public static function locate(array $images, int $index, string $src): ?int
    {
        if (isset($images[$index]) && $images[$index]['src'] === $src) {
            return $index;
        }

        foreach ($images as $i => $img) {
            if ($img['src'] === $src) {
                return $i;
            }
        }

        return null;
    }

    /** Replaces the tag found at $offset with $newTag. */
    public static function replaceAt(string $html, int $offset, string $oldTag, string $newTag): string
    {
        return substr_replace($html, $newTag, $offset, \strlen($oldTag));
    }
}
