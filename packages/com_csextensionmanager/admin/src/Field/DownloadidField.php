<?php

/**
 * @package    com_csextensionmanager
 * @copyright  Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csextensionmanager\Administrator\Field;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csextensionmanager\Administrator\Helper\AccountHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\ParamsHelper;
use Joomla\CMS\Form\Field\PasswordField;
use Joomla\CMS\Language\Text;

/**
 * The Download ID box in Options, write-only: it is always shown empty, so
 * the page never carries a saved ID in its HTML. A typed ID is picked up and
 * stored outside the component params (AccountHelper::absorbParams()); an
 * empty box keeps the saved one. Removing it is the account card's
 * Deactivate button.
 *
 * @since  0.2.1
 */
final class DownloadidField extends PasswordField
{
    /**
     * @var    string
     * @since  0.2.1
     */
    protected $type = 'Downloadid';

    /**
     * @return  string
     *
     * @since   0.2.1
     */
    protected function getInput()
    {
        $tail = '';

        try {
            $tail = AccountHelper::savedManualTail();
        } catch (\Throwable $e) {
            // No note; the box still works.
        }

        $html = parent::getInput();

        // savedManualTail() has just tried to move the activation (and a pasted
        // ID) out of the params; if anything real is still there, a save here
        // would drop it.
        if (self::somethingLeft()) {
            $html .= '<div class="alert alert-warning small mt-2 mb-0">'
                . htmlspecialchars(Text::_('COM_CSEXTENSIONMANAGER_FIELD_ACCOUNT_NOT_MOVED'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</div>';
        }

        if ($tail !== '') {
            $html .= '<div class="form-text">'
                . htmlspecialchars(Text::sprintf('COM_CSEXTENSIONMANAGER_FIELD_DOWNLOAD_ID_SAVED', $tail), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</div>';
        }

        return $html;
    }

    /**
     * Is a filled activation value or pasted ID still waiting in the params?
     *
     * @return  boolean
     *
     * @since   0.2.1
     */
    private static function somethingLeft(): bool
    {
        try {
            $moved = AccountHelper::paramsToMove(ParamsHelper::get()->toArray());
        } catch (\Throwable $e) {
            return false;
        }

        foreach ($moved['values'] ?? [] as $value) {
            if ($value !== '' && $value !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return  array<string, mixed>
     *
     * @since   0.2.1
     */
    protected function getLayoutData()
    {
        $data          = parent::getLayoutData();
        $data['value'] = '';

        return $data;
    }
}
