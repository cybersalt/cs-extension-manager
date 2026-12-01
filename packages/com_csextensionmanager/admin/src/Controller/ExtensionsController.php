<?php

/**
 * @package    com_csextensionmanager
 * @copyright  Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csextensionmanager\Administrator\Controller;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csextensionmanager\Administrator\Helper\AccountHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\CatalogHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\InstallHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\PermissionHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\ProLinkHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\StateHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\TaskHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\TemplatesHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

/**
 * Catalog actions. Install, uninstall, toggle and changelog answer JSON for
 * the browser-side queue; refresh is a normal redirect.
 *
 * @since  0.1.0
 */
final class ExtensionsController extends BaseController
{
    use JsonResponseTrait;

    /**
     * Install, update, reinstall or downgrade one item.
     * POST: key, version (optional).
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public function install(): void
    {
        $this->guardJson([PermissionHelper::class, 'requireInstall']);
        @set_time_limit(300);

        $item = $this->requestedItem();

        if ($item === null) {
            $this->sendJson(false, Text::_('COM_CSEXTENSIONMANAGER_UNKNOWN_ITEM'), [], 404);
        }

        if ($item['requires_missing'] !== []) {
            $parent = CatalogHelper::find((string) $item['requires_missing'][0]);
            $this->sendJson(false, Text::sprintf('COM_CSEXTENSIONMANAGER_INSTALL_NEEDS_PARENT', $item['title'], $parent['title'] ?? $item['requires_missing'][0]));
        }

        $version = trim($this->input->post->getString('version', ''));
        $result  = InstallHelper::install($item, $version);

        $this->sendJson($result['ok'], $result['message'], [
            'action'   => $result['action'],
            'from'     => $result['from'],
            'to'       => $result['to'],
            'messages' => $result['messages'],
            'self'     => !empty($item['self']),
        ]);
    }

    /**
     * "Activate <name> on this site" for an installed Pro extension that has
     * no download ID that works for it. POST: key, email. The email goes to
     * cybersalt.com only (StoreClient).
     *
     * @return  void
     *
     * @since   0.2.0
     */
    public function activate(): void
    {
        // Same right as installing: it decides what this site may download.
        $this->guardJson([PermissionHelper::class, 'requireInstall']);

        $item = $this->requestedItem();

        if ($item === null || !$item['installed'] || $item['in_package'] || $item['tier'] !== 'pro') {
            $this->sendJson(false, Text::_('COM_CSEXTENSIONMANAGER_UNKNOWN_ITEM'), [], 404);
        }

        if (!ProLinkHelper::activatesHere($item)) {
            $this->sendJson(false, Text::_('COM_CSEXTENSIONMANAGER_ACTIVATE_IN_MCPFORJ_DESC'));
        }

        // Never replace a link that works, or one the store couldn't be asked about.
        $state = \is_array($item['link']) ? $item['link']['state'] : '';

        if (\in_array($state, [ProLinkHelper::STATE_LINKED, ProLinkHelper::STATE_SYNC], true)) {
            $this->sendJson(false, Text::sprintf('COM_CSEXTENSIONMANAGER_ACTIVATE_ALREADY', $item['title']), ['linked' => true]);
        }

        if (!\in_array($state, [ProLinkHelper::STATE_UNLINKED, ProLinkHelper::STATE_DENIED], true)) {
            $this->sendJson(false, Text::_('COM_CSEXTENSIONMANAGER_ACTIVATE_TRY_LATER'));
        }

        $result = ProLinkHelper::activate($item, $this->input->post->getString('email', ''));

        $this->sendJson($result['ok'], $result['message'], [
            'linked'      => $result['linked'],
            'state'       => $result['state'],
            'renewal_url' => $result['renewal_url'],
            'signup_url'  => $result['signup_url'],
        ]);
    }

    /**
     * Uninstall one item. POST: key.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public function uninstall(): void
    {
        $this->guardJson([PermissionHelper::class, 'requireInstall']);

        $item = $this->requestedItem();

        if ($item === null) {
            $this->sendJson(false, Text::_('COM_CSEXTENSIONMANAGER_UNKNOWN_ITEM'), [], 404);
        }

        // Add-ons installed for this one would be left without their parent.
        if ($item['element'] === CatalogHelper::ADDON_PARENT_ELEMENT) {
            $dependants = [];

            foreach (StateHelper::enrich(CatalogHelper::get()['items']) as $other) {
                if ($other['installed'] && \in_array($item['key'], (array) $other['requires'], true)) {
                    $dependants[] = $other['title'];
                }
            }

            if ($dependants !== [] && !$this->input->post->getBool('force', false)) {
                $this->sendJson(false, Text::sprintf('COM_CSEXTENSIONMANAGER_UNINSTALL_HAS_DEPENDANTS', $item['title'], implode(', ', $dependants)), ['dependants' => $dependants, 'needs_confirm' => true]);
            }
        }

        $result = InstallHelper::uninstall($item);

        $this->sendJson($result['ok'], $result['message'], ['messages' => $result['messages']]);
    }

    /**
     * Enable or disable an item or a part of its package. POST: key, id, enabled.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public function toggle(): void
    {
        $this->guardJson([PermissionHelper::class, 'requireInstall']);

        $item = $this->requestedItem();

        if ($item === null || !$item['installed']) {
            $this->sendJson(false, Text::_('COM_CSEXTENSIONMANAGER_UNKNOWN_ITEM'), [], 404);
        }

        $result = InstallHelper::setEnabled($item, $this->input->post->getInt('id', 0), $this->input->post->getBool('enabled', false));

        $this->sendJson($result['ok'], $result['message']);
    }

    /**
     * Changelog for one item. POST: key.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public function changelog(): void
    {
        $this->guardJson([PermissionHelper::class, 'requireView']);

        $item = $this->requestedItem();

        if ($item === null) {
            $this->sendJson(false, Text::_('COM_CSEXTENSIONMANAGER_UNKNOWN_ITEM'), [], 404);
        }

        $versions = InstallHelper::changelog($item);

        if ($versions === null) {
            $this->sendJson(false, Text::_('COM_CSEXTENSIONMANAGER_CHANGELOG_UNAVAILABLE'));
        }

        $this->sendJson(true, '', [
            'title'     => $item['title'],
            'installed' => $item['installed_version'],
            'latest'    => $item['latest_version'],
            'versions'  => $versions,
            'can_install' => PermissionHelper::canInstall() && $item['entitled'],
        ]);
    }

    /**
     * Home Dashboard quickicon count. GET with token, answered in the shape
     * mod_quickicon's script expects ({data: {amount, name, sronly}}). Runs
     * after the dashboard has rendered, so a stale catalog can be refreshed
     * here without slowing the page down.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public function quickicon(): void
    {
        if (!$this->checkToken('get', false)) {
            $this->sendJson(false, Text::_('JINVALID_TOKEN_NOTICE'), [], 403);
        }

        try {
            PermissionHelper::requireView();
        } catch (\Throwable $e) {
            $this->sendJson(false, Text::_('JERROR_ALERTNOAUTHOR'), [], 403);
        }

        $this->app->getLanguage()->load('com_csextensionmanager', JPATH_ADMINISTRATOR);

        $counts = StateHelper::counts(StateHelper::enrich(CatalogHelper::get()['items']));
        $amount = $counts['update'] + $counts['broken'];

        $security = $counts['security'] > 0 ? ' ' . Text::plural('COM_CSEXTENSIONMANAGER_QUICKICON_SECURITY_N', $counts['security']) : '';

        $this->sendJson(true, '', [
            'amount' => $amount,
            'name'   => $amount > 0
                ? Text::plural('COM_CSEXTENSIONMANAGER_QUICKICON_UPDATES', $amount) . $security
                : Text::_('COM_CSEXTENSIONMANAGER_QUICKICON_UPTODATE'),
            'sronly' => Text::plural('COM_CSEXTENSIONMANAGER_QUICKICON_SRONLY', $amount) . $security,
        ]);
    }

    /**
     * "Email me about new releases": switch the scheduled check on. GET with
     * token, because it's offered as a link on the install card, which sits
     * inside Joomla's installer form.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public function enableemails(): void
    {
        $this->checkToken('get');
        PermissionHelper::requireConfigure();

        $user = $this->app->getIdentity();

        try {
            $who = TaskHelper::enableEmails($user !== null ? (string) $user->email : '');
            $this->setMessage(Text::sprintf('COM_CSEXTENSIONMANAGER_EMAILS_ENABLED', $who !== '' ? $who : Text::_('COM_CSEXTENSIONMANAGER_EMAILS_NOBODY')));
        } catch (\Throwable $e) {
            $this->setMessage(Text::sprintf('COM_CSEXTENSIONMANAGER_EMAILS_FAILED', $e->getMessage()), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_csextensionmanager&view=' . $this->returnView(), false));
    }

    /**
     * The view to go back to: `return` from the request when it's one of
     * the manager's list views, else the dashboard.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    private function returnView(): string
    {
        $view = $this->input->getCmd('return', '');

        return \in_array($view, ['extensions', 'templates'], true) ? $view : 'dashboard';
    }

    /**
     * Fetch the catalog again and re-check the download ID. GET with token.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public function refresh(): void
    {
        $this->checkToken('get');
        PermissionHelper::requireView();

        $catalog = CatalogHelper::get(true);
        TemplatesHelper::get(true);
        ProLinkHelper::clearCache();

        if (AccountHelper::getDlid() !== '') {
            AccountHelper::verify(true);
        }

        if ($catalog['errors'] !== []) {
            $this->setMessage(Text::sprintf('COM_CSEXTENSIONMANAGER_REFRESH_PARTIAL', implode('; ', \array_slice($catalog['errors'], 0, 3))), 'warning');
        } else {
            $this->setMessage(Text::plural('COM_CSEXTENSIONMANAGER_REFRESH_OK', \count($catalog['items'])));
        }

        $this->setRedirect(Route::_('index.php?option=com_csextensionmanager&view=' . $this->returnView(), false));
    }
}
