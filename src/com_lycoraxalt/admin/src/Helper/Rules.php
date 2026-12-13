<?php

/**
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lycorax\Component\Lycoraxalt\Administrator\Helper;

\defined('_JEXEC') or die;

/**
 * Deterministic EN/FR/AR alt text rules: language detection, issue detection and suggestions.
 *
 * Why this class has no Joomla calls: the rules are the heart of the extension, so they must
 * be testable with plain PHP and give the same answer for the same input (no AI, no network).
 * Ported from the Lycorax Alt Text Fixer WordPress plugin 1.1.0 so both agree on what a "bad"
 * alt is.
 *
 * @since  1.0.0
 */
final class Rules
{
    /** Supported suggestion languages. */
    public const LANGS = ['en', 'fr', 'ar'];

    /** Search engines and screen readers handle ~125 characters well; longer alts get cut. */
    public const MAX_ALT = 125;

    /** Arabic script block (covers Arabic, Persian and Urdu letters). */
    public const ARABIC_RE = '/[\x{0600}-\x{06FF}]/u';

    /** Words that say nothing about the picture, in the three supported languages. */
    public const GENERIC_RE = '/^(image|img|photo|picture|product|produit|untitled|sans titre|dsc|img_\d+|\d+|صورة|منتج|بدون عنوان)$/iu';

    /** Angle words read from file names, per language. */
    public const ANGLES = [
        'en' => [
            'FRONT' => 'front view', 'BACK' => 'back view', 'LEFT' => 'left side view',
            'RIGHT' => 'right side view', 'SIDE' => 'side view', 'TOP' => 'top view',
            'BOTTOM' => 'sole view', 'SOLE' => 'sole view', 'DETAIL' => 'close-up detail',
            'ZOOM' => 'close-up detail', 'LIFESTYLE' => 'worn on model', 'MODEL' => 'worn on model',
            'PAIR' => 'pair view',
        ],
        'fr' => [
            'FRONT' => 'vue de face', 'BACK' => 'vue de dos', 'LEFT' => 'vue du côté gauche',
            'RIGHT' => 'vue du côté droit', 'SIDE' => 'vue de côté', 'TOP' => 'vue de dessus',
            'BOTTOM' => 'vue de la semelle', 'SOLE' => 'vue de la semelle', 'DETAIL' => 'gros plan sur les détails',
            'ZOOM' => 'gros plan sur les détails', 'LIFESTYLE' => 'porté par un modèle', 'MODEL' => 'porté par un modèle',
            'PAIR' => 'vue de la paire',
        ],
        'ar' => [
            'FRONT' => 'منظر أمامي', 'BACK' => 'منظر خلفي', 'LEFT' => 'منظر جانبي أيسر',
            'RIGHT' => 'منظر جانبي أيمن', 'SIDE' => 'منظر جانبي', 'TOP' => 'منظر علوي',
            'BOTTOM' => 'منظر النعل', 'SOLE' => 'منظر النعل', 'DETAIL' => 'لقطة مقرّبة للتفاصيل',
            'ZOOM' => 'لقطة مقرّبة للتفاصيل', 'LIFESTYLE' => 'يرتديه عارض', 'MODEL' => 'يرتديه عارض',
            'PAIR' => 'منظر للزوج',
        ],
    ];

    /** French file-name words map onto the same angles ("chaussure-dos.jpg"). */
    public const FILE_ALIASES = [
        'FACE' => 'FRONT', 'AVANT' => 'FRONT', 'DOS' => 'BACK', 'ARRIERE' => 'BACK', 'COTE' => 'SIDE',
        'DESSUS' => 'TOP', 'SEMELLE' => 'SOLE', 'DETAILS' => 'DETAIL', 'CLOSEUP' => 'DETAIL',
        'MODELE' => 'MODEL', 'PAIRE' => 'PAIR',
    ];

    /** List separators: Arabic uses its own comma so RTL text reads naturally. */
    public const SEP = ['en' => ', ', 'fr' => ', ', 'ar' => '، '];

    /**
     * Strips tags, decodes entities and collapses whitespace.
     *
     * @param  mixed  $s  Any scalar; null and non-strings are cast.
     */
    public static function clean($s): string
    {
        $s = (string) $s;
        $s = (string) preg_replace('/<[^>]*>/', ' ', $s);
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = (string) preg_replace('/\s+/u', ' ', $s);

        return trim($s);
    }

    /** Character length that counts Arabic letters as one each. */
    public static function len(string $s): int
    {
        return mb_strlen($s, 'UTF-8');
    }

    /** Lowercase that also works for accented letters. */
    public static function lower(string $s): string
    {
        return mb_strtolower($s, 'UTF-8');
    }

    /**
     * "fr-FR", "fr_CA", "ar-AA" -> "fr" / "ar". Anything unsupported -> null.
     *
     * @param  mixed  $v  Language tag.
     */
    public static function normLang($v): ?string
    {
        if (preg_match('/^([a-z]{2})(?:[-_]|$)/', strtolower(trim((string) $v)), $m) && \in_array($m[1], self::LANGS, true)) {
            return $m[1];
        }

        return null;
    }

    /** @return array{0:int,1:int} Arabic count, Latin count. */
    private static function scriptCounts(string $s): array
    {
        $ar    = preg_match_all(self::ARABIC_RE, $s);
        $latin = preg_match_all('/[A-Za-z\x{00C0}-\x{00FF}]/u', $s);

        return [(int) $ar, (int) $latin];
    }

    /**
     * Language of a set of texts by script, when the site language says nothing useful.
     *
     * @param  string[]  $texts  Article or module titles.
     */
    public static function scriptLang(array $texts): ?string
    {
        [$ar, $latin] = self::scriptCounts(implode(' ', array_filter(array_map('strval', $texts))));

        return ($ar > 20 && $ar > $latin) ? 'ar' : null;
    }

    /**
     * Site language, in order of trust: the owner's setting, the site language, then the
     * script of the titles.
     *
     * @param  string    $override  "auto", "mixed", "en", "fr" or "ar".
     * @param  string    $locale    Joomla language tag, e.g. "fr-FR".
     * @param  string[]  $texts     Sample of titles.
     *
     * @return array{lang:string,source:string,forced:bool,mixed?:bool}
     */
    public static function detectLang($override, $locale, array $texts = []): array
    {
        $o = strtolower((string) $override);

        if ($o === 'mixed') {
            // Why: the site language is still needed as the fallback for names with no clear signal.
            $base           = self::detectLang('auto', $locale, $texts);
            $base['source'] = 'mixed';
            $base['mixed']  = true;

            return $base;
        }

        if (\in_array($o, self::LANGS, true)) {
            return ['lang' => $o, 'source' => 'override', 'forced' => true];
        }

        $l = self::normLang($locale);

        if ($l && $l !== 'en') {
            return ['lang' => $l, 'source' => 'locale', 'forced' => false];
        }

        // Why: English is the default install language, so it is weak evidence; titles can overrule it.
        $s = self::scriptLang($texts);

        if ($s) {
            return ['lang' => $s, 'source' => 'titles_script', 'forced' => false];
        }

        return ['lang' => $l ?: 'en', 'source' => $l ? 'locale' : 'default', 'forced' => false];
    }

    /**
     * Language for one alt. The words added to an alt must follow the script of the title it is
     * built from, or the alt mixes RTL and LTR text and reads badly in a screen reader.
     *
     * @param  mixed  $title  Title the alt is built from.
     */
    public static function altLangFor($title, string $siteLang, bool $forced = false, bool $perName = false): string
    {
        if ($forced) {
            return $siteLang;
        }

        if ($perName) {
            return self::textLang($title, $siteLang);
        }

        $t            = (string) $title;
        [$ar, $latin] = self::scriptCounts($t);

        if ($ar > $latin) {
            return 'ar';
        }

        if ($siteLang !== 'ar' || !$latin) {
            return $siteLang;
        }

        return preg_match('/[éèêàçùœ]|\b(de|du|des|en|pour|avec|la|le|les)\b/iu', $t) ? 'fr' : 'en';
    }

    /**
     * File name without folder, query, Joomla media fragment, extension or size suffix.
     *
     * @param  mixed  $src  Image path or URL.
     */
    public static function fileBase($src): string
    {
        $f = (string) $src;
        $f = (string) preg_replace('/[?#].*$/', '', $f);
        $f = basename(str_replace('\\', '/', $f));
        $f = rawurldecode($f);
        $f = (string) preg_replace('/\.[a-z0-9]+$/i', '', $f);
        $f = (string) preg_replace('/(-\d+x\d+|-scaled|-rotated|@\dx)$/i', '', $f);

        return $f;
    }

    /**
     * Judges an alt the way a screen reader user and an image search engine would.
     *
     * @param  array<string,int>  $seen  Lowercase alt => how many images use it.
     *
     * @return string[] Issue codes; empty means the alt is fine.
     * @param  mixed  $alt
     * @param  mixed  $title
     * @param  mixed  $src
     */
    public static function altIssues($alt, $title = '', array $seen = [], $src = ''): array
    {
        $a = self::clean($alt);

        if ($a === '') {
            return ['missing'];
        }

        $out   = [];
        $low   = self::lower($a);
        $count = isset($seen[$low]) ? (int) $seen[$low] : 0;
        $base  = trim(self::lower((string) preg_replace('/[_-]+/', ' ', self::fileBase($src))));

        if ($base !== '' && $low === $base) {
            $out[] = 'filename';
        }

        if (self::len($a) < 5 || preg_match(self::GENERIC_RE, $a)) {
            $out[] = 'generic';
        }

        if (strpos($a, ' ') === false && preg_match('/\.(jpe?g|png|webp|gif|avif)$|^[\w-]*\d{3,}[\w-]*$|_/i', $a)) {
            $out[] = 'filename';
        }

        if (self::len($a) > self::MAX_ALT) {
            $out[] = 'too_long';
        }

        if ($count > 1) {
            $out[] = 'duplicate';
        }

        if (preg_match('/^(image|picture|photo) of /i', $a) || preg_match('/^(image|photo) d[eu] /i', $a) || preg_match('/^صورة (لـ?|ل)/u', $a)) {
            $out[] = 'redundant_prefix';
        }

        if ((string) $title !== '' && self::lower(self::clean($title)) === $low && $count > 1) {
            $out[] = 'title_only';
        }

        return array_values(array_unique($out));
    }

    /** Cuts at a word boundary, max 125 characters including the ellipsis. */
    public static function cap(string $s): string
    {
        if (self::len($s) <= self::MAX_ALT) {
            return $s;
        }

        $cut = mb_substr($s, 0, self::MAX_ALT - 1, 'UTF-8');
        $cut = (string) preg_replace('/\s+\S*$/u', '', $cut);
        $cut = (string) preg_replace('/[\s,،\-–]+$/u', '', $cut);

        return $cut . '…';
    }

    /**
     * Angle key (FRONT, BACK...) named in a file name, or null.
     *
     * @param  mixed  $src
     */
    public static function angleFromFile($src): ?string
    {
        $file = basename((string) preg_replace('/[?#].*$/', '', (string) $src));

        if (class_exists('Normalizer')) {
            $file = (string) \Normalizer::normalize($file, \Normalizer::FORM_D);
        } else {
            // Hosts without the intl extension: fold the accents French file names use.
            $file = str_replace(
                ['à', 'â', 'ä', 'ç', 'é', 'è', 'ê', 'ë', 'î', 'ï', 'ô', 'ö', 'ù', 'û', 'ü', 'ÿ', 'À', 'Â', 'Ç', 'É', 'È', 'Ê', 'Î', 'Ô', 'Ù', 'Û'],
                ['a', 'a', 'a', 'c', 'e', 'e', 'e', 'e', 'i', 'i', 'o', 'o', 'u', 'u', 'u', 'y', 'A', 'A', 'C', 'E', 'E', 'E', 'I', 'O', 'U', 'U'],
                $file
            );
        }

        $file = strtoupper((string) preg_replace('/[\x{0300}-\x{036f}]/u', '', $file));
        $keys = array_merge(array_keys(self::ANGLES['en']), array_keys(self::FILE_ALIASES));

        foreach ($keys as $k) {
            if (preg_match('/(^|[_\-.\s])' . $k . '([_\-.\s]|$)/', $file)) {
                return self::FILE_ALIASES[$k] ?? $k;
            }
        }

        return null;
    }

    /**
     * Is this text just a camera or file name ("IMG_1234", "DSC0042", "a1b2c3d4e5")?
     *
     * @param  mixed  $s
     */
    public static function looksLikeFilename($s): bool
    {
        $s = trim((string) $s);

        return $s === ''
            // Camera, phone and chat app names: IMG_1234, DSC_0042, PXL_2026..., "WhatsApp Image 2026-10-01 at 10.22.33", IMG-20260101-WA0001.
            || (bool) preg_match('/^(img|image|dsc[nf]?|pxl|mvimg|gopr|dji|cimg|pict|imag|photo|pic|screenshot|screen shot|capture|capture d.(é|e)cran|whatsapp image|whatsapp|wa)[\s_\-.]*\d[\d\s_\-.]*((at|à)[\d\s_\-.]+)?(wa\d+)?(\s*\(\d+\))?$/iu', $s)
            // Words that only say "a picture": image-2, unnamed (1), download, sans-titre.
            || (bool) preg_match('/^(image|img|photo|picture|pic|untitled|sans[\s_-]?titre|unnamed|download|t(é|e)l(é|e)chargement|file|fichier|product|produit)([\s_\-.]*\d+)?(\s*\(\d+\))?$/iu', $s)
            || (bool) preg_match('/^[\w-]*\d{4,}[\w-]*$/', $s)
            // Hashes and UUIDs from upload tools and CDNs (at least one digit, so "facade-decade" stays a word).
            || (bool) preg_match('/^(?=[a-f0-9-]*\d)[a-f0-9-]{12,}$/i', $s);
    }

    /**
     * Is the image file named like a camera or app made it ("IMG_1234.jpg", "WhatsApp Image ...", a hash)?
     * Only flagged: renaming files can break links, so the extension never renames them.
     *
     * @param  mixed  $src
     */
    public static function isCameraFilename($src): bool
    {
        $base = trim(self::fileBase($src));

        if ($base === '') {
            return false;
        }

        // Why: upload tools add "-1", "-2" when a name is taken ("IMG_1234-1.jpg").
        $base = (string) preg_replace('/-\d{1,2}$/', '', $base);

        return self::looksLikeFilename($base) || self::looksLikeFilename(str_replace(['_', '-'], ' ', $base));
    }

    /**
     * Language of one text: Arabic script, else French or English words, else the fallback.
     *
     * @param  mixed  $text
     * @param  mixed  $fallback
     */
    public static function textLang($text, $fallback = 'en'): string
    {
        $t            = self::clean($text);
        $fallback     = \in_array($fallback, self::LANGS, true) ? $fallback : 'en';
        [$ar, $latin] = self::scriptCounts($t);

        if ($ar > $latin) {
            return 'ar';
        }

        if (!$latin) {
            return $fallback;
        }

        $fr = preg_match_all('/[éèêëàâçùûîïôœ]|\b(de|du|des|en|pour|avec|la|le|les|et|au|aux|un|une|sans|sur|homme|femme|enfant)\b/iu', $t);
        $en = preg_match_all('/\b(the|and|for|with|of|in|on|men|mens|women|womens|kids|set|pack)\b/i', $t);

        if ($fr > $en) {
            return 'fr';
        }

        if ($en > $fr) {
            return 'en';
        }

        // Why: a Latin name with no clue keeps the site language, unless the site is Arabic,
        // where a Latin name is far more likely English than Arabic.
        return $fallback === 'ar' ? 'en' : $fallback;
    }

    /**
     * Text of the last heading (h1-h6) before an image in an article's HTML.
     *
     * @param  string    $html     Article or module content.
     * @param  string[]  $needles  Strings that locate the image (the exact <img> tag, the file name).
     */
    public static function headingNear($html, array $needles): string
    {
        $html = (string) $html;
        $pos  = false;

        foreach ($needles as $n) {
            $n = (string) $n;

            if ($n === '') {
                continue;
            }

            $p = strpos($html, $n);

            if ($p !== false && ($pos === false || $p < $pos)) {
                $pos = $p;
            }
        }

        if ($pos === false) {
            return '';
        }

        if (!preg_match_all('/<h([1-6])\b[^>]*>(.*?)<\/h\1>/is', substr($html, 0, $pos), $m)) {
            return '';
        }

        $text = self::clean(end($m[2]));

        return self::len($text) >= 3 ? self::cap($text) : '';
    }

    /**
     * Suggestion for an image in an article or module.
     *
     * Order: a caption is the owner's own description (high); a real image title is close
     * (medium); the nearest heading, the file name or the parent title are only hints (review);
     * with no honest context the alt is left empty rather than inventing what is in the picture.
     *
     * @param  array<string,mixed>  $img   {src, caption, title, parent_title, heading, position}.
     * @param  string  $lang  en|fr|ar.
     *
     * @return array{alt:string,confidence:string,lang:string}
     */
    public static function suggestMediaAlt(array $img, $lang = 'en'): array
    {
        $l       = \in_array($lang, self::LANGS, true) ? $lang : 'en';
        $caption = self::clean($img['caption'] ?? '');
        $title   = self::clean($img['title'] ?? '');
        $parent  = self::clean($img['parent_title'] ?? '');
        $heading = self::clean($img['heading'] ?? '');
        $src     = (string) ($img['src'] ?? '');
        $base    = self::fileBase($src);

        $fromFile = (string) preg_replace('/[_-]+/', ' ', $base);
        $fromFile = (string) preg_replace('/\b\d{3,}\b|\b[a-f0-9]{8,}\b/i', '', $fromFile);
        $fromFile = trim((string) preg_replace('/\s+/u', ' ', $fromFile));

        $angle = self::angleFromFile($src);
        // Why count only words of 2+ letters: "logo-a" or "img-2-b" are not a description.
        $words = 0;

        // Why skip angle words: "teapot-back.jpg" names one thing plus a view, so the page
        // title with the translated view ("Silver teapot - back view") says more than "Teapot back".
        $angleWords = array_merge(array_keys(self::ANGLES['en']), array_keys(self::FILE_ALIASES));

        foreach (explode(' ', $fromFile) as $w) {
            if (self::len($w) >= 2 && !ctype_digit($w) && !($angle && \in_array(strtoupper($w), $angleWords, true))) {
                ++$words;
            }
        }

        // Why: Latin file names can't be told apart between English and French, so they are
        // accepted for both; Arabic only reuses a file name written in Arabic script.
        $fileOk = $l === 'ar' ? (bool) preg_match(self::ARABIC_RE, $fromFile) : true;

        $titleIsReal = $title !== '' && self::len($title) > 5
            && !self::looksLikeFilename($title)
            && self::lower($title) !== self::lower($base)
            && self::lower($title) !== self::lower($fromFile);

        if ($caption !== '') {
            $alt  = $caption;
            $conf = 'high';
        } elseif ($titleIsReal) {
            $alt  = $title;
            $conf = 'medium';
        } elseif ($heading !== '') {
            $alt  = $heading;
            $conf = 'review';
        } elseif ($words >= 2 && $fileOk && !self::looksLikeFilename($base)) {
            $alt  = self::ucfirst($fromFile) . ($parent !== '' && self::lower($parent) !== self::lower($fromFile) ? ' - ' . $parent : '');
            $conf = 'review';
        } elseif ($parent !== '') {
            $alt  = $parent . ' - ' . ($angle ? self::ANGLES[$l][$angle] : self::imageLabel($l, (int) ($img['position'] ?? 1)));
            $conf = 'review';
        } else {
            $alt  = '';
            $conf = 'manual';
        }

        return ['alt' => self::cap(self::clean($alt)), 'confidence' => $conf, 'lang' => $l];
    }

    /** "image 2" in the right language. */
    private static function imageLabel(string $l, int $pos): string
    {
        $pos = max(1, $pos);

        return $l === 'ar' ? 'صورة ' . $pos : 'image ' . $pos;
    }

    /** Multibyte-safe ucfirst. */
    private static function ucfirst(string $s): string
    {
        return mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($s, 1, null, 'UTF-8');
    }
}
