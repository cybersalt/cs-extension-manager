<?php

/**
 * @package    com_csextensionmanager
 * @copyright  Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csextensionmanager\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Version;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Support contact details and project links.
 *
 * Reads the configurable support_email / support_url / support_label options
 * so a reseller can swap the defaults without forking the code.
 *
 * @since  0.1.0
 */
final class SupportHelper
{
    public const DEFAULT_EMAIL = 'support@cybersalt.com';
    public const DEFAULT_URL   = 'https://www.cybersalt.com/services/support-request-form';
    public const REPO_URL      = 'https://github.com/cybersalt/cs-extension-manager';
    public const ISSUES_URL    = 'https://github.com/cybersalt/cs-extension-manager/issues';
    public const DOCS_URL      = 'https://docs.cybersalt.com/extensions/extension-manager';
    public const PLANS_URL     = 'https://www.cybersalt.com/membership-plans';
    public const LICENSES_URL  = 'https://www.cybersalt.com/extensions/my-licenses';
    // The Extensions Manager's own JED listing (18123), at its reviews.
    public const JED_URL       = 'https://extensions.joomla.org/extension/cs-extensions-manager/#reviews';

    /**
     * "Please contact Cybersalt support (support@... / https://...) for assistance."
     *
     * @return  string  Plain text (escape before echoing).
     *
     * @since   0.1.0
     */
    public static function getContactSentence(): string
    {
        $parts = array_values(array_filter([self::getEmail(), self::getUrl()], 'strlen'));

        if ($parts === []) {
            return Text::sprintf('COM_CSEXTENSIONMANAGER_SUPPORT_CONTACT_PLAIN', self::getLabel());
        }

        return Text::sprintf('COM_CSEXTENSIONMANAGER_SUPPORT_CONTACT_WITH_DETAILS', self::getLabel(), implode(' / ', $parts));
    }

    /**
     * @return  string
     *
     * @since   0.1.0
     */
    public static function getEmail(): string
    {
        return trim((string) ParamsHelper::get()->get('support_email', self::DEFAULT_EMAIL));
    }

    /**
     * Configured support URL (only http/https URLs are returned).
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function getUrl(): string
    {
        $url = trim((string) ParamsHelper::get()->get('support_url', self::DEFAULT_URL));

        return preg_match('#^https?://#i', $url) ? $url : '';
    }

    /**
     * @return  string
     *
     * @since   0.1.0
     */
    public static function getLabel(): string
    {
        $label = trim((string) ParamsHelper::get()->get('support_label', ''));

        return $label !== '' ? $label : Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_FALLBACK_LABEL');
    }

    /**
     * Whether support still goes to Cybersalt (the free-support note on the
     * Support screen describes Cybersalt's own support).
     *
     * @return  boolean
     *
     * @since   0.2.0
     */
    public static function isCybersalt(): bool
    {
        return strcasecmp(self::getEmail(), self::DEFAULT_EMAIL) === 0;
    }

    /**
     * The site details a support message carries, listed on the Support
     * screen so the sender sees exactly what goes. No IP addresses, emails,
     * download IDs or other secrets.
     *
     * @param   array<string, array<string, mixed>>  $items  Enriched catalog items (StateHelper::enrich()).
     *
     * @return  array<string, string>  Detail key => value.
     *
     * @since   0.2.0
     */
    public static function getSiteDetails(array $items): array
    {
        $installed = array_filter($items, static fn (array $i): bool => (bool) ($i['installed'] ?? false));
        $updates   = array_filter($installed, static fn (array $i): bool => ($i['status'] ?? '') === StateHelper::STATUS_UPDATE);
        $list      = array_map(
            static fn (array $i): string => (string) $i['title'] . ' ' . (string) $i['installed_version'],
            $installed
        );

        try {
            $issues = \count(HealthHelper::partition(HealthHelper::check($items))['visible']);
        } catch (\Throwable $e) {
            $issues = -1;
        }

        try {
            $account = AccountHelper::getState();
            $source  = (string) $account['source'];
            $status  = (string) $account['status'];
        } catch (\Throwable $e) {
            $source = '';
            $status = '';
        }

        return [
            'site'       => rtrim(Uri::root(), '/'),
            'version'    => StoreClient::ownVersion(),
            'joomla'     => (new Version())->getShortVersion(),
            'php'        => PHP_VERSION,
            'account'    => ($source !== '' ? $source : 'not activated') . ($status !== '' ? ' (' . $status . ')' : ''),
            'tasks'      => TaskHelper::isEnabled() ? 'on' : 'off',
            'installed'  => (string) \count($installed) . ($list !== [] ? ': ' . implode(', ', $list) : ''),
            'updates'    => (string) \count($updates),
            'issues'     => $issues < 0 ? 'unknown' : (string) $issues,
        ];
    }

    /**
     * The newest warnings and errors from the History, as text for a support
     * message (no details column: it can hold long installer output).
     *
     * @param   integer  $limit  How many rows.
     *
     * @return  string  Empty when there are none.
     *
     * @since   0.2.0
     */
    public static function recentProblems(int $limit = 10): string
    {
        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select($db->quoteName(['id', 'created', 'action', 'status', 'title', 'from_version', 'to_version', 'message']))
                ->from($db->quoteName('#__csextensionmanager_log'))
                ->whereIn($db->quoteName('status'), [LogHelper::STATUS_ERROR, LogHelper::STATUS_WARNING], ParameterType::STRING)
                ->order($db->quoteName('id') . ' DESC');
            $rows = $db->setQuery($query, 0, max(1, $limit))->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            return '';
        }

        $text = '';

        // Activation messages name an email address; the support details promise none.
        $noEmail = static fn (string $value): string => (string) preg_replace(DisplayHelper::EMAIL_PATTERN, '[email]', $value);

        foreach ($rows as $row) {
            $versions = trim((string) $row->from_version . ' -> ' . (string) $row->to_version, ' ->');
            $text    .= \sprintf(
                "#%d %s UTC [%s/%s] %s%s: %s\n",
                (int) $row->id,
                (string) $row->created,
                (string) $row->action,
                (string) $row->status,
                $noEmail((string) $row->title),
                $versions !== '' ? ' (' . $versions . ')' : '',
                $noEmail((string) $row->message)
            );
        }

        return $text;
    }

    /**
     * The site details as the plain-text block at the end of a support
     * message (English, for whoever answers it).
     *
     * @param   array<string, string>  $details  From getSiteDetails(), plus sender / reply_to.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    public static function detailsText(array $details): string
    {
        $labels = [
            'site'      => 'Site',
            'version'   => 'Extensions Manager',
            'joomla'    => 'Joomla version',
            'php'       => 'PHP version',
            'account'   => 'Activation',
            'tasks'     => 'Release emails task',
            'installed' => 'Cybersalt extensions installed',
            'updates'   => 'Updates waiting',
            'issues'    => 'Health Check issues',
            'sender'    => 'Submitted by',
            'reply_to'  => 'Reply to',
        ];
        $text   = "Site details\n------------\n";

        foreach ($details as $key => $value) {
            $text .= str_pad(($labels[$key] ?? $key) . ':', 32) . $value . "\n";
        }

        return $text;
    }
}
