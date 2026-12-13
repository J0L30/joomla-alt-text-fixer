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

    /**
     * Stands for "scheme://host[:port]" in the cached files.
     *
     * Why: the cache holds one host-free copy of each file and the real origin is put in when it is
     * served. A forged Host header can then never plant its links in the copy other visitors get,
     * nor fill the cache with one copy per invented host name. It contains a control character, which
     * is stripped from every piece of article text, so content can never produce it.
     */
    private const ORIGIN = "\x1Alcxalt-origin\x1A";

    /** A plain DNS name, IPv4 address or bracketed IPv6 address. Anything else is not served. */
    private const HOST_RE = '/^(?:(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?|\[[0-9a-f:.]+\])$/i';

    /**
     * @return array<string,string>
     */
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
        /** @var \Joomla\CMS\Application\SiteApplication $app */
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

        $origin = $this->origin();

        if ($origin === null) {
            // A malformed Host header: never build links from it.
            return;
        }

        $kind = self::FILES[$rel];
        $body = str_replace(self::ORIGIN, $kind === 'llms' ? $origin : $this->xml($origin), $this->cached($kind));

        $app->setHeader('Content-Type', $kind === 'llms' ? 'text/plain; charset=utf-8' : 'application/xml; charset=utf-8', true);
        $app->setHeader('X-Robots-Tag', 'noindex', true);
        $app->setHeader('X-Content-Type-Options', 'nosniff', true);
        // Why: the links follow the site address the request was made to; shared caches must keep them apart.
        $app->setHeader('Vary', 'Host', true);
        $app->sendHeaders();
        echo $body;
        $app->close();
    }

    /** "scheme://host[:port]" of the site (its live_site setting when set), or null when the host is not a valid name. */
    private function origin(): ?string
    {
        $root = new Uri(Uri::root());
        $host = (string) $root->getHost();
        $scheme = strtolower((string) $root->getScheme());

        if (!preg_match(self::HOST_RE, $host) || !\in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $root->toString(['scheme', 'host', 'port']);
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
        // One copy per file, whatever the Host header said (see ORIGIN).
        $id = $kind . '-v2';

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

    /**
     * Published, public, currently visible articles in public categories.
     *
     * @return object[]
     */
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

    /** Article link as ORIGIN + path, so the cached copy holds no host. */
    private function url(object $a): string
    {
        $path = Route::link(
            'site',
            // Joomla core passes "id:alias" slugs here too; its docblock just says int.
            // @phpstan-ignore argument.type
            RouteHelper::getArticleRoute($a->id . ':' . $a->alias, (int) $a->catid, (string) $a->language),
            false,
            Route::TLS_IGNORE,
            false
        );

        return self::ORIGIN . '/' . ltrim($this->noControl($path), '/');
    }

    /** A short Markdown map of the site for AI assistants (llmstxt.org format). */
    private function buildLlms(): string
    {
        $app  = $this->getApplication();
        $name = $this->line((string) $app->get('sitename'));
        $desc = $this->line((string) $app->get('MetaDesc'));
        $out  = '# ' . ($name !== '' ? $name : self::ORIGIN . rtrim(Uri::root(true), '/') . '/') . "\n\n";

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

            $xml .= '<url><loc>' . $this->xmlUrl($this->url($a)) . '</loc>';

            foreach (\array_slice($imgs, 0, 1000) as $src) {
                $xml .= '<image:image><image:loc>' . $this->xmlUrl($src) . '</image:loc></image:image>';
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
                    $srcs[] = html_entity_decode(($s[2] ?? '') . ($s[3] ?? '') . ($s[4] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
        }

        $out = [];

        foreach ($srcs as $src) {
            // Joomla media fields add "#joomlaImage://..." after the path.
            $src = trim((string) preg_replace('/#.*$/', '', $this->noControl($src)));

            if ($src === '' || (preg_match('#^[a-z][a-z0-9+.-]*:#i', $src) && !preg_match('#^https?://#i', $src))) {
                // data:, javascript: and any other non-web scheme never belongs in a sitemap.
                continue;
            }

            if (strpos($src, '//') === 0) {
                $src = 'https:' . $src;
            } elseif ($src[0] === '/') {
                // Already a path from the domain root: adding the site folder again would double it.
                $src = self::ORIGIN . $src;
            } elseif (!preg_match('#^https?://#i', $src)) {
                $src = self::ORIGIN . rtrim(Uri::root(true), '/') . '/' . $src;
            }

            $out[$src] = true;
        }

        return array_keys($out);
    }

    private function line(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strip_tags($this->noControl($s))));
    }

    /** Escapes text for XML. Control characters are not allowed in XML 1.0, so they go. */
    private function xml(string $s): string
    {
        return htmlspecialchars($this->noControl($s), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Escapes a URL that may start with ORIGIN, keeping the placeholder intact for serve(). */
    private function xmlUrl(string $url): string
    {
        if (strpos($url, self::ORIGIN) === 0) {
            return self::ORIGIN . $this->xml(substr($url, \strlen(self::ORIGIN)));
        }

        return $this->xml($url);
    }

    private function noControl(string $s): string
    {
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $s);
    }
}
