<?php

/**
 * @package    com_csextensionmanager
 * @copyright  Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license    GNU General Public License version 2 or later
 *
 * Queue (lock-out), changelog, confirm and activate-by-email modals. Filled in by media/js/admin.js.
 *
 * @var \Cybersalt\Component\Csextensionmanager\Administrator\View\Extensions\HtmlView $this
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
?>
<div class="modal fade csem-modal" id="csemQueueModal" tabindex="-1" aria-labelledby="csemQueueTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title h5" id="csemQueueTitle"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_JS_QUEUE_TITLE')); ?></h3>
            </div>
            <div class="modal-body">
                <p class="mb-2" data-csem-queue-status aria-live="polite"></p>
                <div class="progress mb-3" role="progressbar" aria-label="<?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_JS_QUEUE_TITLE')); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                    <div class="progress-bar" data-csem-queue-bar style="width: 0%"></div>
                </div>
                <ol class="list-group list-group-numbered" data-csem-queue-list></ol>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-csem-queue-reload disabled><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_JS_RELOAD')); ?></button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade csem-modal" id="csemChangelogModal" tabindex="-1" aria-labelledby="csemChangelogTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title h5" id="csemChangelogTitle"></h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo $this->escape(Text::_('JCLOSE')); ?>"></button>
            </div>
            <div class="modal-body" data-csem-changelog-body></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo $this->escape(Text::_('JCLOSE')); ?></button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade csem-modal" id="csemConfirmModal" tabindex="-1" aria-labelledby="csemConfirmTitle" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title h5" id="csemConfirmTitle"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_CONFIRM_TITLE')); ?></h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo $this->escape(Text::_('JCLOSE')); ?>"></button>
            </div>
            <div class="modal-body"><p class="mb-0" data-csem-confirm-text></p></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo $this->escape(Text::_('JCANCEL')); ?></button>
                <button type="button" class="btn btn-danger" data-csem-confirm-ok><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_CONFIRM_OK')); ?></button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade csem-modal" id="csemActivateModal" tabindex="-1" aria-labelledby="csemActivateTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" data-csem-activate-form>
            <div class="modal-header">
                <h3 class="modal-title h5" id="csemActivateTitle"></h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo $this->escape(Text::_('JCLOSE')); ?>"></button>
            </div>
            <div class="modal-body">
                <p data-csem-activate-intro></p>
                <div class="alert alert-warning small py-2" data-csem-activate-last hidden></div>
                <div data-csem-activate-fields>
                    <label for="csem-activate-email" class="form-label"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_ACTIVATE_EMAIL_LABEL')); ?></label>
                    <input type="email" class="form-control" id="csem-activate-email" data-csem-blur name="email" required maxlength="254" autocomplete="email" placeholder="you@example.com">
                    <p class="small text-body-secondary mt-2 mb-0"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_ACTIVATE_PRIVACY')); ?></p>
                </div>
                <div class="alert mb-0 mt-3" data-csem-activate-result role="status" aria-live="polite" hidden>
                    <p class="mb-0" data-csem-activate-message></p>
                </div>
                <?php // Filled in from the store's answer; plain https links only (admin.js checks). ?>
                <div class="d-flex flex-wrap gap-2 mt-3" data-csem-activate-links hidden>
                    <a class="btn btn-sm btn-primary" data-csem-activate-renew target="_blank" rel="noopener noreferrer" hidden><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_ACTIVATE_RENEW')); ?></a>
                    <a class="btn btn-sm btn-secondary" data-csem-activate-plans target="_blank" rel="noopener noreferrer" hidden><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_ACTIVATE_PLANS')); ?></a>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-csem-activate-close><?php echo $this->escape(Text::_('JCLOSE')); ?></button>
                <button type="submit" class="btn btn-warning" data-csem-activate-submit><span class="icon-key" aria-hidden="true"></span> <?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_BTN_ACTIVATE')); ?></button>
                <button type="button" class="btn btn-success" data-csem-activate-reload hidden><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_JS_RELOAD')); ?></button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade csem-modal" id="csemBusyModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center py-4">
                <div class="spinner-border mb-3" role="status" aria-hidden="true"></div>
                <p class="mb-0" data-csem-busy-text><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_JS_WORKING')); ?></p>
            </div>
        </div>
    </div>
</div>
