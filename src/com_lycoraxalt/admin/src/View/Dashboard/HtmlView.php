<?php

/**
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lycorax\Component\Lycoraxalt\Administrator\View\Dashboard;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * The simple Scan / Fix all / Undo screen, with the dry-run preview under it.
 *
 * @since  1.0.0
 */
class HtmlView extends BaseHtmlView
{
    /** @var array<string,mixed> */
    public $summary = [];

    /** @var object[] */
    public $preview = [];

    /** @var object[] */
    public $manual = [];

    /** @var bool */
    public $seoExtras = false;

    public function display($tpl = null)
    {
        /** @var \Lycorax\Component\Lycoraxalt\Administrator\Model\DashboardModel $model */
        $model           = $this->getModel();
        /** @var \Joomla\CMS\Application\AdministratorApplication $app */
        $app             = Factory::getApplication();
        $user            = $app->getIdentity();
        $sources         = $model::readableSources($user);
        $this->summary   = $model->getSummary();
        $this->preview   = $model->getPreview(200, $sources);
        $this->manual    = $model->getManual(100, $sources);
        $this->seoExtras = (bool) ComponentHelper::getParams('com_lycoraxalt')->get('seo_extras', 1);

        ToolbarHelper::title(Text::_('COM_LYCORAXALT'), 'images');

        if ($user->authorise('core.admin', 'com_lycoraxalt') || $user->authorise('core.options', 'com_lycoraxalt')) {
            ToolbarHelper::preferences('com_lycoraxalt');
        }

        $doc = $app->getDocument();
        $wa  = $doc->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('com_lycoraxalt');
        $wa->useStyle('com_lycoraxalt.dashboard')->useScript('com_lycoraxalt.dashboard');

        $doc->addScriptOptions('com_lycoraxalt', [
            'url'   => Route::_('index.php?option=com_lycoraxalt&format=json', false),
            'token' => Session::getFormToken(),
        ]);

        foreach ([
            'COM_LYCORAXALT_JS_SCANNING', 'COM_LYCORAXALT_JS_SCAN_DONE', 'COM_LYCORAXALT_JS_FIXING',
            'COM_LYCORAXALT_JS_FIX_DONE', 'COM_LYCORAXALT_JS_UNDOING', 'COM_LYCORAXALT_JS_UNDO_DONE',
            'COM_LYCORAXALT_JS_CONFIRM_FIX', 'COM_LYCORAXALT_JS_CONFIRM_UNDO', 'COM_LYCORAXALT_ERROR_BATCH',
        ] as $key) {
            Text::script($key);
        }

        parent::display($tpl);
    }
}
