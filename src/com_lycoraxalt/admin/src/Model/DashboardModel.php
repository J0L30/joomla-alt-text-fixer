<?php

/**
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lycorax\Component\Lycoraxalt\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;
use Lycorax\Component\Lycoraxalt\Administrator\Helper\Evaluator;
use Lycorax\Component\Lycoraxalt\Administrator\Helper\HtmlImages;
use Lycorax\Component\Lycoraxalt\Administrator\Helper\Rules;

/**
 * Scan, Fix all and Undo, in small batches.
 *
 * Sources: article text (introtext, fulltext), article intro/full images (images JSON),
 * and Custom modules (mod_custom content).
 *
 * @since  1.0.0
 */
class DashboardModel extends BaseDatabaseModel
{
    public const T_ITEMS = '#__lycoraxalt_items';
    public const T_ORIG  = '#__lycoraxalt_originals';

    /** Scan order of the sources. */
    public const SOURCES = ['article', 'module'];

    /** The Joomla manager each source belongs to: reading a source here needs core.manage there. */
    private const SOURCE_MANAGER = ['article' => 'com_content', 'module' => 'com_modules'];

    /** Article fields that hold HTML, and the JSON image keys. */
    private const HTML_FIELDS = ['introtext', 'fulltext'];
    private const JSON_IMAGES = [
        'image_intro'    => ['alt' => 'image_intro_alt', 'empty' => 'image_intro_alt_empty', 'caption' => 'image_intro_caption'],
        'image_fulltext' => ['alt' => 'image_fulltext_alt', 'empty' => 'image_fulltext_alt_empty', 'caption' => 'image_fulltext_caption'],
    ];

    /**
     * Sources this user may read: those whose own manager (Articles, Modules) they may open.
     *
     * @return string[]
     */
    public static function readableSources(User $user): array
    {
        return array_values(array_filter(
            self::SOURCES,
            static fn (string $s): bool => (bool) $user->authorise('core.manage', self::SOURCE_MANAGER[$s])
        ));
    }

    /* ------------------------------------------------------------------ Summary */

    /**
     * Numbers for the main screen.
     *
     * @return array<string,mixed>
     */
    public function getSummary(): array
    {
        $db = $this->getDatabase();

        $q = $db->getQuery(true)
            ->select([
                'COUNT(*) AS ' . $db->quoteName('scanned'),
                'SUM(CASE WHEN ' . $db->quoteName('issues') . ' <> ' . $db->quote('') . ' AND ' . $db->quoteName('status') . ' <> ' . $db->quote('fixed') . ' THEN 1 ELSE 0 END) AS ' . $db->quoteName('with_issue'),
                'SUM(CASE WHEN ' . $db->quoteName('fixable') . ' = 1 AND ' . $db->quoteName('status') . ' = ' . $db->quote('') . ' THEN 1 ELSE 0 END) AS ' . $db->quoteName('fixable'),
                'SUM(' . $db->quoteName('camera') . ') AS ' . $db->quoteName('camera'),
                'MAX(' . $db->quoteName('scanned') . ') AS ' . $db->quoteName('last_scan'),
            ])
            ->from($db->quoteName(self::T_ITEMS));
        $row = $db->setQuery($q)->loadAssoc() ?: [];

        $q = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName(self::T_ORIG));
        $undo = (int) $db->setQuery($q)->loadResult();

        $scanned   = (int) ($row['scanned'] ?? 0);
        $withIssue = (int) ($row['with_issue'] ?? 0);

        return [
            'scanned'    => $scanned,
            'with_issue' => $withIssue,
            'fixable'    => (int) ($row['fixable'] ?? 0),
            'camera'     => (int) ($row['camera'] ?? 0),
            'last_scan'  => $row['last_scan'] ?? null,
            'score'      => Evaluator::score($scanned, $withIssue),
            'undo'       => $undo,
            'issues'     => $this->issueCounts(),
        ];
    }

    /** @return array<string,int> Issue code => images still open with it. */
    private function issueCounts(): array
    {
        $db = $this->getDatabase();
        $q  = $db->getQuery(true)
            ->select($db->quoteName('issues'))
            ->from($db->quoteName(self::T_ITEMS))
            ->where($db->quoteName('issues') . ' <> ' . $db->quote(''))
            ->where($db->quoteName('status') . ' <> ' . $db->quote('fixed'));
        $out = [];

        foreach ($db->setQuery($q)->loadColumn() as $list) {
            foreach (explode(',', (string) $list) as $code) {
                $out[$code] = ($out[$code] ?? 0) + 1;
            }
        }

        arsort($out);

        return $out;
    }

    /**
     * Dry-run preview: exactly what Fix all would write.
     *
     * @param  string[]  $sources  Sources the user may read (see readableSources()).
     *
     * @return object[]
     */
    public function getPreview(int $limit = 200, array $sources = self::SOURCES): array
    {
        $sources = array_values(array_intersect($sources, self::SOURCES));

        if (!$sources) {
            return [];
        }

        $db = $this->getDatabase();
        $q  = $db->getQuery(true)
            ->select($db->quoteName(['id', 'source', 'item_id', 'field', 'src', 'item_title', 'has_alt', 'current_alt', 'issues', 'suggestion', 'confidence', 'lang']))
            ->from($db->quoteName(self::T_ITEMS))
            ->where($db->quoteName('fixable') . ' = 1')
            ->where($db->quoteName('status') . ' = ' . $db->quote(''))
            ->whereIn($db->quoteName('source'), $sources, ParameterType::STRING)
            ->order($db->quoteName('id') . ' ASC')
            ->setLimit($limit);

        return $db->setQuery($q)->loadObjectList();
    }

    /**
     * Images with a problem that Fix all does not change: to review by hand.
     *
     * @param  string[]  $sources  Sources the user may read (see readableSources()).
     *
     * @return object[]
     */
    public function getManual(int $limit = 100, array $sources = self::SOURCES): array
    {
        $sources = array_values(array_intersect($sources, self::SOURCES));

        if (!$sources) {
            return [];
        }

        $db = $this->getDatabase();
        $q  = $db->getQuery(true)
            ->select($db->quoteName(['id', 'source', 'item_id', 'field', 'src', 'item_title', 'has_alt', 'current_alt', 'issues', 'camera']))
            ->from($db->quoteName(self::T_ITEMS))
            ->where($db->quoteName('issues') . ' <> ' . $db->quote(''))
            ->where($db->quoteName('fixable') . ' = 0')
            ->where($db->quoteName('status') . ' <> ' . $db->quote('fixed'))
            ->whereIn($db->quoteName('source'), $sources, ParameterType::STRING)
            ->order($db->quoteName('id') . ' ASC')
            ->setLimit($limit);

        return $db->setQuery($q)->loadObjectList();
    }

    /* ------------------------------------------------------------------ Scan */

    /**
     * Scans one batch of articles or modules.
     *
     * @param  string  $source   "article" or "module".
     * @param  int     $afterId  Last id done (0 = start of this source).
     * @param  int     $size     Records per batch.
     * @param  string[] $allowed  Sources this user may read; the others are passed over, not scanned.
     *
     * @return array{source:string,after:int,done:bool,images:int}
     */
    public function scanBatch(string $source, int $afterId, int $size, array $allowed = self::SOURCES): array
    {
        $source = \in_array($source, self::SOURCES, true) ? $source : 'article';
        $size   = max(1, min(200, $size));
        $db     = $this->getDatabase();

        if ($source === 'article' && $afterId === 0) {
            // A new scan starts from a clean result table. Originals (the Undo copies) are kept.
            $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::T_ITEMS)))->execute();
        }

        $lang   = $this->siteLang();
        $rows   = !\in_array($source, $allowed, true) ? []
            : ($source === 'article' ? $this->loadArticles($afterId, $size) : $this->loadModules($afterId, $size));
        $now    = Factory::getDate()->toSql();
        $images = 0;
        $last   = $afterId;

        foreach ($rows as $r) {
            $last     = (int) $r->id;
            $itemLang = $lang;

            // Joomla articles and modules can carry their own language: trust it over the site's.
            if (empty($lang['forced']) && ($l = Rules::normLang($r->language ?? ''))) {
                $itemLang['lang'] = $l;
            }

            foreach ($this->collect($source, $r) as $img) {
                $ev = Evaluator::evaluate($img, [], $itemLang);
                $this->insertItem($source, (int) $r->id, $img, $ev, (string) $r->title, $now);
                $images++;
            }
        }

        $done = \count($rows) < $size;

        if ($done && $source === 'article') {
            return ['source' => 'module', 'after' => 0, 'done' => false, 'images' => $images];
        }

        if ($done) {
            $this->finalizeDuplicates();
        }

        return ['source' => $source, 'after' => $last, 'done' => $done, 'images' => $images];
    }

    /**
     * Images of one article or module, with the context the rules use.
     *
     * @return array<int,array<string,mixed>>
     */
    private function collect(string $source, object $r): array
    {
        $out = [];

        if ($source === 'module') {
            return $this->collectHtml('content', (string) $r->content, (string) $r->content, (string) $r->title);
        }

        $all = (string) $r->introtext . (string) $r->fulltext;

        foreach (self::HTML_FIELDS as $field) {
            // Why the whole article as context: a heading in the intro text can sit above an image in the full text.
            $out = array_merge($out, $this->collectHtml($field, (string) $r->{$field}, $all, (string) $r->title));
        }

        $json = json_decode((string) $r->images, true);

        if (\is_array($json)) {
            $pos = 0;

            foreach (self::JSON_IMAGES as $key => $k) {
                $src = trim((string) ($json[$key] ?? ''));

                if ($src === '') {
                    continue;
                }

                $out[] = [
                    'field'        => $key,
                    'index'        => 0,
                    'src'          => $src,
                    'alt'          => \array_key_exists($k['alt'], $json) ? (string) $json[$k['alt']] : null,
                    'caption'      => (string) ($json[$k['caption']] ?? ''),
                    'title'        => '',
                    'parent_title' => (string) $r->title,
                    'heading'      => '',
                    'position'     => ++$pos,
                    // Joomla's own "No description" box: the owner said this image is decorative.
                    'decorative'   => !empty($json[$k['empty']]),
                ];
            }
        }

        return $out;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function collectHtml(string $field, string $html, string $context, string $title): array
    {
        $out = [];

        foreach (HtmlImages::find($html) as $i => $img) {
            $out[] = [
                'field'        => $field,
                'index'        => $i,
                'src'          => $img['src'],
                'alt'          => $img['alt'],
                'caption'      => HtmlImages::figcaption($html, $img['offset']),
                'title'        => $img['title'],
                'parent_title' => $title,
                'heading'      => Rules::headingNear($context, [$img['tag']]),
                'position'     => $i + 1,
                'decorative'   => $img['decorative'],
            ];
        }

        return $out;
    }

    /**
     * @param  array<string,mixed>  $img
     * @param  array<string,mixed>  $ev
     */
    private function insertItem(string $source, int $itemId, array $img, array $ev, string $title, string $now): void
    {
        $alt = $img['alt'];
        $obj = (object) [
            'source'      => $source,
            'item_id'     => $itemId,
            'field'       => $img['field'],
            'img_index'   => (int) $img['index'],
            'src'         => mb_substr((string) $img['src'], 0, 2048),
            'item_title'  => mb_substr($title, 0, 400),
            'has_alt'     => $alt === null ? 0 : 1,
            'current_alt' => $alt,
            'alt_key'     => mb_substr(Rules::lower(Rules::clean((string) $alt)), 0, 191),
            'issues'      => implode(',', $ev['issues']),
            'camera'      => $ev['camera'] ? 1 : 0,
            'suggestion'  => mb_substr($ev['suggestion'], 0, 400),
            'confidence'  => $ev['confidence'],
            'lang'        => $ev['lang'],
            'fixable'     => $ev['fixable'] ? 1 : 0,
            'status'      => '',
            'scanned'     => $now,
        ];
        $this->getDatabase()->insertObject(self::T_ITEMS, $obj);
    }

    /** Duplicate alts can only be known once every image is scanned. */
    private function finalizeDuplicates(): void
    {
        $db = $this->getDatabase();
        $q  = $db->getQuery(true)
            ->select($db->quoteName('alt_key'))
            ->from($db->quoteName(self::T_ITEMS))
            ->where($db->quoteName('alt_key') . ' <> ' . $db->quote(''))
            ->group($db->quoteName('alt_key'))
            ->having('COUNT(*) > 1');
        $keys = $db->setQuery($q)->loadColumn();

        foreach ($keys as $key) {
            $q = $db->getQuery(true)
                ->select($db->quoteName(['id', 'issues', 'item_title', 'alt_key']))
                ->from($db->quoteName(self::T_ITEMS))
                ->where($db->quoteName('alt_key') . ' = :key')
                ->bind(':key', $key);

            foreach ($db->setQuery($q)->loadObjectList() as $row) {
                $issues   = array_filter(explode(',', (string) $row->issues));
                $issues[] = 'duplicate';

                if (Rules::lower(Rules::clean($row->item_title)) === $row->alt_key) {
                    $issues[] = 'title_only';
                }

                $list = implode(',', array_values(array_unique($issues)));
                $id   = (int) $row->id;
                $u    = $db->getQuery(true)
                    ->update($db->quoteName(self::T_ITEMS))
                    ->set($db->quoteName('issues') . ' = :issues')
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':issues', $list)
                    ->bind(':id', $id, ParameterType::INTEGER);
                $db->setQuery($u)->execute();
            }
        }
    }

    /**
     * Site language and the owner's language setting.
     *
     * @return array<string,mixed>
     */
    private function siteLang(): array
    {
        $mode   = (string) ComponentHelper::getParams('com_lycoraxalt')->get('language', 'auto');
        $locale = (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
        $db     = $this->getDatabase();
        $q      = $db->getQuery(true)
            ->select($db->quoteName('title'))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('state') . ' >= 0')
            ->order($db->quoteName('id') . ' DESC')
            ->setLimit(50);

        return Rules::detectLang($mode, $locale, $db->setQuery($q)->loadColumn());
    }

    /**
     * @param  int[]  $ids
     *
     * @return object[]
     */
    private function loadArticles(int $afterId, int $size, array $ids = []): array
    {
        $db = $this->getDatabase();
        $q  = $db->getQuery(true)
            ->select($db->quoteName(['id', 'title', 'introtext', 'fulltext', 'images', 'language', 'checked_out', 'created_by']))
            ->from($db->quoteName('#__content'))
            ->order($db->quoteName('id') . ' ASC');

        if ($ids) {
            $q->whereIn($db->quoteName('id'), $ids);
        } else {
            $q->where($db->quoteName('state') . ' >= 0')
                ->where($db->quoteName('id') . ' > :after')
                ->bind(':after', $afterId, ParameterType::INTEGER)
                ->setLimit($size);
        }

        return $db->setQuery($q)->loadObjectList();
    }

    /**
     * @param  int[]  $ids
     *
     * @return object[]
     */
    private function loadModules(int $afterId, int $size, array $ids = []): array
    {
        $db     = $this->getDatabase();
        $module = 'mod_custom';
        $q      = $db->getQuery(true)
            ->select($db->quoteName(['id', 'title', 'content', 'language', 'checked_out']))
            ->from($db->quoteName('#__modules'))
            ->where($db->quoteName('module') . ' = :module')
            ->where($db->quoteName('client_id') . ' = 0')
            ->bind(':module', $module)
            ->order($db->quoteName('id') . ' ASC');

        if ($ids) {
            $q->whereIn($db->quoteName('id'), $ids);
        } else {
            $q->where($db->quoteName('published') . ' >= 0')
                ->where($db->quoteName('id') . ' > :after')
                ->bind(':after', $afterId, ParameterType::INTEGER)
                ->setLimit($size);
        }

        return $db->setQuery($q)->loadObjectList();
    }

    /* ------------------------------------------------------------------ Fix all */

    /**
     * Applies the suggestions for a batch of articles/modules.
     *
     * @return array{fixed:int,skipped:int,remaining:int}
     */
    public function fixBatch(int $size, User $user): array
    {
        $db    = $this->getDatabase();
        $fixed = 0;
        $skip  = 0;
        $q     = $db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('source') . ', ' . $db->quoteName('item_id'))
            ->from($db->quoteName(self::T_ITEMS))
            ->where($db->quoteName('fixable') . ' = 1')
            ->where($db->quoteName('status') . ' = ' . $db->quote(''))
            ->setLimit(max(1, min(100, $size)));

        foreach ($db->setQuery($q)->loadObjectList() as $t) {
            [$f, $s] = $this->fixRecord((string) $t->source, (int) $t->item_id, $user);
            $fixed  += $f;
            $skip   += $s;
        }

        if ($fixed) {
            $this->cleanCaches();
        }

        return ['fixed' => $fixed, 'skipped' => $skip, 'remaining' => $this->countPending()];
    }

    private function countPending(): int
    {
        $db = $this->getDatabase();
        $q  = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName(self::T_ITEMS))
            ->where($db->quoteName('fixable') . ' = 1')
            ->where($db->quoteName('status') . ' = ' . $db->quote(''));

        return (int) $db->setQuery($q)->loadResult();
    }

    /** @return array{0:int,1:int} fixed, skipped */
    private function fixRecord(string $source, int $id, User $user): array
    {
        $db   = $this->getDatabase();
        $q    = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName(self::T_ITEMS))
            ->where($db->quoteName('source') . ' = :source')
            ->where($db->quoteName('item_id') . ' = :id')
            ->where($db->quoteName('fixable') . ' = 1')
            ->where($db->quoteName('status') . ' = ' . $db->quote(''))
            ->bind(':source', $source)
            ->bind(':id', $id, ParameterType::INTEGER);
        $rows = $db->setQuery($q)->loadObjectList();
        $rec  = $this->loadRecord($source, $id);

        if (!$rec || !$this->canWrite($source, $rec, $user)) {
            $this->setStatus(array_column($rows, 'id'), 'skipped');

            return [0, \count($rows)];
        }

        $fields = $this->fieldsOf($source, $rec);
        $done   = [];
        $missed = [];
        $origs  = [];

        foreach ($rows as $row) {
            $res = $this->applyOne($fields, $row, $row->suggestion);

            if ($res === null) {
                $missed[] = (int) $row->id;
                continue;
            }

            $done[]  = (int) $row->id;
            $origs[] = [$row, $res];
        }

        if ($done) {
            $db->transactionStart();

            try {
                $this->saveFields($source, $id, $rec, $fields);

                foreach ($origs as [$row, $res]) {
                    $this->keepOriginal($row, $res);
                }

                $this->setStatus($done, 'fixed');
                $db->transactionCommit();
            } catch (\Throwable $e) {
                $db->transactionRollback();
                $this->setStatus(array_merge($done, $missed), 'skipped');

                return [0, \count($rows)];
            }
        }

        $this->setStatus($missed, 'skipped');

        return [\count($done), \count($missed)];
    }

    /**
     * Writes one alt into the in-memory copy of the record's fields.
     * Returns what was there before, or null when the image changed since the scan.
     *
     * @param  array<string,string>  $fields  Field name => value, changed in place.
     * @param  ?string               $alt     New alt, or null to remove the attribute/key.
     *
     * @return array{existed:bool,alt:?string,old_tag:?string,new_tag:?string}|null
     */
    private function applyOne(array &$fields, object $row, ?string $alt): ?array
    {
        $field = (string) $row->field;

        if (isset(self::JSON_IMAGES[$field])) {
            $json = json_decode((string) ($fields['images'] ?? ''), true);
            $key  = self::JSON_IMAGES[$field]['alt'];

            if (!\is_array($json) || trim((string) ($json[$field] ?? '')) !== $row->src) {
                return null;
            }

            $existed = \array_key_exists($key, $json);
            $before  = $existed ? (string) $json[$key] : null;

            if (!$this->sameAsScan($row, $before)) {
                return null;
            }

            if ($alt === null) {
                unset($json[$key]);
            } else {
                $json[$key] = $alt;
            }

            $encoded = json_encode($json);

            // Why: json_encode() returns false on bad UTF-8; writing that would empty the article's images field.
            if ($encoded === false) {
                return null;
            }

            $fields['images'] = $encoded;

            return ['existed' => $existed, 'alt' => $before, 'old_tag' => null, 'new_tag' => null];
        }

        if (!\array_key_exists($field, $fields)) {
            return null;
        }

        $images = HtmlImages::find((string) $fields[$field]);
        $i      = HtmlImages::locate($images, (int) $row->img_index, (string) $row->src);

        if ($i === null || !$this->sameAsScan($row, $images[$i]['alt'])) {
            return null;
        }

        $old              = $images[$i]['tag'];
        $new              = HtmlImages::setAlt($old, $alt);
        $fields[$field]   = HtmlImages::replaceAt((string) $fields[$field], $images[$i]['offset'], $old, $new);

        return ['existed' => $images[$i]['alt'] !== null, 'alt' => $images[$i]['alt'], 'old_tag' => $old, 'new_tag' => $new];
    }

    /** True when the image still has the alt the scan saw (nobody edited it in between). */
    private function sameAsScan(object $row, ?string $now): bool
    {
        return ((int) $row->has_alt === 1) === ($now !== null) && (string) $row->current_alt === (string) $now;
    }

    /**
     * The first time an image is changed, its alt (or "no alt at all") is kept for Undo.
     *
     * @param  array<string,mixed>  $res
     */
    private function keepOriginal(object $row, array $res): void
    {
        $db     = $this->getDatabase();
        $source = (string) $row->source;
        $itemId = (int) $row->item_id;
        $field  = (string) $row->field;
        $index  = (int) $row->img_index;
        $q      = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName(self::T_ORIG))
            ->where($db->quoteName('source') . ' = :source')
            ->where($db->quoteName('item_id') . ' = :item')
            ->where($db->quoteName('field') . ' = :field')
            ->where($db->quoteName('img_index') . ' = :idx')
            ->bind(':source', $source)
            ->bind(':item', $itemId, ParameterType::INTEGER)
            ->bind(':field', $field)
            ->bind(':idx', $index, ParameterType::INTEGER);
        $existing = (int) $db->setQuery($q)->loadResult();

        if ($existing) {
            // Already changed before: keep the first original, remember only the latest written tag.
            $tag = $res['new_tag'];
            $u   = $db->getQuery(true)
                ->update($db->quoteName(self::T_ORIG))
                ->set($db->quoteName('written_tag') . ' = :tag')
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':tag', $tag, $tag === null ? ParameterType::NULL : ParameterType::STRING)
                ->bind(':id', $existing, ParameterType::INTEGER);
            $db->setQuery($u)->execute();

            return;
        }

        $obj = (object) [
            'source'       => $source,
            'item_id'      => $itemId,
            'field'        => $field,
            'img_index'    => $index,
            'src'          => (string) $row->src,
            'alt_existed'  => $res['existed'] ? 1 : 0,
            'original_alt' => $res['alt'],
            'original_tag' => $res['old_tag'],
            'written_tag'  => $res['new_tag'],
            'undo_failed'  => 0,
            'created'      => Factory::getDate()->toSql(),
        ];
        $db->insertObject(self::T_ORIG, $obj, 'id');
    }

    /* ------------------------------------------------------------------ Undo */

    /**
     * Puts back the alt each image had before this extension first changed it.
     *
     * @return array{restored:int,skipped:int,remaining:int}
     */
    public function undoBatch(int $size, User $user): array
    {
        $db       = $this->getDatabase();
        $restored = 0;
        $skipped  = 0;
        $q        = $db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('source') . ', ' . $db->quoteName('item_id'))
            ->from($db->quoteName(self::T_ORIG))
            ->where($db->quoteName('undo_failed') . ' = 0')
            ->setLimit(max(1, min(100, $size)));

        foreach ($db->setQuery($q)->loadObjectList() as $t) {
            [$r, $s]   = $this->undoRecord((string) $t->source, (int) $t->item_id, $user);
            $restored += $r;
            $skipped  += $s;
        }

        if ($restored) {
            $this->cleanCaches();
        }

        $q = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName(self::T_ORIG))
            ->where($db->quoteName('undo_failed') . ' = 0');

        return ['restored' => $restored, 'skipped' => $skipped, 'remaining' => (int) $db->setQuery($q)->loadResult()];
    }

    /** Lets Undo try again the images it could not restore last time. */
    public function resetUndoFailures(): void
    {
        $db = $this->getDatabase();
        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName(self::T_ORIG))
                ->set($db->quoteName('undo_failed') . ' = 0')
        )->execute();
    }

    /** @return array{0:int,1:int} restored, skipped */
    private function undoRecord(string $source, int $id, User $user): array
    {
        $db   = $this->getDatabase();
        $q    = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName(self::T_ORIG))
            ->where($db->quoteName('source') . ' = :source')
            ->where($db->quoteName('item_id') . ' = :id')
            ->where($db->quoteName('undo_failed') . ' = 0')
            ->bind(':source', $source)
            ->bind(':id', $id, ParameterType::INTEGER);
        $rows = $db->setQuery($q)->loadObjectList();
        $rec  = $this->loadRecord($source, $id);

        if ($rec && !$this->canWrite($source, $rec, $user)) {
            $this->markUndoFailed(array_column($rows, 'id'));

            return [0, \count($rows)];
        }

        if (!$rec) {
            // The article or module was deleted: nothing left to restore, so its copies go too.
            $this->deleteOriginals(array_column($rows, 'id'));

            return [0, \count($rows)];
        }

        $fields = $this->fieldsOf($source, $rec);
        $done   = [];
        $failed = [];

        foreach ($rows as $o) {
            if ($this->restoreOne($fields, $o)) {
                $done[] = $o;
            } else {
                $failed[] = (int) $o->id;
            }
        }

        if ($done) {
            $db->transactionStart();

            try {
                $this->saveFields($source, $id, $rec, $fields);
                $this->deleteOriginals(array_map(static fn ($o) => (int) $o->id, $done));

                foreach ($done as $o) {
                    $this->markItemRestored($o);
                }

                $db->transactionCommit();
            } catch (\Throwable $e) {
                $db->transactionRollback();
                $this->markUndoFailed(array_column($rows, 'id'));

                return [0, \count($rows)];
            }
        }

        $this->markUndoFailed($failed);

        return [\count($done), \count($failed)];
    }

    /**
     * Restores one image in the in-memory fields.
     *
     * @param  array<string,string>  $fields  Field name => value, changed in place.
     */
    private function restoreOne(array &$fields, object $o): bool
    {
        $field    = (string) $o->field;
        $original = (int) $o->alt_existed === 1 ? (string) $o->original_alt : null;

        if (isset(self::JSON_IMAGES[$field])) {
            $json = json_decode((string) ($fields['images'] ?? ''), true);

            if (!\is_array($json)) {
                return false;
            }

            $key = self::JSON_IMAGES[$field]['alt'];

            if ($original === null) {
                unset($json[$key]);
            } else {
                $json[$key] = $original;
            }

            $encoded = json_encode($json);

            // Same guard as in applyOne(): never write false (an empty images field) back.
            if ($encoded === false) {
                return false;
            }

            $fields['images'] = $encoded;

            return true;
        }

        if (!\array_key_exists($field, $fields)) {
            return false;
        }

        $images = HtmlImages::find((string) $fields[$field]);
        $i      = HtmlImages::locate($images, (int) $o->img_index, (string) $o->src);

        if ($i === null) {
            return false;
        }

        $tag = $images[$i]['tag'];
        // Untouched since our last write: put back the exact original bytes. Edited since: only the alt.
        $new            = ($o->written_tag !== null && $tag === $o->written_tag && $o->original_tag !== null)
            ? (string) $o->original_tag
            : HtmlImages::setAlt($tag, $original);
        $fields[$field] = HtmlImages::replaceAt((string) $fields[$field], $images[$i]['offset'], $tag, $new);

        return true;
    }

    private function markItemRestored(object $o): void
    {
        $db       = $this->getDatabase();
        $source   = (string) $o->source;
        $itemId   = (int) $o->item_id;
        $field    = (string) $o->field;
        $index    = (int) $o->img_index;
        $hasAlt   = (int) $o->alt_existed;
        $original = $hasAlt ? (string) $o->original_alt : null;
        $q        = $db->getQuery(true)
            ->update($db->quoteName(self::T_ITEMS))
            ->set($db->quoteName('status') . ' = ' . $db->quote(''))
            ->set($db->quoteName('has_alt') . ' = :has')
            ->set($db->quoteName('current_alt') . ' = :alt')
            ->where($db->quoteName('source') . ' = :source')
            ->where($db->quoteName('item_id') . ' = :item')
            ->where($db->quoteName('field') . ' = :field')
            ->where($db->quoteName('img_index') . ' = :idx')
            ->bind(':has', $hasAlt, ParameterType::INTEGER)
            ->bind(':alt', $original, $original === null ? ParameterType::NULL : ParameterType::STRING)
            ->bind(':source', $source)
            ->bind(':item', $itemId, ParameterType::INTEGER)
            ->bind(':field', $field)
            ->bind(':idx', $index, ParameterType::INTEGER);
        $db->setQuery($q)->execute();
    }

    /**
     * @param  array<int|string>  $ids
     */
    private function deleteOriginals(array $ids): void
    {
        $ids = array_map('intval', $ids);

        if (!$ids) {
            return;
        }

        $db = $this->getDatabase();
        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName(self::T_ORIG))
                ->whereIn($db->quoteName('id'), $ids)
        )->execute();
    }

    /**
     * @param  array<int|string>  $ids
     */
    private function markUndoFailed(array $ids): void
    {
        $ids = array_map('intval', $ids);

        if (!$ids) {
            return;
        }

        $db = $this->getDatabase();
        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName(self::T_ORIG))
                ->set($db->quoteName('undo_failed') . ' = 1')
                ->whereIn($db->quoteName('id'), $ids)
        )->execute();
    }

    /* ------------------------------------------------------------------ Shared */

    private function loadRecord(string $source, int $id): ?object
    {
        $rows = $source === 'module' ? $this->loadModules(0, 1, [$id]) : $this->loadArticles(0, 1, [$id]);

        return $rows[0] ?? null;
    }

    /** @return array<string,string> */
    private function fieldsOf(string $source, object $rec): array
    {
        if ($source === 'module') {
            return ['content' => (string) $rec->content];
        }

        return ['introtext' => (string) $rec->introtext, 'fulltext' => (string) $rec->fulltext, 'images' => (string) $rec->images];
    }

    /**
     * Only write what this user may edit, and never under someone who has it open.
     */
    private function canWrite(string $source, object $rec, User $user): bool
    {
        $checkedOut = (int) ($rec->checked_out ?? 0);

        if ($checkedOut !== 0 && $checkedOut !== (int) $user->id) {
            return false;
        }

        if ($source === 'module') {
            return $user->authorise('core.edit', 'com_modules.module.' . (int) $rec->id);
        }

        $asset = 'com_content.article.' . (int) $rec->id;

        return $user->authorise('core.edit', $asset)
            || ($user->authorise('core.edit.own', $asset) && (int) $rec->created_by === (int) $user->id);
    }

    /**
     * Writes only the columns that changed, with a prepared statement.
     *
     * @param  array<string,string>  $fields
     */
    private function saveFields(string $source, int $id, object $rec, array $fields): void
    {
        $db    = $this->getDatabase();
        $table = $source === 'module' ? '#__modules' : '#__content';
        $q     = $db->getQuery(true)->update($db->quoteName($table));
        $any   = false;

        foreach ($fields as $col => $value) {
            if ((string) $rec->{$col} === $value) {
                continue;
            }

            $param = ':v_' . $col;
            $q->set($db->quoteName($col) . ' = ' . $param);
            $q->bind($param, $fields[$col]);
            $any = true;
        }

        if (!$any) {
            return;
        }

        $q->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($q)->execute();
    }

    /**
     * @param  array<int|string>  $ids
     */
    private function setStatus(array $ids, string $status): void
    {
        $ids = array_map('intval', $ids);

        if (!$ids) {
            return;
        }

        $db = $this->getDatabase();
        $q  = $db->getQuery(true)
            ->update($db->quoteName(self::T_ITEMS))
            ->set($db->quoteName('status') . ' = :status')
            ->whereIn($db->quoteName('id'), $ids)
            ->bind(':status', $status);

        if ($status === 'fixed') {
            $q->set($db->quoteName('current_alt') . ' = ' . $db->quoteName('suggestion'))
                ->set($db->quoteName('has_alt') . ' = 1');
        }

        $db->setQuery($q)->execute();
    }

    /** Pages cached by Joomla must show the new alt text, and the SEO files must be rebuilt. */
    private function cleanCaches(): void
    {
        try {
            $factory = Factory::getContainer()->get(CacheControllerFactoryInterface::class);

            foreach (['com_content', 'com_modules', 'mod_custom', 'page', 'plg_system_lycoraxalt'] as $group) {
                $factory->createCacheController('callback', ['defaultgroup' => $group])->clean();
            }
        } catch (\Throwable $e) {
            // A cache that cannot be cleaned expires on its own; the content is already saved.
        }
    }
}
