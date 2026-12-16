<?php

/**
 * @package    com_csextensionmanager
 * @copyright  Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license    GNU General Public License version 2 or later
 *
 * Support screen (Joomla Brain: Support screen with a message form).
 *
 * @var \Cybersalt\Component\Csextensionmanager\Administrator\View\Support\HtmlView $this
 */

\defined('_JEXEC') or die;

use Cybersalt\Component\Csextensionmanager\Administrator\Controller\SupportController;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\DisplayHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\SupportHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$wa = $this->getDocument()->getWebAssetManager();
$wa->getRegistry()->addExtensionRegistryFile('com_csextensionmanager');
$wa->useStyle('com_csextensionmanager.admin');
$wa->useScript('form.validate');

// The reply-to box shows the admin's email back: blurred like the others.
DisplayHelper::blurAssets($this->getDocument());
$blurOn = DisplayHelper::blurSettings()[0];

$supportEmail = SupportHelper::getEmail();
$supportUrl   = SupportHelper::getUrl();
?>
<div class="csem csem-support-screen" id="csem">
    <?php echo DisplayHelper::navBar('support'); ?>

    <div class="row">
        <div class="col-lg-8">

            <?php if ($this->unsent !== '') : ?>
                <div class="alert alert-warning">
                    <h2 class="alert-heading h5"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_UNSENT_HEADING')); ?></h2>
                    <p><?php echo $this->escape(Text::sprintf('COM_CSEXTENSIONMANAGER_SUPPORT_UNSENT_BODY', $supportEmail)); ?></p>
                    <label class="visually-hidden" for="csem-support-unsent"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_UNSENT_HEADING')); ?></label>
                    <textarea id="csem-support-unsent" class="form-control font-monospace small" rows="12" readonly><?php echo $this->escape($this->unsent); ?></textarea>
                </div>
            <?php endif; ?>

            <?php // The free-support note describes Cybersalt's own support. ?>
            <?php if (SupportHelper::isCybersalt()) : ?>
                <div class="alert alert-info">
                    <h2 class="alert-heading h5">
                        <span class="icon-lightbulb" aria-hidden="true"></span>
                        <?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_COMMUNITY_HEADING')); ?>
                    </h2>
                    <p class="mb-0"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_COMMUNITY_BODY')); ?></p>
                </div>
            <?php endif; ?>

            <div class="card mb-3">
                <div class="card-body">
                    <h2 class="card-title h4"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_FORM_HEADING')); ?></h2>
                    <p><?php echo $this->escape(Text::sprintf('COM_CSEXTENSIONMANAGER_SUPPORT_FORM_INTRO', $supportEmail)); ?></p>

                    <form action="<?php echo Route::_('index.php?option=com_csextensionmanager&task=support.submit'); ?>" method="post" class="form-validate">
                        <div class="mb-3">
                            <label for="support_type" class="form-label"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_FIELD_TYPE')); ?></label>
                            <select id="support_type" name="support_type" class="form-select" required>
                                <?php foreach (SupportController::TYPES as $type) : ?>
                                    <option value="<?php echo $type; ?>"<?php echo $this->data['type'] === $type ? ' selected' : ''; ?>>
                                        <?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_TYPE_' . strtoupper($type))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="support_subject" class="form-label"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_FIELD_SUBJECT')); ?></label>
                            <input type="text" id="support_subject" name="support_subject" class="form-control" required minlength="3" maxlength="200" value="<?php echo $this->escape($this->data['subject']); ?>">
                        </div>

                        <div class="mb-3">
                            <label for="support_message" class="form-label"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_FIELD_MESSAGE')); ?></label>
                            <textarea id="support_message" name="support_message" class="form-control" rows="8" required minlength="10" maxlength="5000" aria-describedby="support_message_hint"><?php echo $this->escape($this->data['message']); ?></textarea>
                            <div id="support_message_hint" class="form-text"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_FIELD_MESSAGE_HINT')); ?></div>
                        </div>

                        <div class="mb-3">
                            <label for="support_email" class="form-label"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_FIELD_EMAIL')); ?></label>
                            <input type="email" id="support_email" name="support_email" class="form-control"<?php echo $blurOn ? ' data-csem-blur' : ''; ?> required value="<?php echo $this->escape($this->data['email']); ?>" aria-describedby="support_email_hint">
                            <div id="support_email_hint" class="form-text"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_FIELD_EMAIL_HINT')); ?></div>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="support_attach" name="support_attach" value="1"<?php echo $this->data['attach'] === '1' ? ' checked' : ''; ?>>
                            <label class="form-check-label" for="support_attach"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_FIELD_ATTACH')); ?></label>
                            <?php if ($this->problems !== '') : ?>
                                <details class="small mt-1">
                                    <summary><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_ATTACH_PREVIEW')); ?></summary>
                                    <pre class="csem-support-attached mt-2 mb-0"><?php echo $this->escape($this->problems); ?></pre>
                                </details>
                            <?php endif; ?>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <span class="icon-envelope" aria-hidden="true"></span>
                            <?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_SEND')); ?>
                        </button>
                        <?php echo HTMLHelper::_('form.token'); ?>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-body">
                    <h2 class="card-title h5"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_DETAILS_HEADING')); ?></h2>
                    <p class="small text-body-secondary"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_DETAILS_INTRO')); ?></p>
                    <dl class="small mb-0">
                        <?php foreach ($this->details as $key => $value) : ?>
                            <dt><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_DETAIL_' . strtoupper($key))); ?></dt>
                            <dd class="text-break"><code><?php echo $this->escape($value); ?></code></dd>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-body">
                    <h2 class="card-title h5"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_LINKS_HEADING')); ?></h2>
                    <ul class="list-unstyled mb-0">
                        <?php if ($supportUrl !== '') : ?>
                            <li><a href="<?php echo $this->escape($supportUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_GET_HELP')); ?></a></li>
                        <?php endif; ?>
                        <li><a href="<?php echo $this->escape(SupportHelper::DOCS_URL); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_DOCS')); ?></a></li>
                        <li><a href="<?php echo $this->escape(SupportHelper::ISSUES_URL); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_REPORT_BUG')); ?></a></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
