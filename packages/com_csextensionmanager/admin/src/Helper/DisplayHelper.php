<?php

/**
 * @package    com_csextensionmanager
 * @copyright  Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csextensionmanager\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Document\Document;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/**
 * Small pieces of admin markup shared by the views. Every string is
 * escaped here; callers echo the result as-is.
 *
 * @since  0.1.0
 */
final class DisplayHelper
{
    /**
     * @param   string  $text  Text.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Something that looks like an email address, in text shown back to the admin.
     *
     * @since  0.2.0
     */
    public const EMAIL_PATTERN = '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/';

    /**
     * Options → Privacy, clamped: [blur on, show after (s), blur again after (s)].
     *
     * @return  array{0: bool, 1: int, 2: int}
     *
     * @since   0.2.0
     */
    public static function blurSettings(): array
    {
        $params = ParamsHelper::get();

        return [
            (int) $params->get('blur_email', 1) === 1,
            max(0, min(60, (int) $params->get('reveal_delay_seconds', 3))),
            max(0, min(300, (int) $params->get('reveal_hide_seconds', 8))),
        ];
    }

    /**
     * Escape text and blur every email address in it (Brain: timed blur on
     * email addresses). With the blur switched off in Options, only escapes.
     *
     * @param   string  $text  Plain text.
     *
     * @return  string  HTML.
     *
     * @since   0.2.0
     */
    public static function blurEmails(string $text): string
    {
        // The blur only hides on screen; someone who can't install doesn't get the address at all.
        if (!PermissionHelper::canInstall()) {
            $text = self::maskEmails($text);
        }

        if (!self::blurSettings()[0]) {
            return self::e($text);
        }

        $out  = '';
        $last = 0;

        if (preg_match_all(self::EMAIL_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as [$email, $offset]) {
                $out .= self::e(substr($text, $last, $offset - $last)) . self::blurSpan($email);
                $last = $offset + \strlen($email);
            }
        }

        return $out . self::e(substr($text, $last));
    }

    /**
     * Shorten every email address in a text to its first letter and domain
     * ("t…@example.com"), for people who may view the manager but not install.
     *
     * @param   string  $text  Plain text.
     *
     * @return  string  Plain text.
     *
     * @since   0.2.0
     */
    public static function maskEmails(string $text): string
    {
        return (string) preg_replace_callback(
            self::EMAIL_PATTERN,
            static fn (array $m): string => mb_substr($m[0], 0, 1) . '…' . substr($m[0], (int) strrpos($m[0], '@')),
            $text
        );
    }

    /**
     * One blurred value (media/js/blur.js does the hold-to-reveal).
     *
     * @param   string  $value  Plain text.
     *
     * @return  string  HTML.
     *
     * @since   0.2.0
     */
    public static function blurSpan(string $value): string
    {
        if (!self::blurSettings()[0]) {
            return self::e($value);
        }

        return '<span class="csem-blur" data-csem-blur tabindex="0" title="' . self::e(Text::_('COM_CSEXTENSIONMANAGER_BLUR_HINT')) . '">'
            . self::e($value) . '</span>';
    }

    /**
     * Load the blur script with its settings and strings. Every view that can
     * show an email calls this (scriptOptions() does it for the admin.js views).
     *
     * @param   Document  $document  The view's document.
     *
     * @return  void
     *
     * @since   0.2.0
     */
    public static function blurAssets(Document $document): void
    {
        [$on, $delay, $hide] = self::blurSettings();

        $document->getWebAssetManager()->useScript('com_csextensionmanager.blur');
        $document->addScriptOptions('com_csextensionmanager.blur', ['on' => $on, 'delay' => $delay, 'hide' => $hide]);
        Text::script('COM_CSEXTENSIONMANAGER_BLUR_COUNTDOWN');
        Text::script('COM_CSEXTENSIONMANAGER_BLUR_HINT');
    }

    /**
     * Status badge for a catalog item.
     *
     * @param   array<string, mixed>  $item  Enriched item.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function statusBadge(array $item): string
    {
        if (($item['security_severity'] ?? 0) > 0) {
            return self::securityBadge();
        }

        [$class, $key] = match ((string) $item['status']) {
            StateHelper::STATUS_UPDATE      => ['bg-success', 'COM_CSEXTENSIONMANAGER_STATE_UPDATE'],
            StateHelper::STATUS_BROKEN      => ['bg-danger', 'COM_CSEXTENSIONMANAGER_STATE_BROKEN'],
            StateHelper::STATUS_CURRENT     => ['bg-primary', 'COM_CSEXTENSIONMANAGER_STATE_CURRENT'],
            StateHelper::STATUS_AVAILABLE   => ['bg-secondary', 'COM_CSEXTENSIONMANAGER_STATE_AVAILABLE'],
            default                         => ['bg-secondary', 'COM_CSEXTENSIONMANAGER_STATE_UNAVAILABLE'],
        };

        return '<span class="badge ' . $class . '">' . self::e(Text::_($key)) . '</span>';
    }

    /**
     * "Security update" badge.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    public static function securityBadge(): string
    {
        return '<span class="badge bg-danger"><span class="icon-shield-alt" aria-hidden="true"></span> ' . self::e(Text::_('COM_CSEXTENSIONMANAGER_BADGE_SECURITY')) . '</span>';
    }

    /**
     * "Low", "Medium", "High" or "Critical".
     *
     * @param   array<string, mixed>  $item  Enriched item with a security update.
     *
     * @return  string  Plain text.
     *
     * @since   0.2.0
     */
    public static function severityLabel(array $item): string
    {
        return Text::_('COM_CSEXTENSIONMANAGER_SECURITY_LEVEL_' . max(1, min(4, (int) $item['security_severity'])));
    }

    /**
     * Button that installs every security update this site can take.
     *
     * @param   array<string, int>  $counts  StateHelper::counts().
     * @param   string              $class   Extra button classes.
     *
     * @return  string  Empty when there are none.
     *
     * @since   0.2.0
     */
    public static function securityButton(array $counts, string $class = ''): string
    {
        $n = (int) $counts['security_ready'];

        if ($n === 0) {
            return '';
        }

        return '<button type="button" class="btn btn-danger' . ($class !== '' ? ' ' . $class : '') . '" data-csem-update-security>'
            . '<span class="icon-shield-alt" aria-hidden="true"></span> '
            . self::e(Text::plural('COM_CSEXTENSIONMANAGER_BTN_SECURITY_ALL_N', $n)) . '</button>';
    }

    /**
     * Link to the developer of the extension a Pro MCP add-on works with:
     * that extension comes from them, not from Cybersalt.
     *
     * @param   array<string, mixed>  $item  Item.
     *
     * @return  string  Empty for anything else.
     *
     * @since   0.2.0
     */
    public static function vendorLink(array $item): string
    {
        $target = $item['target'] ?? null;

        if (($item['tier'] ?? 'free') !== 'pro' || !\is_array($target) || !self::hasVendor($target)) {
            return '';
        }

        return '<a class="small csem-vendor" href="' . self::e((string) $target['vendor_url']) . '" target="_blank" rel="noopener noreferrer"'
            . ' title="' . self::e(Text::sprintf('COM_CSEXTENSIONMANAGER_VENDOR_OPENS', (string) $target['vendor_name'])) . '">'
            . self::e(Text::sprintf('COM_CSEXTENSIONMANAGER_VENDOR_LINK', (string) $target['display_name'], (string) $target['vendor_name']))
            . '<span class="visually-hidden"> ' . self::e(Text::_('COM_CSEXTENSIONMANAGER_TEMPLATES_OPENS_NEW')) . '</span></a>';
    }

    /**
     * Is there another developer to link to for an add-on's target extension?
     *
     * @param   array<string, mixed>  $target  Item target.
     *
     * @return  boolean
     *
     * @since   0.2.0
     */
    public static function hasVendor(array $target): bool
    {
        return ($target['vendor_url'] ?? '') !== '' && ($target['vendor_name'] ?? '') !== '' && strcasecmp((string) $target['vendor_name'], 'Cybersalt') !== 0;
    }

    /**
     * "Rate us on the JED" for an installed extension that has a JED listing.
     *
     * @param   array<string, mixed>  $item  Enriched item.
     *
     * @return  string  Empty for anything else.
     *
     * @since   0.2.0
     */
    public static function jedLink(array $item): string
    {
        $url = (string) ($item['jed_url'] ?? '');

        if ($url === '' || empty($item['installed'])) {
            return '';
        }

        // Atum adds its own new-tab icon to target="_blank" links.
        return '<a class="small csem-jed" href="' . self::e($url) . '" target="_blank" rel="noopener noreferrer">'
            . self::e(Text::_('COM_CSEXTENSIONMANAGER_JED_RATE'))
            . '<span class="visually-hidden"> ' . self::e(Text::sprintf('COM_CSEXTENSIONMANAGER_JED_RATE_FOR', (string) $item['title'])) . '</span></a>';
    }

    /**
     * The one-off "Rate the Extensions Manager on the JED" note. Hidden until
     * the script has checked it wasn't closed in this browser.
     *
     * @return  string  HTML.
     *
     * @since   0.2.0
     */
    public static function rateCard(): string
    {
        return '<div class="alert alert-info d-flex flex-wrap align-items-center gap-2 csem-rate" data-csem-rate hidden>'
            . '<span class="icon-star" aria-hidden="true"></span>'
            . '<span class="flex-grow-1">' . self::e(Text::_('COM_CSEXTENSIONMANAGER_JED_RATE_EM')) . '</span>'
            // The link and the close button wrap together.
            . '<span class="d-flex align-items-center gap-2 ms-auto">'
            . '<a class="btn btn-sm btn-primary" href="' . self::e(SupportHelper::JED_URL) . '" target="_blank" rel="noopener noreferrer" data-csem-rate-close>'
            . self::e(Text::_('COM_CSEXTENSIONMANAGER_JED_RATE'))
            . '<span class="visually-hidden"> ' . self::e(Text::_('COM_CSEXTENSIONMANAGER_TEMPLATES_OPENS_NEW')) . '</span></a>'
            . '<button type="button" class="btn-close" data-csem-rate-close aria-label="' . self::e(Text::_('COM_CSEXTENSIONMANAGER_JED_RATE_HIDE')) . '"></button>'
            . '</span></div>';
    }

    /**
     * Free / Pro badge.
     *
     * @param   array<string, mixed>  $item  Item.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function tierBadge(array $item): string
    {
        return ($item['tier'] ?? 'free') === 'pro'
            ? '<span class="badge bg-warning text-dark">' . self::e(Text::_('COM_CSEXTENSIONMANAGER_TIER_PRO')) . '</span>'
            : '<span class="badge bg-success">' . self::e(Text::_('COM_CSEXTENSIONMANAGER_TIER_FREE')) . '</span>';
    }

    /**
     * "Package", "System plugin", "Component"...
     *
     * @param   array<string, mixed>  $item  Item or child row with type/folder.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function typeLabel(array $item): string
    {
        $type = (string) ($item['type'] ?? '');

        if ($type === 'plugin' && (string) ($item['folder'] ?? '') !== '') {
            return Text::sprintf('COM_CSEXTENSIONMANAGER_TYPE_PLUGIN_GROUP', ucfirst((string) $item['folder']));
        }

        $key = 'COM_CSEXTENSIONMANAGER_TYPE_' . strtoupper($type);

        return Text::_($key) !== $key ? Text::_($key) : ucfirst($type);
    }

    /**
     * Badge summarising the account / download ID.
     *
     * @param   string  $source  AccountHelper::SOURCE_*.
     * @param   string  $status  Verified state.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function accountBadge(string $source, string $status): string
    {
        if ($source === AccountHelper::SOURCE_NONE) {
            return '<span class="badge bg-secondary">' . self::e(Text::_('COM_CSEXTENSIONMANAGER_ACCOUNT_BADGE_NONE')) . '</span>';
        }

        [$class, $key] = match ($status) {
            'active'       => ['bg-success', 'COM_CSEXTENSIONMANAGER_ACCOUNT_STATE_ACTIVE'],
            'lapsed'       => ['bg-warning text-dark', 'COM_CSEXTENSIONMANAGER_ACCOUNT_STATE_LAPSED'],
            'not_a_member' => ['bg-info text-dark', 'COM_CSEXTENSIONMANAGER_ACCOUNT_STATE_NOT_A_MEMBER'],
            ''             => ['bg-secondary', 'COM_CSEXTENSIONMANAGER_ACCOUNT_STATE_UNCHECKED'],
            default        => ['bg-danger', 'COM_CSEXTENSIONMANAGER_ACCOUNT_STATE_PROBLEM'],
        };

        return '<span class="badge ' . $class . '">' . self::e(Text::_($key)) . '</span>';
    }

    /**
     * What the card's main button should do.
     *
     * @param   array<string, mixed>  $item        Enriched item.
     * @param   boolean               $canInstall  User may install.
     *
     * @return  array{kind: string, label: string}
     *
     * @since   0.1.0
     */
    public static function primaryAction(array $item, bool $canInstall): array
    {
        $status = (string) $item['status'];

        // Up to date or not, it gets nothing new until it's activated.
        if ($canInstall && self::needsActivation($item)) {
            return ['kind' => 'activate', 'label' => Text::_('COM_CSEXTENSIONMANAGER_BTN_ACTIVATE')];
        }

        if (\in_array($status, [StateHelper::STATUS_CURRENT, StateHelper::STATUS_UNAVAILABLE], true)) {
            return ['kind' => $status, 'label' => ''];
        }

        if (!$canInstall) {
            return ['kind' => 'none', 'label' => ''];
        }

        if ($status !== StateHelper::STATUS_BROKEN && !$item['compatible']) {
            return ['kind' => 'incompatible', 'label' => Text::_('COM_CSEXTENSIONMANAGER_BTN_INCOMPATIBLE')];
        }

        if (!$item['entitled']) {
            return ['kind' => 'get', 'label' => Text::_($item['installed'] ? 'COM_CSEXTENSIONMANAGER_BTN_RENEW' : 'COM_CSEXTENSIONMANAGER_BTN_GET')];
        }

        return match ($status) {
            StateHelper::STATUS_UPDATE => [
                'kind'  => 'update',
                'label' => Text::sprintf(($item['security_severity'] ?? 0) > 0 ? 'COM_CSEXTENSIONMANAGER_BTN_SECURITY_UPDATE_TO' : 'COM_CSEXTENSIONMANAGER_BTN_UPDATE_TO', $item['latest_version']),
            ],
            StateHelper::STATUS_BROKEN => ['kind' => 'repair', 'label' => Text::_('COM_CSEXTENSIONMANAGER_BTN_REPAIR')],
            default                    => ['kind' => 'install', 'label' => Text::_($item['requires_missing'] !== [] ? 'COM_CSEXTENSIONMANAGER_BTN_INSTALL_WITH_PARENT' : 'COM_CSEXTENSIONMANAGER_BTN_INSTALL')],
        };
    }

    /**
     * The card's main button.
     *
     * @param   array<string, mixed>               $item    Enriched item.
     * @param   array{kind: string, label: string}  $action  From primaryAction().
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function primaryButton(array $item, array $action): string
    {
        $key = self::e((string) $item['key']);

        if ($action['kind'] === 'activate') {
            return self::activateButton($item);
        }

        if ($action['kind'] === 'update' && ($item['security_severity'] ?? 0) > 0) {
            return '<button type="button" class="btn btn-sm btn-danger" data-csem-install="' . $key . '"><span class="icon-shield-alt" aria-hidden="true"></span> ' . self::e($action['label']) . '</button>';
        }

        return match ($action['kind']) {
            'update'  => '<button type="button" class="btn btn-sm btn-success" data-csem-install="' . $key . '"><span class="icon-upload" aria-hidden="true"></span> ' . self::e($action['label']) . '</button>',
            'install' => '<button type="button" class="btn btn-sm btn-primary" data-csem-install="' . $key . '"><span class="icon-download" aria-hidden="true"></span> ' . self::e($action['label']) . '</button>',
            'repair'  => '<button type="button" class="btn btn-sm btn-danger" data-csem-install="' . $key . '"><span class="icon-wrench" aria-hidden="true"></span> ' . self::e($action['label']) . '</button>',
            'get'     => '<a class="btn btn-sm csem-btn-get" href="' . self::e(self::getUrl($item)) . '" target="_blank" rel="noopener noreferrer">' . self::e($action['label']) . '</a>',
            'incompatible' => '<button type="button" class="btn btn-sm btn-secondary" disabled>' . self::e($action['label']) . '</button>',
            StateHelper::STATUS_CURRENT => '<span class="small text-success"><span class="icon-check" aria-hidden="true"></span> ' . self::e(Text::_('COM_CSEXTENSIONMANAGER_UP_TO_DATE')) . '</span>',
            StateHelper::STATUS_UNAVAILABLE => '<span class="small text-body-secondary">' . self::e(Text::_('COM_CSEXTENSIONMANAGER_NOT_PUBLISHED')) . '</span>',
            default   => '',
        };
    }

    /**
     * Is this an installed Pro extension with no download ID that works for it?
     *
     * @param   array<string, mixed>  $item  Enriched item.
     *
     * @return  boolean
     *
     * @since   0.2.0
     */
    public static function needsActivation(array $item): bool
    {
        $link = $item['link'] ?? null;

        return !empty($item['installed']) && ($item['tier'] ?? 'free') === 'pro' && \is_array($link)
            && \in_array($link['state'], [ProLinkHelper::STATE_UNLINKED, ProLinkHelper::STATE_DENIED], true);
    }

    /**
     * "Activate": opens the activate-by-email box (media/js/admin.js). Carries
     * the store's last answer, so the box can offer Renew / See plans at once.
     *
     * @param   array<string, mixed>  $item   Enriched item.
     * @param   string                $class  Button classes.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    public static function activateButton(array $item, string $class = 'btn btn-sm btn-warning'): string
    {
        $link   = \is_array($item['link'] ?? null) ? $item['link'] : [];
        $denied = ($link['state'] ?? '') === ProLinkHelper::STATE_DENIED;

        // MCP for J add-ons: MCP for J's own activation keeps their update sites.
        if (!ProLinkHelper::activatesHere($item)) {
            return '<a class="' . self::e($class) . '" href="' . self::e(Route::_('index.php?option=com_csmcpforj&view=dashboard', false)) . '"'
                . ' title="' . self::e(Text::_('COM_CSEXTENSIONMANAGER_ACTIVATE_IN_MCPFORJ_DESC')) . '">'
                . '<span class="icon-key" aria-hidden="true"></span> ' . self::e(Text::_('COM_CSEXTENSIONMANAGER_ACTIVATE_IN_MCPFORJ'))
                . '<span class="visually-hidden"> ' . self::e((string) $item['title']) . '</span></a>';
        }

        return '<button type="button" class="' . self::e($class) . '" data-csem-activate="' . self::e((string) $item['key']) . '"'
            . ' data-title="' . self::e((string) $item['title']) . '"'
            . ($denied ? ' data-message="' . self::e((string) $link['message']) . '"' : '')
            . ($denied ? ' data-renew="' . self::e((string) $link['renewal_url']) . '"' : '')
            . ($denied ? ' data-plans="' . self::e((string) $link['signup_url'] !== '' ? (string) $link['signup_url'] : SupportHelper::PLANS_URL) . '"' : '')
            . '><span class="icon-key" aria-hidden="true"></span> ' . self::e(Text::_('COM_CSEXTENSIONMANAGER_BTN_ACTIVATE'))
            . '<span class="visually-hidden"> ' . self::e((string) $item['title']) . '</span></button>';
    }

    /**
     * The one-line note under an extension that isn't activated here.
     *
     * @param   array<string, mixed>  $item  Enriched item.
     *
     * @return  array{0: string, 1: string}|null  [text class, plain text]
     *
     * @since   0.2.0
     */
    public static function activationNote(array $item): ?array
    {
        if (!self::needsActivation($item)) {
            return null;
        }

        if ($item['link']['state'] === ProLinkHelper::STATE_DENIED) {
            return ['text-warning-emphasis', Text::sprintf('COM_CSEXTENSIONMANAGER_ACTIVATION_DENIED_NOTE', $item['link']['message'] !== '' ? $item['link']['message'] : Text::_('COM_CSEXTENSIONMANAGER_ACCOUNT_STATE_PROBLEM_DESC'))];
        }

        return ['text-danger', Text::_('COM_CSEXTENSIONMANAGER_NOT_ACTIVATED')];
    }

    /**
     * The documentation button: a book icon that opens the extension's
     * documentation page in a new tab. Empty when there's no page to open.
     *
     * Plain btn-secondary, not an outline button, so it reads the same in
     * Atum's light and dark modes. The accessible name carries the extension
     * and says it opens a new tab.
     *
     * @param   array<string, mixed>  $item  Item.
     *
     * @return  string  HTML.
     *
     * @since   0.1.1
     */
    public static function docsButton(array $item): string
    {
        $url = (string) ($item['docs_url'] ?? '');

        if ($url === '') {
            return '';
        }

        $label = self::e(Text::sprintf('COM_CSEXTENSIONMANAGER_DOCS_FOR', (string) $item['title']));

        return '<a class="btn btn-sm btn-secondary csem-btn-docs" href="' . self::e($url) . '" target="_blank" rel="noopener noreferrer"'
            . ' title="' . $label . '" aria-label="' . $label . '"><span class="icon-book" aria-hidden="true"></span></a>';
    }

    /**
     * Where "Get it" / "Renew" goes.
     *
     * @param   array<string, mixed>  $item  Item.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    private static function getUrl(array $item): string
    {
        $account = AccountHelper::getState();

        if ($item['installed'] && $account['renewal_url'] !== '') {
            return $account['renewal_url'];
        }

        if ((string) ($item['info_url'] ?? '') !== '') {
            return (string) $item['info_url'];
        }

        return (string) ($item['product_url'] ?? '') !== '' ? (string) $item['product_url'] : SupportHelper::PLANS_URL;
    }

    /**
     * "Checked 12 minutes ago from cybersalt.com (update feeds)".
     *
     * @param   array<string, mixed>  $catalog  CatalogHelper::get() result.
     *
     * @return  string  Plain text.
     *
     * @since   0.1.0
     */
    public static function catalogLine(array $catalog): string
    {
        $host   = (string) parse_url(StoreClient::storeRoot(), PHP_URL_HOST);
        $source = Text::_('COM_CSEXTENSIONMANAGER_SOURCE_' . strtoupper((string) $catalog['source']));

        if ((int) $catalog['fetched'] <= 0) {
            return Text::sprintf('COM_CSEXTENSIONMANAGER_CATALOG_NEVER', $host);
        }

        $when = HTMLHelper::_('date.relative', gmdate('Y-m-d H:i:s', (int) $catalog['fetched']));

        return Text::sprintf('COM_CSEXTENSIONMANAGER_CATALOG_LINE', $when, $host, $source);
    }

    /**
     * Data and strings for media/js/admin.js.
     *
     * @param   Document                             $document    Document.
     * @param   array<string, array<string, mixed>>  $items       Enriched items.
     * @param   boolean                              $canInstall  User may install.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public static function scriptOptions(Document $document, array $items, bool $canInstall): void
    {
        self::blurAssets($document);

        $slim = [];

        foreach ($items as $key => $item) {
            $slim[$key] = [
                'title'     => (string) $item['title'],
                'group'     => (string) $item['group'],
                'status'    => (string) $item['status'],
                'installed' => (bool) $item['installed'],
                'installedVersion' => (string) $item['installed_version'],
                'latest'    => (string) $item['latest_version'],
                'requires'  => array_values((array) $item['requires_missing']),
                'self'      => !empty($item['self']),
                'entitled'  => (bool) $item['entitled'],
                'compatible' => (bool) $item['compatible'],
                'security'  => (int) $item['security_severity'],
            ];
        }

        $base = 'index.php?option=com_csextensionmanager&task=';

        $document->addScriptOptions('com_csextensionmanager', [
            'token'      => Session::getFormToken(),
            'canInstall' => $canInstall,
            'urls'       => [
                'install'   => Route::_($base . 'extensions.install', false),
                'uninstall' => Route::_($base . 'extensions.uninstall', false),
                'toggle'    => Route::_($base . 'extensions.toggle', false),
                'changelog' => Route::_($base . 'extensions.changelog', false),
                'activate'  => Route::_($base . 'extensions.activate', false),
            ],
            // Prefills the Activate box; only for those who may activate.
            'activateEmail' => $canInstall ? ProLinkHelper::suggestedEmail() : '',
            'plansUrl'   => SupportHelper::PLANS_URL,
            'items'      => $slim,
        ]);

        foreach (
            [
            'COM_CSEXTENSIONMANAGER_JS_QUEUE_TITLE',
            'COM_CSEXTENSIONMANAGER_JS_QUEUE_RUNNING',
            'COM_CSEXTENSIONMANAGER_JS_QUEUE_DONE',
            'COM_CSEXTENSIONMANAGER_JS_QUEUE_DONE_ERRORS',
            'COM_CSEXTENSIONMANAGER_JS_WAITING',
            'COM_CSEXTENSIONMANAGER_JS_WORKING',
            'COM_CSEXTENSIONMANAGER_JS_INSTALLING',
            'COM_CSEXTENSIONMANAGER_JS_UNINSTALLING',
            'COM_CSEXTENSIONMANAGER_JS_DEPENDENCY',
            'COM_CSEXTENSIONMANAGER_JS_NETWORK_ERROR',
            'COM_CSEXTENSIONMANAGER_JS_SELF_RELOAD',
            'COM_CSEXTENSIONMANAGER_JS_CONFIRM_UNINSTALL',
            'COM_CSEXTENSIONMANAGER_JS_CONFIRM_UNINSTALL_DEPENDANTS',
            'COM_CSEXTENSIONMANAGER_JS_CONFIRM_VERSION',
            'COM_CSEXTENSIONMANAGER_JS_CHANGELOG_TITLE',
            'COM_CSEXTENSIONMANAGER_JS_CHANGELOG_EMPTY',
            'COM_CSEXTENSIONMANAGER_JS_NEW_SINCE',
            'COM_CSEXTENSIONMANAGER_JS_INSTALLED_HERE',
            'COM_CSEXTENSIONMANAGER_JS_INSTALL_THIS',
            'COM_CSEXTENSIONMANAGER_JS_LOADING',
            'COM_CSEXTENSIONMANAGER_JS_SELECTED',
            'COM_CSEXTENSIONMANAGER_JS_NOTHING_TO_UPDATE',
            'COM_CSEXTENSIONMANAGER_JS_TOGGLE_FAILED',
            'COM_CSEXTENSIONMANAGER_REINSTALL_SELECTED',
            'COM_CSEXTENSIONMANAGER_UNINSTALL_SELECTED',
            'COM_CSEXTENSIONMANAGER_JS_CONFIRM_REINSTALL_MANY',
            'COM_CSEXTENSIONMANAGER_JS_CONFIRM_UNINSTALL_MANY',
            'COM_CSEXTENSIONMANAGER_JS_NOW_ENABLED',
            'COM_CSEXTENSIONMANAGER_JS_NOW_DISABLED',
            'COM_CSEXTENSIONMANAGER_TIP_ENABLE',
            'COM_CSEXTENSIONMANAGER_TIP_DISABLE',
            'COM_CSEXTENSIONMANAGER_BTN_ENABLE',
            'COM_CSEXTENSIONMANAGER_BTN_DISABLE',
            'COM_CSEXTENSIONMANAGER_ACTIVATE_TITLE',
            'COM_CSEXTENSIONMANAGER_ACTIVATE_INTRO',
            'COM_CSEXTENSIONMANAGER_ACTIVATE_LAST',
            'COM_CSEXTENSIONMANAGER_JS_ACTIVATING',
            'JCLOSE',
            'JCANCEL',
            ] as $string
        ) {
            Text::script($string);
        }
    }

    /**
     * Badge colour for the health count in the section bar.
     *
     * @param   string  $tone  ExtensionsModel::getIssueSummary() tone.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function healthBadgeClass(string $tone): string
    {
        return $tone === 'danger' ? 'bg-danger' : 'bg-warning text-dark';
    }

    /**
     * Badge colours for the section bar: red on Extensions while a security
     * update is waiting.
     *
     * @param   array<string, int>  $counts  StateHelper::counts().
     * @param   string              $tone    ExtensionsModel::getIssueSummary() tone.
     *
     * @return  array<string, string>
     *
     * @since   0.2.0
     */
    public static function navBadgeClasses(array $counts, string $tone): array
    {
        $classes = ['health' => self::healthBadgeClass($tone)];

        if ($counts['security'] > 0) {
            $classes['extensions'] = 'bg-danger';
        }

        return $classes;
    }

    /**
     * The section bar at the top of every view: Dashboard, Extensions,
     * Templates, Health Check, History.
     *
     * @param   string                 $active        View name.
     * @param   array<string, int>     $badges        View name => count to show (0 hides it).
     * @param   array<string, string>  $badgeClasses  View name => badge colour class, replacing the default.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function navBar(string $active, array $badges = [], array $badgeClasses = []): string
    {
        $links = [
            'dashboard'  => ['icon-home', 'COM_CSEXTENSIONMANAGER_SUBMENU_DASHBOARD', 'bg-secondary'],
            'extensions' => ['icon-puzzle-piece', 'COM_CSEXTENSIONMANAGER_SUBMENU_EXTENSIONS', 'bg-success'],
            'templates'  => ['icon-paint-brush', 'COM_CSEXTENSIONMANAGER_SUBMENU_TEMPLATES', 'bg-secondary'],
            'health'     => ['icon-heart', 'COM_CSEXTENSIONMANAGER_SUBMENU_HEALTH', 'bg-danger'],
            'logs'       => ['icon-list', 'COM_CSEXTENSIONMANAGER_SUBMENU_LOGS', 'bg-secondary'],
            'support'    => ['icon-support', 'COM_CSEXTENSIONMANAGER_SUBMENU_SUPPORT', 'bg-secondary'],
        ];

        $html = '<nav class="csem-nav mb-3" aria-label="' . self::e(Text::_('COM_CSEXTENSIONMANAGER_NAV_LABEL')) . '"><ul class="nav nav-pills">';

        foreach ($links as $view => [$icon, $label, $badgeClass]) {
            $isActive = $view === $active;
            $count    = (int) ($badges[$view] ?? 0);
            $badgeClass = $badgeClasses[$view] ?? $badgeClass;

            $html .= '<li class="nav-item"><a class="nav-link' . ($isActive ? ' active' : '') . '"'
                . ($isActive ? ' aria-current="page"' : '')
                . ' href="' . self::e(Route::_('index.php?option=com_csextensionmanager&view=' . $view, false)) . '">'
                . '<span class="' . $icon . '" aria-hidden="true"></span> ' . self::e(Text::_($label))
                . ($count > 0 ? ' <span class="badge rounded-pill ' . $badgeClass . '">' . $count . '</span>' : '')
                . '</a></li>';
        }

        return $html . '</ul></nav>';
    }

    /**
     * The "Need a hand?" panel at the foot of every view (built-in support rule).
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function supportPanel(): string
    {
        $sentence = self::e(SupportHelper::getContactSentence());
        $title    = self::e(Text::_('COM_CSEXTENSIONMANAGER_SUPPORT_TITLE'));
        $links    = [];

        foreach (
            [
            [Route::_('index.php?option=com_csextensionmanager&view=support', false), 'COM_CSEXTENSIONMANAGER_SUPPORT_SEND_MESSAGE'],
            [SupportHelper::DOCS_URL, 'COM_CSEXTENSIONMANAGER_SUPPORT_DOCS'],
            [SupportHelper::ISSUES_URL, 'COM_CSEXTENSIONMANAGER_SUPPORT_REPORT_BUG'],
            [SupportHelper::getUrl(), 'COM_CSEXTENSIONMANAGER_SUPPORT_GET_HELP'],
            ] as [$url, $label]
        ) {
            if ($url === '') {
                continue;
            }

            // Off-site links open in a new tab; the Support screen is ours.
            $offSite = preg_match('#^https?://#i', $url) === 1;
            $links[] = '<a href="' . self::e($url) . '"' . ($offSite ? ' target="_blank" rel="noopener noreferrer"' : '') . '>'
                . self::e(Text::_($label)) . '</a>';
        }

        $version = self::e(Text::sprintf('COM_CSEXTENSIONMANAGER_VERSION_LINE', StoreClient::ownVersion()));

        return '<div class="card csem-support mt-4"><div class="card-body small">'
            . '<h2 class="h6">' . $title . '</h2>'
            . '<p class="mb-1">' . $sentence . '</p>'
            . '<p class="mb-0">' . implode(' &middot; ', $links) . ' &middot; <span class="text-body-secondary">' . $version . '</span></p>'
            . '</div></div>';
    }
}
