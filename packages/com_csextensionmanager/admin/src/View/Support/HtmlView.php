<?php

/**
 * @package    com_csextensionmanager
 * @copyright  Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csextensionmanager\Administrator\View\Support;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csextensionmanager\Administrator\Controller\SupportController;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\CatalogHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\PermissionHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\StateHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\SupportHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * Support screen: a message form that goes to Options > Support, the site
 * details that go with it, and the free-support note.
 *
 * @since  0.2.0
 */
final class HtmlView extends BaseHtmlView
{
    /**
     * @var    array<string, string>
     * @since  0.2.0
     */
    public $details = [];

    /**
     * Form values kept after a refused or unsent message.
     *
     * @var    array<string, string>
     * @since  0.2.0
     */
    public $data = [];

    /**
     * Full text of a message the site couldn't send, for copying.
     *
     * @var    string
     * @since  0.2.0
     */
    public $unsent = '';

    /**
     * The History lines "attach" adds, shown before sending.
     *
     * @var    string
     * @since  0.2.0
     */
    public $problems = '';

    /**
     * @param   string|null  $tpl  Template.
     *
     * @return  void
     *
     * @since   0.2.0
     */
    public function display($tpl = null): void
    {
        PermissionHelper::requireView();

        $app  = Factory::getApplication();
        $user = $this->getCurrentUser();

        try {
            $this->details = SupportHelper::getSiteDetails(StateHelper::enrich(CatalogHelper::get()['items']));
        } catch (\Throwable $e) {
            $this->details = [];
        }

        $this->data   = array_map('strval', (array) $app->getUserState(SupportController::STATE . '.data', []))
            + ['type' => 'bug', 'subject' => '', 'message' => '', 'email' => (string) $user->email, 'attach' => '1'];
        $this->unsent   = (string) $app->getUserState(SupportController::STATE . '.unsent', '');
        $this->problems = SupportHelper::recentProblems(10);

        // Shown once; the form keeps its values until a message goes.
        $app->setUserState(SupportController::STATE . '.unsent', null);

        $this->addToolbar();
        $this->getDocument()->setTitle(Text::_('COM_CSEXTENSIONMANAGER_TITLE_SUPPORT'));

        parent::display($tpl);
    }

    /**
     * @return  void
     *
     * @since   0.2.0
     */
    private function addToolbar(): void
    {
        $toolbar = $this->getDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_CSEXTENSIONMANAGER_TITLE_SUPPORT'), 'support');

        if (PermissionHelper::canConfigure()) {
            $toolbar->preferences('com_csextensionmanager');
        }

        $toolbar->help('COM_CSEXTENSIONMANAGER_HELP', false, SupportHelper::DOCS_URL);
    }
}
