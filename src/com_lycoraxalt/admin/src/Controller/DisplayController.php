<?php

/**
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Lycorax\Component\Lycoraxalt\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Lycorax\Component\Lycoraxalt\Administrator\Model\DashboardModel;

/**
 * Main screen plus the three batch actions (scan, fix, undo), each answered in JSON.
 *
 * Every action: POST only, Joomla CSRF token, core.manage on this component.
 * Reading needs core.manage on Articles / Modules too (least privilege: a user who cannot open
 * the article manager does not see article titles or alt texts here either).
 * Writing also needs the edit right on each article or module (checked in the model).
 *
 * @since  1.0.0
 */
class DisplayController extends BaseController
{
    /** @var string */
    protected $default_view = 'dashboard';

    /**
     * @param  bool                 $cachable
     * @param  array<string,mixed>  $urlparams
     *
     * @return static
     */
    public function display($cachable = false, $urlparams = [])
    {
        $user = $this->app->getIdentity();

        if (!$user || !$user->authorise('core.manage', 'com_lycoraxalt')) {
            throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        return parent::display(false, $urlparams);
    }

    /** One scan batch. Input: source (article|module), after (last id). */
    public function scan(): void
    {
        $this->guard();
        $source  = $this->input->post->getCmd('source', 'article');
        $after   = $this->input->post->getUint('after', 0);
        $allowed = DashboardModel::readableSources($this->app->getIdentity());
        $this->respond(fn (DashboardModel $m) => $m->scanBatch($source, (int) $after, $this->batchSize(), $allowed));
    }

    /** One Fix all batch. */
    public function fix(): void
    {
        $this->guard();
        $user = $this->app->getIdentity();
        $this->respond(fn (DashboardModel $m) => $m->fixBatch($this->batchSize(), $user));
    }

    /** One Undo batch. first=1 lets images that failed before be tried again. */
    public function undo(): void
    {
        $this->guard();
        $user  = $this->app->getIdentity();
        $first = $this->input->post->getInt('first', 0) === 1;
        $this->respond(function (DashboardModel $m) use ($user, $first) {
            if ($first) {
                $m->resetUndoFailures();
            }

            return $m->undoBatch($this->batchSize(), $user);
        });
    }

    /** POST + CSRF token + permission, or a JSON error and stop. */
    private function guard(): void
    {
        $user = $this->app->getIdentity();
        $ok   = $this->input->getMethod() === 'POST'
            && $this->checkToken('post', false)
            && $user
            && $user->authorise('core.manage', 'com_lycoraxalt');

        if (!$ok) {
            $this->sendJson(new JsonResponse(null, Text::_('JERROR_ALERTNOAUTHOR'), true), 403);
        }
    }

    private function respond(callable $work): void
    {
        /** @var DashboardModel $model */
        $model = $this->getModel('Dashboard', 'Administrator', ['ignore_request' => true]);

        try {
            $this->sendJson(new JsonResponse($work($model)));
        } catch (\Throwable $e) {
            // Why a generic message: database errors can contain table names and paths.
            $this->sendJson(new JsonResponse(null, Text::_('COM_LYCORAXALT_ERROR_BATCH'), true), 500);
        }
    }

    private function sendJson(JsonResponse $response, int $status = 200): void
    {
        /** @var \Joomla\CMS\Application\AdministratorApplication $app */
        $app           = $this->app;
        $app->mimeType = 'application/json';

        if ($status !== 200) {
            $app->setHeader('status', (string) $status, true);
        }

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        // Why: the answer must never be read as HTML or script, nor kept by a browser or proxy cache.
        $app->setHeader('X-Content-Type-Options', 'nosniff', true);
        $app->setHeader('Cache-Control', 'no-store, private', true);
        $app->sendHeaders();
        echo $response;
        $app->close();
    }

    private function batchSize(): int
    {
        return max(1, min(100, (int) ComponentHelper::getParams('com_lycoraxalt')->get('batch_size', 20)));
    }
}
