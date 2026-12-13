<?php

/**
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\Database\DatabaseInterface;

/**
 * Package script: checks the minimum versions, turns the system plugin on at first install,
 * and clears the plugin's cached /llms.txt and sitemap copies on uninstall.
 *
 * @since  1.0.0
 */
class Pkg_LycoraxaltInstallerScript extends InstallerScript
{
    /** @var string */
    protected $minimumPhp = '8.1.0';

    /** @var string */
    protected $minimumJoomla = '4.4.0';

    /**
     * @param   string            $type    install|update|discover_install|uninstall
     * @param   InstallerAdapter  $parent  Installer adapter.
     *
     * @return  bool
     */
    public function postflight($type, $parent)
    {
        if ($type !== 'install' && $type !== 'discover_install') {
            return true;
        }

        $db      = Factory::getContainer()->get(DatabaseInterface::class);
        $type    = 'plugin';
        $folder  = 'system';
        $element = 'lycoraxalt';
        $query   = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 1')
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('folder') . ' = :folder')
            ->where($db->quoteName('element') . ' = :element')
            ->bind(':type', $type)
            ->bind(':folder', $folder)
            ->bind(':element', $element);
        $db->setQuery($query)->execute();

        return true;
    }

    /**
     * Removes the cached /llms.txt and image sitemap so nothing of the extension stays behind.
     *
     * @param   InstallerAdapter  $parent  Installer adapter.
     *
     * @return  bool
     */
    public function uninstall($parent)
    {
        foreach ([JPATH_SITE . '/cache', JPATH_ADMINISTRATOR . '/cache'] as $base) {
            try {
                Factory::getContainer()->get(CacheControllerFactoryInterface::class)
                    ->createCacheController('output', ['defaultgroup' => 'plg_system_lycoraxalt', 'cachebase' => $base])
                    ->clean();
            } catch (\Throwable $e) {
                // A cache that cannot be cleared expires by itself after 12 hours.
            }
        }

        return true;
    }
}
