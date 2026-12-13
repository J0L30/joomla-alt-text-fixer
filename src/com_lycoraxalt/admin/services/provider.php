<?php

/**
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Lycorax\Component\Lycoraxalt\Administrator\Extension\LycoraxaltComponent;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new MVCFactory('\\Lycorax\\Component\\Lycoraxalt'));
        $container->registerServiceProvider(new ComponentDispatcherFactory('\\Lycorax\\Component\\Lycoraxalt'));
        $container->set(
            ComponentInterface::class,
            function (Container $container) {
                $component = new LycoraxaltComponent($container->get(ComponentDispatcherFactoryInterface::class));
                $component->setMVCFactory($container->get(MVCFactoryInterface::class));

                return $component;
            }
        );
    }
};
