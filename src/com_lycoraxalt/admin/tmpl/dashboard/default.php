<?php

/**
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/** @var \Lycorax\Component\Lycoraxalt\Administrator\View\Dashboard\HtmlView $this */

$s       = $this->summary;
$scanned = (int) $s['scanned'];

$editLink = static function (object $row): string {
    $url = $row->source === 'module'
        ? 'index.php?option=com_modules&task=module.edit&id=' . (int) $row->item_id
        : 'index.php?option=com_content&task=article.edit&id=' . (int) $row->item_id;

    return Route::_($url);
};

$label = static function (string $code): string {
    return Text::_('COM_LYCORAXALT_ISSUE_' . strtoupper(preg_replace('/[^a-z_]/', '', $code)));
};

$where = static function (object $row): string {
    return Text::_('COM_LYCORAXALT_FIELD_' . strtoupper(preg_replace('/[^a-z_]/', '', (string) $row->field)));
};

$altText = static function (object $row): string {
    return (int) $row->has_alt === 1 ? (string) $row->current_alt : Text::_('COM_LYCORAXALT_NO_ALT');
};
?>
<div id="lcxalt" class="lcxalt">
    <section class="card mb-3" aria-labelledby="lcxalt-simple-h">
        <div class="card-body">
            <h2 id="lcxalt-simple-h" class="h3"><?php echo Text::_('COM_LYCORAXALT_SIMPLE_TITLE'); ?></h2>
            <p class="lcxalt-score">
                <?php if ($s['score'] === null) : ?>
                    <?php echo Text::_('COM_LYCORAXALT_START_WITH_SCAN'); ?>
                <?php else : ?>
                    <?php echo Text::sprintf(
                        'COM_LYCORAXALT_SCORE',
                        '<strong>' . (int) $s['score'] . '</strong>',
                        (int) ($scanned - $s['with_issue']),
                        $scanned
                    ); ?>
                <?php endif; ?>
            </p>

            <div class="lcxalt-steps">
                <div class="lcxalt-step">
                    <span class="lcxalt-step-n" aria-hidden="true">1</span>
                    <button type="button" class="btn btn-primary btn-lg" id="lcxalt-scan"><?php echo Text::_('COM_LYCORAXALT_SCAN'); ?></button>
                    <p class="small"><?php echo Text::_('COM_LYCORAXALT_SCAN_DESC'); ?></p>
                </div>
                <div class="lcxalt-step">
                    <span class="lcxalt-step-n" aria-hidden="true">2</span>
                    <button type="button" class="btn btn-success btn-lg" id="lcxalt-fix" data-count="<?php echo (int) $s['fixable']; ?>" <?php echo $s['fixable'] ? '' : 'disabled'; ?>>
                        <?php echo Text::_('COM_LYCORAXALT_FIX_ALL'); ?>
                    </button>
                    <p class="small">
                        <?php echo $scanned
                            ? Text::sprintf('COM_LYCORAXALT_FIX_ALL_DESC', (int) $s['fixable'])
                            : Text::_('COM_LYCORAXALT_AFTER_SCAN'); ?>
                    </p>
                </div>
                <div class="lcxalt-step">
                    <span class="lcxalt-step-n" aria-hidden="true">3</span>
                    <button type="button" class="btn btn-secondary btn-lg" id="lcxalt-undo" data-count="<?php echo (int) $s['undo']; ?>" <?php echo $s['undo'] ? '' : 'disabled'; ?>>
                        <?php echo Text::_('COM_LYCORAXALT_UNDO'); ?>
                    </button>
                    <p class="small"><?php echo Text::sprintf('COM_LYCORAXALT_UNDO_DESC', (int) $s['undo']); ?></p>
                </div>
            </div>
            <progress id="lcxalt-progress" class="w-100" hidden></progress>
            <p id="lcxalt-status" class="lcxalt-status" role="status" aria-live="polite"></p>
            <?php if ($s['last_scan']) : ?>
                <p class="small text-muted"><?php echo Text::sprintf('COM_LYCORAXALT_LAST_SCAN', $this->escape(HTMLHelper::_('date', $s['last_scan'], Text::_('DATE_FORMAT_LC2')))); ?></p>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($s['issues'] || $s['camera']) : ?>
        <section class="card mb-3" aria-labelledby="lcxalt-found-h">
            <div class="card-body">
                <h2 id="lcxalt-found-h" class="h4"><?php echo Text::_('COM_LYCORAXALT_FOUND'); ?></h2>
                <ul>
                    <?php foreach ($s['issues'] as $code => $count) : ?>
                        <li><?php echo $this->escape($label((string) $code)); ?>: <?php echo (int) $count; ?></li>
                    <?php endforeach; ?>
                    <?php if ($s['camera']) : ?>
                        <li><?php echo Text::_('COM_LYCORAXALT_ISSUE_CAMERA_FILENAME'); ?>: <?php echo (int) $s['camera']; ?> <span class="text-muted"><?php echo Text::_('COM_LYCORAXALT_FILE_HINT'); ?></span></li>
                    <?php endif; ?>
                </ul>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($this->preview) : ?>
        <section class="card mb-3" aria-labelledby="lcxalt-preview-h">
            <div class="card-body">
                <h2 id="lcxalt-preview-h" class="h4"><?php echo Text::_('COM_LYCORAXALT_PREVIEW_TITLE'); ?></h2>
                <p><?php echo Text::sprintf('COM_LYCORAXALT_PREVIEW_DESC', (int) $s['fixable']); ?></p>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <caption class="visually-hidden"><?php echo Text::_('COM_LYCORAXALT_PREVIEW_TITLE'); ?></caption>
                        <thead>
                            <tr>
                                <th scope="col"><?php echo Text::_('COM_LYCORAXALT_COL_WHERE'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_LYCORAXALT_COL_IMAGE'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_LYCORAXALT_COL_NOW'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_LYCORAXALT_COL_AFTER'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_LYCORAXALT_COL_CONFIDENCE'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->preview as $row) : ?>
                                <tr>
                                    <td><a href="<?php echo $this->escape($editLink($row)); ?>"><?php echo $this->escape($row->item_title); ?></a><br><span class="small text-muted"><?php echo $this->escape($where($row)); ?></span></td>
                                    <td class="lcxalt-src"><code><?php echo $this->escape(basename((string) preg_replace('/[?#].*$/', '', $row->src))); ?></code></td>
                                    <td><?php echo $this->escape($altText($row)); ?></td>
                                    <td dir="auto" lang="<?php echo $this->escape($row->lang); ?>"><?php echo $this->escape($row->suggestion); ?></td>
                                    <td><?php echo $this->escape($label('conf_' . $row->confidence)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($this->manual) : ?>
        <section class="card mb-3" aria-labelledby="lcxalt-manual-h">
            <div class="card-body">
                <h2 id="lcxalt-manual-h" class="h4"><?php echo Text::_('COM_LYCORAXALT_MANUAL_TITLE'); ?></h2>
                <p><?php echo Text::_('COM_LYCORAXALT_MANUAL_DESC'); ?></p>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <caption class="visually-hidden"><?php echo Text::_('COM_LYCORAXALT_MANUAL_TITLE'); ?></caption>
                        <thead>
                            <tr>
                                <th scope="col"><?php echo Text::_('COM_LYCORAXALT_COL_WHERE'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_LYCORAXALT_COL_IMAGE'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_LYCORAXALT_COL_NOW'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_LYCORAXALT_COL_PROBLEMS'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->manual as $row) : ?>
                                <tr>
                                    <td><a href="<?php echo $this->escape($editLink($row)); ?>"><?php echo $this->escape($row->item_title); ?></a><br><span class="small text-muted"><?php echo $this->escape($where($row)); ?></span></td>
                                    <td class="lcxalt-src"><code><?php echo $this->escape(basename((string) preg_replace('/[?#].*$/', '', $row->src))); ?></code></td>
                                    <td dir="auto"><?php echo $this->escape($altText($row)); ?></td>
                                    <td><?php echo $this->escape(implode(', ', array_map($label, array_filter(explode(',', (string) $row->issues))))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <section class="card mb-3" aria-labelledby="lcxalt-seo-h">
        <div class="card-body">
            <h2 id="lcxalt-seo-h" class="h4"><?php echo Text::_('COM_LYCORAXALT_SEO_TITLE'); ?></h2>
            <?php if ($this->seoExtras) : ?>
                <p><?php echo Text::_('COM_LYCORAXALT_SEO_ON'); ?></p>
                <ul>
                    <li><code><?php echo $this->escape(Uri::root() . 'llms.txt'); ?></code></li>
                    <li><code><?php echo $this->escape(Uri::root() . 'lycoraxalt-image-sitemap.xml'); ?></code></li>
                </ul>
                <p class="small"><?php echo Text::_('COM_LYCORAXALT_SEO_NOTE'); ?></p>
            <?php else : ?>
                <p><?php echo Text::_('COM_LYCORAXALT_SEO_OFF'); ?></p>
            <?php endif; ?>
        </div>
    </section>

    <p class="small text-muted"><?php echo Text::_('COM_LYCORAXALT_CREDIT'); ?></p>
</div>
