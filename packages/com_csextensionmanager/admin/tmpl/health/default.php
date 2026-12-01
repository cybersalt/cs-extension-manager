<?php

/**
 * @package    com_csextensionmanager
 * @copyright  Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license    GNU General Public License version 2 or later
 *
 * @var \Cybersalt\Component\Csextensionmanager\Administrator\View\Health\HtmlView $this
 */

\defined('_JEXEC') or die;

use Cybersalt\Component\Csextensionmanager\Administrator\Helper\DisplayHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\HealthHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\StateHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\SupportHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$wa = $this->getDocument()->getWebAssetManager();
$wa->getRegistry()->addExtensionRegistryFile('com_csextensionmanager');
$wa->useStyle('com_csextensionmanager.admin')->useScript('com_csextensionmanager.admin');

HTMLHelper::_('bootstrap.modal');

// The Uninstall buttons use the same script and modals as the Extensions screen.
DisplayHelper::scriptOptions($this->getDocument(), $this->items, $this->canInstall);

$fixUrl    = Route::_('index.php?option=com_csextensionmanager&task=health.fix', false);
$fixAllUrl = Route::_('index.php?option=com_csextensionmanager&task=health.fixall', false);
$hideUrl   = Route::_('index.php?option=com_csextensionmanager&task=health.dismiss', false);
$unhideUrl = Route::_('index.php?option=com_csextensionmanager&task=health.undismiss', false);
$counts    = StateHelper::counts($this->items);
$needsInstall = ['reinstall', 'install_parent', 'enable_extension'];

$severityLabel = [
    HealthHelper::SEVERITY_DANGER  => ['bg-danger', 'COM_CSEXTENSIONMANAGER_SEVERITY_DANGER'],
    HealthHelper::SEVERITY_WARNING => ['bg-warning text-dark', 'COM_CSEXTENSIONMANAGER_SEVERITY_WARNING'],
    HealthHelper::SEVERITY_INFO    => ['bg-primary', 'COM_CSEXTENSIONMANAGER_SEVERITY_INFO'],
];
?>
<div class="csem csem-health" id="csem">
    <?php echo DisplayHelper::navBar('health'); ?>

    <div class="row g-2 mb-3">
        <div class="col-6 col-lg">
            <div class="card h-100"><div class="card-body text-center py-2">
                <div class="h3 mb-0"><?php echo (int) $this->installedCount; ?></div>
                <div class="small text-body-secondary"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_STAT_CHECKED')); ?></div>
            </div></div>
        </div>
        <?php foreach ($severityLabel as $severity => [$class, $label]) : ?>
            <div class="col-6 col-lg">
                <a class="card text-decoration-none h-100 csem-stat-card" href="#csem-sev-<?php echo $this->escape($severity); ?>">
                    <div class="card-body text-center py-2">
                        <div class="h3 mb-0 <?php echo $this->severityCounts[$severity] > 0 && $severity !== HealthHelper::SEVERITY_INFO ? 'text-' . $severity : ''; ?>"><?php echo (int) $this->severityCounts[$severity]; ?></div>
                        <div class="small text-body-secondary"><?php echo $this->escape(Text::_($label)); ?></div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($this->issues === []) : ?>
        <div class="alert alert-success">
            <span class="icon-check" aria-hidden="true"></span>
            <?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_HEALTH_ALL_GOOD')); ?>
        </div>
    <?php else : ?>
        <?php if ($this->canInstall && $counts['security_ready'] > 0) : ?>
            <div class="mb-3"><?php echo DisplayHelper::securityButton($counts); ?></div>
        <?php endif; ?>
        <?php if ($this->canFix && $this->safeFixCount > 0) : ?>
            <form method="post" action="<?php echo $this->escape($fixAllUrl); ?>" class="mb-3 csem-busy-form">
                <button type="submit" class="btn btn-success">
                    <span class="icon-wrench" aria-hidden="true"></span>
                    <?php echo $this->escape(Text::plural('COM_CSEXTENSIONMANAGER_HEALTH_FIXALL_N', $this->safeFixCount)); ?>
                </button>
                <span class="small text-body-secondary ms-2"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_HEALTH_FIXALL_DESC')); ?></span>
                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        <?php endif; ?>

        <?php $lastSeverity = ''; ?>
        <?php foreach ($this->issues as $issue) : ?>
            <?php $isSecurity = $issue['check'] === 'security_update'; ?>
            <?php $issueItem  = $this->items[$issue['item_key']] ?? null; ?>
            <?php if ($issue['severity'] !== $lastSeverity) : ?>
                <?php $lastSeverity = $issue['severity']; ?>
                <h2 class="h5 mt-3" id="csem-sev-<?php echo $this->escape($lastSeverity); ?>"><?php echo $this->escape(Text::_($severityLabel[$lastSeverity][1])); ?></h2>
            <?php endif; ?>
            <div class="card mb-2 csem-issue csem-issue-<?php echo $this->escape($issue['severity']); ?>">
                <div class="card-body py-2 d-flex flex-wrap align-items-center gap-3">
                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge <?php echo $severityLabel[$issue['severity']][0]; ?>"><?php echo $this->escape(Text::_($severityLabel[$issue['severity']][1] . '_ONE')); ?></span>
                            <?php echo $isSecurity ? DisplayHelper::securityBadge() : ''; ?>
                            <strong><?php echo $this->escape($issue['title']); ?></strong>
                        </div>
                        <p class="small mb-0 mt-1 text-break"><?php echo DisplayHelper::blurEmails((string) $issue['message']); ?></p>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                    <?php if (in_array($issue['check'], ['not_activated', 'activation_denied'], true) && $issueItem !== null) : ?>
                        <?php if ($this->canInstall) : ?>
                            <?php echo DisplayHelper::activateButton($issueItem); ?>
                        <?php endif; ?>
                        <?php if ($issue['check'] === 'activation_denied' && $issueItem['link']['renewal_url'] !== '') : ?>
                            <a class="btn btn-sm btn-primary" href="<?php echo $this->escape($issueItem['link']['renewal_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_ACTIVATE_RENEW')); ?></a>
                        <?php endif; ?>
                        <a class="btn btn-sm btn-secondary" href="<?php echo $this->escape($issueItem['link']['signup_url'] !== '' ? $issueItem['link']['signup_url'] : SupportHelper::PLANS_URL); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_ACTIVATE_PLANS')); ?></a>
                    <?php elseif ($issue['check'] === 'addon_available' && $issueItem !== null) : ?>
                        <?php echo DisplayHelper::primaryButton($issueItem, DisplayHelper::primaryAction($issueItem, $this->canInstall)); ?>
                        <?php echo DisplayHelper::docsButton($issueItem); ?>
                    <?php elseif ($isSecurity && $issueItem !== null) : ?>
                        <?php echo DisplayHelper::primaryButton($issueItem, DisplayHelper::primaryAction($issueItem, $this->canInstall)); ?>
                        <button type="button" class="btn btn-sm btn-secondary" data-csem-changelog="<?php echo $this->escape($issue['item_key']); ?>"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_BTN_WHATS_NEW')); ?><span class="visually-hidden"> <?php echo $this->escape($issue['title']); ?></span></button>
                    <?php elseif ($issue['fix'] !== '' && $this->canFix && (!in_array($issue['fix'], $needsInstall, true) || $this->canInstall)) : ?>
                        <form method="post" action="<?php echo $this->escape($fixUrl); ?>" class="csem-busy-form">
                            <input type="hidden" name="issue" value="<?php echo $this->escape($issue['id']); ?>">
                            <button type="submit" class="btn btn-sm <?php echo in_array($issue['fix'], $needsInstall, true) ? 'btn-primary' : 'btn-success'; ?>">
                                <?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_FIX_' . strtoupper($issue['fix']))); ?>
                            </button>
                            <?php echo HTMLHelper::_('form.token'); ?>
                        </form>
                    <?php elseif ($issue['check'] === 'addon_target_missing' && $this->canInstall) : ?>
                        <?php if ($issueItem !== null && is_array($issueItem['target']) && DisplayHelper::hasVendor($issueItem['target'])) : ?>
                            <a class="btn btn-sm btn-secondary" href="<?php echo $this->escape($issueItem['target']['vendor_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape(Text::sprintf('COM_CSEXTENSIONMANAGER_HEALTH_GET_TARGET', $issueItem['target']['display_name'])); ?></a>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-outline-danger" data-csem-uninstall="<?php echo $this->escape($issue['item_key']); ?>">
                            <?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_HEALTH_UNINSTALL')); ?>
                        </button>
                    <?php elseif ($issue['link'] !== '') : ?>
                        <a class="btn btn-sm btn-secondary" href="<?php echo $this->escape($issue['link']); ?>"<?php echo str_starts_with($issue['link'], 'http') ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
                            <?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_HEALTH_OPEN')); ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($this->canFix && HealthHelper::canDismiss($issue)) : ?>
                        <form method="post" action="<?php echo $this->escape($hideUrl); ?>">
                            <input type="hidden" name="issue" value="<?php echo $this->escape($issue['id']); ?>">
                            <button type="submit" class="btn btn-sm btn-outline-secondary" title="<?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_HEALTH_HIDE_TIP')); ?>">
                                <span class="icon-eye-slash" aria-hidden="true"></span>
                                <?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_HEALTH_HIDE')); ?>
                            </button>
                            <?php echo HTMLHelper::_('form.token'); ?>
                        </form>
                    <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($this->hidden !== []) : ?>
        <details class="card mt-3 csem-hidden-notes" id="csem-hidden">
            <summary class="card-header">
                <span class="icon-eye-slash" aria-hidden="true"></span>
                <?php echo $this->escape(Text::plural('COM_CSEXTENSIONMANAGER_HEALTH_HIDDEN_N', \count($this->hidden))); ?>
            </summary>
            <div class="card-body pb-0">
                <p class="small text-body-secondary mb-2"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_HEALTH_HIDDEN_DESC')); ?></p>
            </div>
            <ul class="list-group list-group-flush">
                <?php foreach ($this->hidden as $issue) : ?>
                    <li class="list-group-item d-flex flex-wrap align-items-center gap-3">
                        <div class="flex-grow-1 min-w-0">
                            <strong><?php echo $this->escape($issue['title']); ?></strong>
                            <p class="small mb-0 text-break"><?php echo DisplayHelper::blurEmails((string) $issue['message']); ?></p>
                        </div>
                        <?php if ($this->canFix) : ?>
                            <form method="post" action="<?php echo $this->escape($unhideUrl); ?>">
                                <input type="hidden" name="issue" value="<?php echo $this->escape($issue['id']); ?>">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">
                                    <span class="icon-eye" aria-hidden="true"></span>
                                    <?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_HEALTH_UNHIDE')); ?>
                                </button>
                                <?php echo HTMLHelper::_('form.token'); ?>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($this->canFix && \count($this->hidden) > 1) : ?>
                <div class="card-footer">
                    <form method="post" action="<?php echo $this->escape($unhideUrl); ?>">
                        <input type="hidden" name="all" value="1">
                        <button type="submit" class="btn btn-sm btn-secondary">
                            <span class="icon-eye" aria-hidden="true"></span>
                            <?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_HEALTH_UNHIDE_ALL')); ?>
                        </button>
                        <?php echo HTMLHelper::_('form.token'); ?>
                    </form>
                </div>
            <?php endif; ?>
        </details>
    <?php endif; ?>

    <p class="small text-body-secondary mt-3"><?php echo $this->escape(DisplayHelper::catalogLine($this->catalog)); ?></p>

    <?php echo DisplayHelper::supportPanel(); ?>
</div>

<?php include __DIR__ . '/../extensions/default_modals.php'; ?>
