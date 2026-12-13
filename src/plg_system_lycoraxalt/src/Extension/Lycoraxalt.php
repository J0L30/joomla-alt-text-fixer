<?php

/**
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lycorax\Plugin\System\Lycoraxalt\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;

/**
 * SEO extras of Lycorax Alt Text Fixer: /llms.txt and an image sitemap.
 *
 * Both are only served when the "SEO extras" switch in the component Options is on, the site
 * is online, and the global "Robots" setting does not say noindex. Nothing here makes an
 * outgoing request: the files are built from this site's own published, public articles.
 *
 * @since  1.0.0
 */
final class Lycoraxalt extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /** Paths served, relative to the site root. */
    private const FILES = [
        'llms.txt'                     => 'llms',
        'lycoraxalt-image-sitemap.xml' => 'sitemap',
    ];

    /** Limits keep both files small and fast. */
    private const LLMS_MAX    = 200;
    private const SITEMAP_MAX = 1000;

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterInitialise'     => 'serve',
            'onContentAfterSave'    => 'clearCache',
            'onContentAfterDelete'  => 'clearCache',
            'onContentChangeState'  => 'clearCache',
        ];
    }

    /** Answers /llms.txt and /lycoraxalt-image-sitemap.xml (also behind /index.php/). */
    public function serve(): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site') || !ComponentHelper::isEnabled('com_lycoraxalt')) {
            return;
        }

        $base = rtrim(Uri::base(true), '/');
        $path = Uri::getInstance()->getPath();
        $rel  = ltrim(substr($path, \strlen($base)), '/');
        $rel  = (string) preg_replace('#^index\.php/#', '', $rel);

        if (!isset(self::FILES[$rel])) {
            return;
        }

        if (!ComponentHelper::getParams('com_lycoraxalt')->get('seo_extras', 1)
            || $app->get('offline')
            || stripos((string) $app->get('robots', ''), 'noindex') !== false
        ) {
            // Step aside: Joomla answers this path as it normally would.
            return;
        }

        $kind = self::FILES[$rel];
        $body = $this->cached($kind);

        $app->setHeader('Content-Type', $kind === 'llms' ? 'text/plain; charset=utf-8' : 'application/xml; charset=utf-8', true);
        $app->setHeader('X-Robots-Tag', 'noindex', true);
        $app->sendHeaders();
        echo $body;
        $app->close();
    }

    public function clearCache(): void
    {
        try {
            Factory::getContainer()->get(CacheControllerFactoryInterface::class)
                ->createCacheController('output', ['defaultgroup' => 'plg_system_lycoraxalt'])
                ->clean();
        } catch (\Throwable $e) {
            // The cached copy expires by itself after 12 hours.
        }
    }

    private function cached(string $kind): string
    {
        $id = $kind . '-' . md5(Uri::root());

        try {
            $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)
                ->createCacheController('output', ['defaultgroup' => 'plg_system_lycoraxalt', 'lifetime' => 720, 'caching' => true]);
            $hit = $cache->get($id);

            if (\is_string($hit) && $hit !== '') {
                return $hit;
            }
        } catch (\Throwable $e) {
            $cache = null;
        }

        $body = $kind === 'llms' ? $this->buildLlms() : $this->buildSitemap();

        if ($cache) {
            $cache->store($body, $id);
        }

        return $body;
    }

    /** Published, public, currently visible articles in public categories. */
    private function articles(int $limit, string $order, bool $withText): array
    {
        $db     = $this->getDatabase();
        $levels = array_map('intval', Access::getAuthorisedViewLevels(0));
        $now    = Factory::getDate()->toSql();
        $cols   = ['a.id', 'a.title', 'a.alias', 'a.catid', 'a.language', 'a.metadesc', 'a.modified', 'a.images'];

        if ($withText) {
            $cols[] = 'a.introtext';
            $cols[] = 'a.fulltext';
        }

        $q = $db->getQuery(true)
            ->select($db->quoteName($cols, array_map(static fn ($c) => substr($c, 2), $cols)))
            ->from($db->quoteName('#__content', 'a'))
            ->join('INNER', $db->quoteName('#__categories', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('a.catid'))
            ->where($db->quoteName('a.state') . ' = 1')
            ->where($db->quoteName('c.published') . ' = 1')
            ->whereIn($db->quoteName('a.access'), $levels)
            ->whereIn($db->quoteName('c.access'), $levels)
            ->where('(' . $db->quoteName('a.publish_up') . ' IS NULL OR ' . $db->quoteName('a.publish_up') . ' <= :now1)')
            ->where('(' . $db->quoteName('a.publish_down') . ' IS NULL OR ' . $db->quoteName('a.publish_down') . ' > :now2)')
            ->bind(':now1', $now)
            ->bind(':now2', $now)
            ->order($db->quoteName($order) . ' DESC')
            ->setLimit($limit);

        return $db->setQuery($q)->loadObjectList();
    }

    private function url(object $a): string
    {
        return Route::link(
            'site',
            RouteHelper::getArticleRoute($a->id . ':' . $a->alias, (int) $a->catid, (string) $a->language),
            false,
            Route::TLS_IGNORE,
            true
        );
    }

    /** A short Markdown map of the site for AI assistants (llmstxt.org format). */
    private function buildLlms(): string
    {
        $app  = $this->getApplication();
        $name = $this->line((string) $app->get('sitename'));
        $desc = $this->line((string) $app->get('MetaDesc'));
        $out  = '# ' . ($name !== '' ? $name : Uri::root()) . "\n\n";

        if ($desc !== '') {
            $out .= '> ' . $desc . "\n\n";
        }

        $list = $this->articles(self::LLMS_MAX, 'a.publish_up', false);

        if ($list) {
            $out .= "## Articles\n\n";

            foreach ($list as $a) {
                $title = str_replace(['[', ']'], ['(', ')'], $this->line((string) $a->title));
                $meta  = $this->line((string) $a->metadesc);
                $out  .= '- [' . $title . '](' . $this->url($a) . ')' . ($meta !== '' ? ': ' . $meta : '') . "\n";
            }
        }

        return $out;
    }

    /** Google image sitemap of recently updated articles. */
    private function buildSitemap(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

        foreach ($this->articles(self::SITEMAP_MAX, 'a.modified', true) as $a) {
            $imgs = $this->imagesOf($a);

            if (!$imgs) {
                continue;
            }

            $xml .= '<url><loc>' . $this->xml($this->url($a)) . '</loc>';

            foreach (\array_slice($imgs, 0, 1000) as $src) {
                $xml .= '<image:image><image:loc>' . $this->xml($src) . '</image:loc></image:image>';
            }

            $xml .= "</url>\n";
        }

        return $xml . "</urlset>\n";
    }

    /** @return string[] Absolute image URLs of one article. */
    private function imagesOf(object $a): array
    {
        $srcs = [];
        $json = json_decode((string) $a->images, true);

        if (\is_array($json)) {
            foreach (['image_intro', 'image_fulltext'] as $k) {
                $srcs[] = (string) ($json[$k] ?? '');
            }
        }

        if (preg_match_all('/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $a->introtext . $a->fulltext, $m)) {
            foreach ($m[0] as $tag) {
                if (preg_match('/\ssrc\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $s)) {
                    $srcs[] = html_entity_decode($s[2] . ($s[3] ?? '') . ($s[4] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
        }

        $out = [];

        foreach ($srcs as $src) {
            // Joomla media fields add "#joomlaImage://..." after the path.
            $src = trim((string) preg_replace('/#.*$/', '', $src));

            if ($src === '' || stripos($src, 'data:') === 0) {
                continue;
            }

            if (strpos($src, '//') === 0) {
                $src = 'https:' . $src;
            } elseif (!preg_match('#^https?://#i', $src)) {
                $src = rtrim(Uri::root(), '/') . '/' . ltrim($src, '/');
            }

            $out[$src] = true;
        }

        return array_keys($out);
    }

    private function line(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strip_tags($s)));
    }

    private function xml(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
