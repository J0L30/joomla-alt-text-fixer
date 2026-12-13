<?php

/**
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lycorax\Component\Lycoraxalt\Administrator\Helper;

\defined('_JEXEC') or die;

/**
 * Pure scan logic: turns what is known about one image into a reviewable record.
 *
 * @since  1.0.0
 */
final class Evaluator
{
    /** Confidence levels, best first. "manual" is never applied by Fix all. */
    public const CONFIDENCE = ['high', 'medium', 'review', 'manual'];

    /**
     * Builds the scan record for one image.
     *
     * @param  array<string,mixed>  $img   alt (null = no alt attribute), src, title, caption, parent_title, heading,
     *                       position, decorative (true when the owner marked the image as decorative).
     *
     * @param  array<string,int>    $seen  Lowercase alt => number of images using it.
     * @param  array<string,mixed>  $lang  {lang, forced, mixed} from Rules::detectLang().
     *
     * @return array{issues:string[],camera:bool,suggestion:string,confidence:string,lang:string,fixable:bool}
     */
    public static function evaluate(array $img, array $seen, array $lang): array
    {
        $siteLang = $lang['lang'] ?? 'en';
        $forced   = !empty($lang['forced']);
        $src      = (string) ($img['src'] ?? '');
        $alt      = $img['alt'] ?? null;
        $ctxTitle = (string) ($img['parent_title'] ?? '');

        $issues = Rules::altIssues((string) $alt, $ctxTitle, $seen, $src);
        $camera = Rules::isCameraFilename($src);

        $titleForLang = $ctxTitle !== '' ? $ctxTitle : (string) ($img['title'] ?? '');
        $altLang      = Rules::altLangFor($titleForLang, $siteLang, $forced, !empty($lang['mixed']));

        $suggestion = '';
        $confidence = 'manual';

        if ($issues) {
            $s          = Rules::suggestMediaAlt($img, $altLang);
            $suggestion = $s['alt'];
            $confidence = $s['confidence'];

            // Why: suggesting the same text the image already has would "fix" nothing.
            if ($suggestion !== '' && Rules::lower($suggestion) === Rules::lower(Rules::clean((string) $alt))) {
                $suggestion = '';
                $confidence = 'manual';
            }
        }

        return [
            'issues'     => $issues,
            'camera'     => $camera,
            'suggestion' => $suggestion,
            'confidence' => $confidence,
            'lang'       => $altLang,
            'fixable'    => self::fixable($alt, $issues, !empty($img['decorative'])) && $suggestion !== '',
        ];
    }

    /**
     * Fix all only writes where the alt is missing, empty, or a file or camera name.
     * Other problems (too long, duplicate, "image of...") are shown for review by hand.
     * Images the owner marked as decorative are never touched.
     *
     * @param  string[]  $issues
     */
    public static function fixable(?string $alt, array $issues, bool $decorative = false): bool
    {
        if ($decorative) {
            return false;
        }

        if (\in_array('missing', $issues, true) || \in_array('filename', $issues, true)) {
            return true;
        }

        return Rules::looksLikeFilename(Rules::clean((string) $alt));
    }

    /** Score: share of images whose alt text needs no change, 0 to 100. Null when nothing was scanned. */
    public static function score(int $total, int $withIssue): ?int
    {
        if ($total <= 0) {
            return null;
        }

        return (int) round(100 * max(0, $total - $withIssue) / $total);
    }
}
