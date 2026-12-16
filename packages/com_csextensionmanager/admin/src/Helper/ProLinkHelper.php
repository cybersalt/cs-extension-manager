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
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * Each Pro extension's own link to a cybersalt.com membership.
 *
 * Tim, 2026-11-25: "everything anchored around their email address". Free
 * extensions update without one. A Pro extension updates while a download ID
 * on its own update site belongs to a membership that includes it. Each
 * extension may carry a different one: its own "Link your account" screen,
 * MCP for J's activation, this manager's activation, or one made here with
 * "Activate on this site", which registers one store installation per
 * extension.
 *
 * Linked means the store's api.verifyaccess answer for that download ID is
 * `active` for the extension's own package, or lists the extension in
 * `entitled_elements` (the same group check api.download runs). The store
 * is asked once per download ID and the answer kept for a day. When it can't
 * be reached the state is `unknown`, and nothing is reported as a problem.
 *
 * @since  0.2.0
 */
final class ProLinkHelper
{
    /** A download ID on its update site works for it. */
    public const STATE_LINKED = 'linked';

    /** One that works is on this site, but not on its update site yet. */
    public const STATE_SYNC = 'sync';

    /** Registered for it, and the store said no (expired, not a member, over the limit…). */
    public const STATE_DENIED = 'denied';

    /** Nothing on this site works for it. */
    public const STATE_UNLINKED = 'unlinked';

    /** The store couldn't be asked: say nothing. */
    public const STATE_UNKNOWN = 'unknown';

    /**
     * #__csextensionmanager_cache row with the activations made here: store
     * element => installation_id, email, email_hash, state, at. Not a component
     * param: Options can be granted without install rights, and whoever can
     * edit an installation id there could tie the admin's email to their own
     * store registration.
     *
     * @var    string
     * @since  0.2.0
     */
    private const MADE_KEY = 'links.made';

    /**
     * Where an extension keeps its own link, by store element:
     * [format, type, folder, element]. `kit` = the Release Manager client kit
     * (#__extensions.custom_data → csrm_account), `params` = the older
     * ProActivation helper (plugin params pro_*), `account` = Release Manager's
     * own AccountLinkHelper (component params account_*). Anything not listed
     * (MCP for J and its add-ons) only gets the download ID on its update
     * site: MCP for J's own state has more to it than an ID and an email.
     *
     * @var    array<string, string[]>
     * @since  0.2.0
     */
    private const OWN_LINKS = [
        'pkg_csnewsletterjackknife' => ['kit', 'component', '', 'com_csnewsletterjackknife'],
        'pkg_whmcsbridge'           => ['kit', 'component', '', 'com_whmcsbridge'],
        'csmenuconditions'          => ['kit', 'plugin', 'system', 'csmenuconditions'],
        'mod_cs_google_reviews'     => ['kit', 'module', '', 'mod_cs_google_reviews'],
        'csvideoschema'             => ['params', 'plugin', 'system', 'csvideoschema'],
        'csautogallery'             => ['params', 'plugin', 'content', 'csautogallery'],
        'pkg_csreleasemanager'      => ['account', 'component', '', 'com_csreleasemanager'],
    ];

    /**
     * Params keys of the two params formats: installation id, email, email hash,
     * status, message, renewal url, signup url, package title, last verified.
     *
     * @var    array<string, string[]>
     * @since  0.2.0
     */
    private const PARAM_KEYS = [
        'params'  => ['pro_installation_id', 'pro_linked_email', 'pro_email_hash', 'pro_status', 'pro_message', 'pro_renewal_url', 'pro_signup_url', 'pro_package_title', 'pro_last_verified'],
        'account' => ['account_installation_id', 'account_email', 'account_email_hash', 'account_status', 'account_message', 'account_renewal_url', 'account_signup_url', 'account_package_title', 'account_last_verified'],
    ];

    /**
     * api.verifyaccess states that are answers about the ID.
     *
     * @var    string[]
     * @since  0.2.0
     */
    public const KNOWN_STATES = [
        'active', 'lapsed', 'not_a_member', 'blacklisted', 'over_limit', 'inactive', 'unlinked',
        'installation_not_found', 'package_not_found', 'email_mismatch',
    ];

    private const CACHE_KEY = 'links.v1';

    /** #__csextensionmanager_cache row: which download ID spread() last ran for. */
    private const SPREAD_KEY = 'links.spread';

    /** Re-ask about a download ID after this long. */
    private const TTL = 86400;

    /** After a failed ask, wait this long before trying again. */
    private const RETRY = 3600;

    /** Forget answers about IDs not seen for this long. */
    private const KEEP = 2592000;

    /**
     * The cache row for this request.
     *
     * @var    array<string, array<string, mixed>>|null
     * @since  0.2.0
     */
    private static ?array $cache = null;

    /**
     * Link state of every installed Pro extension in $items (packages' parts
     * are left out: their update site is the package's).
     *
     * @param   array<string, array<string, mixed>>  $items    Items with install state.
     * @param   boolean                              $network  Ask the store about IDs not checked lately.
     *
     * @return  array<string, array{state: string, dlid: string, answer_state: string, message: string, renewal_url: string, signup_url: string}>  By item key.
     *
     * @since   0.2.0
     */
    public static function states(array $items, bool $network = true): array
    {
        $pro = array_filter(
            $items,
            static fn (array $i): bool => !empty($i['installed']) && empty($i['in_package']) && ($i['tier'] ?? 'free') === 'pro' && (int) ($i['extension_id'] ?? 0) > 0
        );

        if ($pro === []) {
            return [];
        }

        try {
            $sites = HealthHelper::updateSitesFor(array_map(static fn (array $i): int => (int) $i['extension_id'], $pro));
        } catch (\Throwable $e) {
            return [];
        }

        $global = AccountHelper::getDlid();
        $plans  = [];
        $all    = [];

        foreach ($pro as $key => $item) {
            $element = strtolower((string) $item['element']);
            $onFeed  = [];

            foreach ($sites[(int) $item['extension_id']] ?? [] as $site) {
                if (StoreClient::isStoreUrl((string) $site->location, ['api.updatexml']) && HealthHelper::feedElement((string) $site->location) === $element) {
                    $onFeed = array_merge($onFeed, self::dlidsOn((string) $site->location, (string) $site->extra_query));
                }
            }

            // Preferred order when nothing on the feed works.
            $others = array_values(array_unique(array_filter([self::madeHereDlid($element), self::ownLinkDlid($element), $global])));
            $onFeed = array_values(array_unique($onFeed));

            $plans[$key] = [$element, $onFeed, $others];
            $all         = array_merge($all, $onFeed, $others);
        }

        $answers = self::answers($all, $network);
        $result  = [];

        foreach ($plans as $key => [$element, $onFeed, $others]) {
            // A Pro MCP add-on also counts as registered through the All-Access plan.
            $own          = ($pro[$key]['group'] ?? '') === CatalogHelper::GROUP_ADDON ? [AccountHelper::ANCHOR_ELEMENT] : [];
            $result[$key] = self::pick($element, $onFeed, $others, $answers, $own);
        }

        return $result;
    }

    /**
     * The state of one extension from the IDs found for it.
     *
     * @param   string                               $element  Store element of its update feed.
     * @param   string[]                             $onFeed   IDs on its update site.
     * @param   string[]                             $others   Other IDs on this site, preferred first.
     * @param   array<string, array<string, mixed>>  $answers  Store answers by ID (missing = not known).
     * @param   string[]                             $own      Extra store packages that count as its own registration.
     *
     * @return  array{state: string, dlid: string, answer_state: string, message: string, renewal_url: string, signup_url: string}
     *
     * @since   0.2.0
     */
    public static function pick(string $element, array $onFeed, array $others, array $answers, array $own = []): array
    {
        $unknown = false;
        $denied  = '';

        foreach ([[$onFeed, self::STATE_LINKED], [array_diff($others, $onFeed), self::STATE_SYNC]] as [$dlids, $whenLinked]) {
            foreach ($dlids as $dlid) {
                $decision = self::decide($element, $answers[$dlid] ?? null, $own);

                if ($decision === self::STATE_LINKED) {
                    return self::result($whenLinked, $dlid, $answers[$dlid]);
                }

                $unknown = $unknown || $decision === self::STATE_UNKNOWN;

                if ($decision === self::STATE_DENIED && $denied === '') {
                    $denied = $dlid;
                }
            }
        }

        if ($unknown) {
            return self::result(self::STATE_UNKNOWN, '', null);
        }

        if ($denied !== '') {
            return self::result(self::STATE_DENIED, $denied, $answers[$denied]);
        }

        return self::result(self::STATE_UNLINKED, '', null);
    }

    /**
     * Does a store answer let this extension update?
     *
     * @param   string                     $element  Store element of the extension's update feed.
     * @param   array<string, mixed>|null  $answer   answer() result, null when the store couldn't be asked.
     * @param   string[]                   $own      Extra store packages that count as its own registration.
     *
     * @return  string  STATE_LINKED, STATE_DENIED (registered for it, refused), STATE_UNLINKED (an ID for something else) or STATE_UNKNOWN.
     *
     * @since   0.2.0
     */
    public static function decide(string $element, ?array $answer, array $own = []): string
    {
        if ($answer === null || empty($answer['ok']) || !isset($answer['state'])) {
            return self::STATE_UNKNOWN;
        }

        $element    = strtolower($element);
        $state      = (string) $answer['state'];
        $registered = strtolower((string) ($answer['extension_element'] ?? ''));
        $entitled   = array_map(static fn ($e): string => strtolower((string) $e), (array) ($answer['entitled_elements'] ?? []));

        if ($element === '') {
            return self::STATE_UNLINKED;
        }

        if ($state === 'active' && $registered === $element) {
            return self::STATE_LINKED;
        }

        if (\in_array($state, ['active', 'lapsed', 'not_a_member'], true) && \in_array($element, $entitled, true)) {
            return self::STATE_LINKED;
        }

        // Made for this extension (or its plan) and refused: that's the renew / see plans case.
        $own = array_map('strtolower', array_merge([$element], $own));

        return $registered !== '' && \in_array($registered, $own, true) ? self::STATE_DENIED : self::STATE_UNLINKED;
    }

    /**
     * The parts of an api.verifyaccess answer worth keeping, cleaned: it's
     * remote data and ends up in the page and in other extensions' settings.
     *
     * @param   array<string, mixed>|null  $json  Decoded answer.
     *
     * @return  array<string, mixed>  `ok` false when it isn't an answer at all.
     *
     * @since   0.2.0
     */
    public static function answer(?array $json): array
    {
        // Anything else (a refusal, a state from a newer store) means "couldn't
        // ask": it must not be kept as an answer and turn a link off for a day.
        if (!\is_array($json) || !\in_array(self::stateOf($json), self::KNOWN_STATES, true)) {
            return ['ok' => false];
        }

        $entitled = [];

        foreach ((array) ($json['entitled_elements'] ?? []) as $element) {
            if (\is_string($element) && preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $element)) {
                $entitled[] = $element;
            }
        }

        $message = '';

        foreach (['message', 'error'] as $field) {
            if ($message === '' && isset($json[$field]) && \is_string($json[$field])) {
                $message = $json[$field];
            }
        }

        $registered = (string) (\is_string($json['extension_element'] ?? null) ? $json['extension_element'] : '');

        return [
            'ok'                => true,
            'state'             => self::stateOf($json),
            'extension_element' => preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $registered) ? $registered : '',
            'entitled_elements' => \array_slice(array_values(array_unique($entitled)), 0, 500),
            // 'all' from Release Manager 1.19.0: the list covers every catalog.
            'scope'             => ($json['entitlement_scope'] ?? '') === 'all' ? 'all' : 'catalog',
            // Decode first, so an encoded tag is stripped too.
            'message'           => mb_substr(trim(strip_tags(html_entity_decode($message, ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 0, 1000),
            'renewal_url'       => self::httpsUrl($json['renewal_url'] ?? ''),
            'signup_url'        => self::httpsUrl($json['signup_url'] ?? ''),
        ];
    }

    /**
     * The `state` of a store answer, lower case, '' when there's none.
     *
     * @param   array<string, mixed>  $json  Decoded answer.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    public static function stateOf(array $json): string
    {
        return \is_string($json['state'] ?? null) ? strtolower(trim($json['state'])) : '';
    }

    /**
     * Download IDs on an update site: the `dlid` in its extra query (the one
     * Joomla downloads with, so first) and in its location.
     *
     * @param   string  $location    Update site URL.
     * @param   string  $extraQuery  Its extra_query.
     *
     * @return  string[]  Well-formed IDs, no duplicates.
     *
     * @since   0.2.0
     */
    public static function dlidsOn(string $location, string $extraQuery): array
    {
        parse_str((string) parse_url(str_replace('&amp;', '&', $location), PHP_URL_QUERY), $fromLocation);
        parse_str($extraQuery, $fromExtra);

        $found = [];

        foreach ([$fromExtra['dlid'] ?? '', $fromLocation['dlid'] ?? ''] as $dlid) {
            $dlid = \is_string($dlid) ? trim($dlid) : '';

            if (AccountHelper::isValidDlid($dlid) && !\in_array($dlid, $found, true)) {
                $found[] = $dlid;
            }
        }

        return $found;
    }

    /**
     * Every Cybersalt download ID this site holds besides the main one: the
     * activations made here and the IDs on the extensions' own link screens.
     *
     * @return  string[]
     *
     * @since   0.2.0
     */
    public static function siteDlids(): array
    {
        $ids = [];

        foreach (array_keys(self::links()) as $element) {
            $ids[] = self::madeHereDlid((string) $element);
        }

        foreach (array_keys(self::OWN_LINKS) as $element) {
            $ids[] = self::ownLinkDlid($element);
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Does an update site carry one of these IDs? Another store's ID (a
     * different Release Manager shop) is never one of ours, so it doesn't count.
     *
     * @param   string    $location    Update site URL.
     * @param   string    $extraQuery  Its extra_query.
     * @param   string[]  $ids         Our IDs.
     *
     * @return  boolean
     *
     * @since   0.2.0
     */
    public static function carriesAny(string $location, string $extraQuery, array $ids): bool
    {
        $on = self::dlidsOn($location, $extraQuery);

        foreach (array_filter($ids) as $id) {
            if (\in_array($id, $on, true) || str_contains($location, $id) || str_contains($extraQuery, $id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Which download ID an update site for $element should carry: the one
     * already there if it works, else one made for this extension (here or
     * on its own screen) that works, else the site's main ID. An ID that
     * isn't ours and that the store hasn't been asked about is left where it
     * is. Uses only what's cached, so it never waits on the network.
     *
     * @param   string    $element   Store element of the feed.
     * @param   string[]  $current   IDs on the update site now (dlidsOn(), extra_query's first).
     * @param   string    $global    The site's main ID (AccountHelper::getDlid()).
     * @param   string    $previous  A main ID being retired.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    public static function wantedDlid(string $element, array $current, string $global, string $previous = ''): string
    {
        $element = strtolower($element);
        $made    = self::madeHereDlid($element);
        $own     = self::ownLinkDlid($element);
        $answers = self::answers(array_merge($current, array_filter([$made, $own])), false);
        $works   = static fn (string $dlid): bool => $dlid !== '' && self::decide($element, $answers[$dlid] ?? null) === self::STATE_LINKED;

        foreach (array_merge($current, [$made, $own]) as $dlid) {
            if ($works($dlid)) {
                return $dlid;
            }
        }

        // Someone else's ID we know nothing about: not ours to replace.
        foreach ($current as $dlid) {
            if ($dlid !== $global && $dlid !== $previous && !isset($answers[$dlid])) {
                return $dlid;
            }
        }

        return $global;
    }

    /**
     * The ID to download an item with: its own when it has one that works,
     * else the site's main ID.
     *
     * @param   array<string, mixed>  $item  Enriched item.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    public static function dlidFor(array $item): string
    {
        $link = $item['link'] ?? null;

        if (\is_array($link) && \in_array($link['state'], [self::STATE_LINKED, self::STATE_SYNC], true) && $link['dlid'] !== '') {
            return (string) $link['dlid'];
        }

        return AccountHelper::getDlid();
    }

    /**
     * "Activate <name> on this site": register this site for the extension's
     * own store package, link the email, ask the store, and when it says yes
     * put the ID on the extension's update site and in its own settings.
     *
     * The caller has checked the item is an installed Pro extension that
     * isn't linked yet, and that the user may install.
     *
     * @param   array<string, mixed>  $item   Enriched item.
     * @param   string                $email  Membership email.
     *
     * @return  array{ok: bool, linked: bool, state: string, message: string, renewal_url: string, signup_url: string}
     *          ok = the store answered; linked = it can update now.
     *
     * @since   0.2.0
     */
    public static function activate(array $item, string $email): array
    {
        $title   = (string) $item['title'];
        $element = strtolower((string) $item['element']);
        $email   = strtolower(trim($email));
        $fail    = static fn (string $message): array => ['ok' => false, 'linked' => false, 'state' => '', 'message' => $message, 'renewal_url' => '', 'signup_url' => ''];

        if (\strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $fail(Text::_('COM_CSEXTENSIONMANAGER_ACCOUNT_BAD_EMAIL'));
        }

        if (!preg_match('/^[a-z0-9_.-]{1,100}$/', $element)) {
            return $fail(Text::_('COM_CSEXTENSIONMANAGER_UNKNOWN_ITEM'));
        }

        // MCP for J rewrites every add-on's update site with its own activation
        // on each install, so an add-on activated here wouldn't stay activated.
        if (!self::activatesHere($item)) {
            return $fail(Text::_('COM_CSEXTENSIONMANAGER_ACTIVATE_IN_MCPFORJ_DESC'));
        }

        // A retry reuses the id, so the store doesn't collect a row per attempt.
        $installationId = (string) (self::links()[$element]['installation_id'] ?? '');

        if (!preg_match('/^\d{8,14}_[A-Za-z0-9._-]{1,80}$/', $installationId)) {
            $installationId = AccountHelper::newInstallationId();
        }

        $body = [
            'installation_id' => $installationId,
            'package_element' => $element,
            'domain'          => AccountHelper::siteDomain(),
        ];

        // Picks one package when several share the element (StageIt 5 and 6).
        $packageKey = (string) ($item['package_key'] ?? '');

        if (preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $packageKey)) {
            $body['package_key'] = $packageKey;
        }

        $register = StoreClient::postJson(StoreClient::apiUrl('register', [], 'json'), $body);

        if (!\in_array($register['code'], [200, 201], true)) {
            return self::failed($item, $email, AccountHelper::storeError($register));
        }

        self::saveLink($element, ['installation_id' => $installationId]);

        $hash = hash('sha256', $email);
        $link = StoreClient::postJson(StoreClient::apiUrl('linkemail', [], 'json'), [
            'installation_id' => $installationId,
            'email_hash'      => $hash,
            'email'           => $email,
        ]);

        // Over the site limit is an answer, not a failure: verifyaccess explains it.
        if ($link['code'] !== 200 && (string) ($link['json']['access_state'] ?? '') !== 'over_limit') {
            return self::failed($item, $email, AccountHelper::storeError($link));
        }

        $dlid   = $installationId . ':' . $hash;
        $answer = self::answers([$dlid], true, true)[$dlid] ?? null;

        if ($answer === null) {
            return self::failed($item, $email, Text::_('COM_CSEXTENSIONMANAGER_ACCOUNT_VERIFY_FAILED_GENERIC'));
        }

        self::saveLink($element, [
            'installation_id' => $installationId,
            'email'           => $email,
            'email_hash'      => $hash,
            'state'           => (string) $answer['state'],
            'at'              => time(),
        ]);

        $own = ($item['group'] ?? '') === CatalogHelper::GROUP_ADDON ? [AccountHelper::ANCHOR_ELEMENT] : [];

        if (self::decide($element, $answer, $own) !== self::STATE_LINKED) {
            $message = (string) $answer['message'] !== '' ? (string) $answer['message'] : Text::sprintf('COM_CSEXTENSIONMANAGER_ACTIVATE_NOT_ENTITLED', $title);

            LogHelper::log(LogHelper::ACTION_ACCOUNT, LogHelper::STATUS_WARNING, $element, $title, '', '', Text::sprintf('COM_CSEXTENSIONMANAGER_LOG_ITEM_NOT_ENTITLED', $title, $email, $message));

            return [
                'ok'          => true,
                'linked'      => false,
                'state'       => (string) $answer['state'],
                'message'     => $message,
                'renewal_url' => (string) $answer['renewal_url'],
                'signup_url'  => (string) $answer['signup_url'],
            ];
        }

        self::writeFeeds($element, $dlid);

        // Its own screen should agree, unless it has a link of its own that may
        // still work: only replaced after a fresh answer says it doesn't. The
        // site's shared ID there shows the membership's state, not this
        // extension's licence, so it's replaced too.
        $ownDlid = self::ownLinkDlid($element);
        $ownSays = $ownDlid === '' || $ownDlid === $dlid || $ownDlid === AccountHelper::getDlid()
            ? self::STATE_UNLINKED
            : self::decide($element, self::answers([$ownDlid], true, true)[$ownDlid] ?? null, $own);

        if (\in_array($ownSays, [self::STATE_UNLINKED, self::STATE_DENIED], true)) {
            self::writeOwnLink($element, $title, $installationId, $email, $hash, $answer);
        }

        LogHelper::log(LogHelper::ACTION_ACCOUNT, LogHelper::STATUS_SUCCESS, $element, $title, '', '', Text::sprintf('COM_CSEXTENSIONMANAGER_LOG_ITEM_ACTIVATED', $title, $email));

        return [
            'ok'          => true,
            'linked'      => true,
            'state'       => (string) $answer['state'],
            'message'     => Text::sprintf('COM_CSEXTENSIONMANAGER_ACTIVATE_DONE', $title, $email),
            'renewal_url' => '',
            'signup_url'  => '',
        ];
    }

    /**
     * One address activates everything it has a licence for (Tim, 2026-11-28
     * and 2026-12-03). Runs after the site's activation (here, in MCP for J,
     * or a pasted ID): every installed Pro extension the store lists for that
     * ID gets it on its update site, and an extension with its own "Link your
     * account" screen is registered on its own package with the same email,
     * so that screen follows its own licence: an expired one shows as expired
     * and stops updating. One the account has no licence for isn't touched.
     * A link of its own that works is never replaced. MCP for J add-ons are
     * left to MCP for J.
     *
     * @param   string    $dlid   The site's download ID.
     * @param   string    $email  The email it was activated with, '' when not known.
     * @param   callable  $items  Returns the enriched items; called once the store has answered.
     *
     * @return  array{asked: bool, linked: string[], missing: string[]}  asked = the store answered;
     *          titles unlocked, and installed but not included in the account.
     *
     * @since   0.2.0
     */
    public static function spread(string $dlid, string $email, callable $items): array
    {
        $done = ['asked' => false, 'linked' => [], 'missing' => []];

        if (!AccountHelper::isValidDlid($dlid)) {
            return $done;
        }

        $answer = self::answers([$dlid], true, true)[$dlid] ?? null;

        if ($answer === null) {
            return $done;
        }

        $done['asked'] = true;
        $hash          = explode(':', $dlid, 2)[1];

        foreach ($items() as $item) {
            if (empty($item['installed']) || !empty($item['in_package']) || ($item['tier'] ?? 'free') !== 'pro' || !self::activatesHere($item)) {
                continue;
            }

            $element = strtolower((string) $item['element']);
            $title   = (string) $item['title'];
            $link    = \is_array($item['link'] ?? null) ? $item['link'] : ['state' => self::STATE_UNKNOWN, 'dlid' => ''];

            $open = \in_array($link['state'], [self::STATE_UNLINKED, self::STATE_DENIED], true);

            if (self::decide($element, $answer) !== self::STATE_LINKED) {
                // An older store only lists its own catalog, so it can't say what's missing.
                if ($open && ($answer['scope'] ?? '') === 'all' && \in_array($answer['state'], ['active', 'lapsed', 'not_a_member'], true)) {
                    $done['missing'][] = $title;
                }

                continue;
            }

            // Only what has nothing that works yet, or already carries this ID (the
            // account sync puts it there). Another working ID, or one the store
            // couldn't be asked about, stays where it is.
            // Its own registration made here may already be on the feed: keep it,
            // and still make sure its own screen holds it.
            $madeHere = $link['dlid'] !== '' && $link['dlid'] === self::madeHereDlid($element);

            if (!$open && !$madeHere && !($link['dlid'] === $dlid && \in_array($link['state'], [self::STATE_LINKED, self::STATE_SYNC], true))) {
                continue;
            }

            if (!$madeHere) {
                self::writeFeeds($element, $dlid);
            }

            // A pasted ID has no email to show on its own screen or register with: feeds only.
            if (isset(self::OWN_LINKS[$element]) && hash_equals(hash('sha256', strtolower(trim($email))), $hash)) {
                $ownDlid = self::ownLinkDlid($element);

                // The site's shared ID on its own screen would show the membership's
                // state, not this extension's licence, so that counts as not linked.
                $ownSays = $ownDlid === '' || $ownDlid === $dlid
                    ? self::STATE_UNLINKED
                    : self::decide($element, self::answers([$ownDlid], true, true)[$ownDlid] ?? null);

                // If this fails (the store's hourly limit, say) the site's ID on the
                // feed still brings its updates; activate() logs why.
                if (\in_array($ownSays, [self::STATE_UNLINKED, self::STATE_DENIED], true)) {
                    self::activate($item, $email);
                }
            }

            LogHelper::log(LogHelper::ACTION_ACCOUNT, LogHelper::STATUS_SUCCESS, $element, $title, '', '', Text::sprintf('COM_CSEXTENSIONMANAGER_LOG_ITEM_LINKED_BY_SITE', $title, $email));
            $done['linked'][] = $title;
        }

        return $done;
    }

    /**
     * Has spread() not run for this download ID yet?
     *
     * @param   string  $dlid  Download ID ('' = none).
     *
     * @return  boolean
     *
     * @since   0.2.0
     */
    public static function spreadDue(string $dlid): bool
    {
        if (!AccountHelper::isValidDlid($dlid)) {
            return false;
        }

        $row         = self::readRow(self::SPREAD_KEY);
        $fingerprint = self::fingerprint($dlid);

        if ((string) ($row['for'] ?? '') === $fingerprint) {
            return false;
        }

        // The store didn't answer last time: try again in an hour, not on every page.
        return (string) ($row['failed_for'] ?? '') !== $fingerprint || time() - (int) ($row['failed_at'] ?? 0) >= self::RETRY;
    }

    /**
     * Remember that the store couldn't be asked for this download ID, so
     * spreadIfNew() waits an hour before trying again.
     *
     * @param   string  $dlid  Download ID.
     *
     * @return  void
     *
     * @since   0.2.0
     */
    public static function markSpreadFailed(string $dlid): void
    {
        if (!AccountHelper::isValidDlid($dlid)) {
            return;
        }

        $row               = self::readRow(self::SPREAD_KEY);
        $row['failed_for'] = self::fingerprint($dlid);
        $row['failed_at']  = time();

        self::writeRow(self::SPREAD_KEY, $row);
    }

    /**
     * Remember that spread() ran for this download ID.
     *
     * @param   string  $dlid  Download ID.
     *
     * @return  void
     *
     * @since   0.2.0
     */
    public static function markSpread(string $dlid): void
    {
        self::writeRow(self::SPREAD_KEY, ['for' => self::fingerprint($dlid), 'at' => time()]);
    }

    /**
     * Can "Activate" run here for this item? Not for MCP for J add-ons: their
     * update sites belong to MCP for J's own activation.
     *
     * @param   array<string, mixed>  $item  Item.
     *
     * @return  boolean
     *
     * @since   0.2.0
     */
    public static function activatesHere(array $item): bool
    {
        return ($item['group'] ?? '') !== CatalogHelper::GROUP_ADDON;
    }

    /**
     * An email to suggest in the Activate form: one already used on this
     * site (this manager's activation, an earlier one made here, MCP for J's,
     * another extension's own link).
     *
     * @return  string  '' when there's none.
     *
     * @since   0.2.0
     */
    public static function suggestedEmail(): string
    {
        $candidates = [(string) ParamsHelper::get()->get('account_email', '')];

        foreach (self::links() as $link) {
            $candidates[] = (string) ($link['email'] ?? '');
        }

        $candidates[] = (string) ParamsHelper::readComponentParams('com_csmcpforj')->get('pro_email', '');

        foreach (array_keys(self::OWN_LINKS) as $element) {
            $candidates[] = self::ownLink($element)['email'];
        }

        foreach ($candidates as $email) {
            $email = strtolower(trim($email));

            if (\strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }

        return '';
    }

    /**
     * Forget the store's answers, so the next page asks again.
     *
     * @return  void
     *
     * @since   0.2.0
     */
    public static function clearCache(): void
    {
        self::$cache = [];

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $db->setQuery(
                $db->createQuery()
                    ->delete($db->quoteName('#__csextensionmanager_cache'))
                    ->where($db->quoteName('cache_key') . ' = ' . $db->quote(self::CACHE_KEY))
            )->execute();
        } catch (\Throwable $e) {
            // Nothing cached.
        }
    }

    /**
     * Store answers for these IDs: cached, or asked for now (all at once)
     * when not asked lately.
     *
     * @param   string[]  $dlids    Download IDs.
     * @param   boolean   $network  Ask the store about the ones that are due.
     * @param   boolean   $force    Ask about all of them now.
     *
     * @return  array<string, array<string, mixed>>  Good answers by ID; an ID with no answer is left out.
     *
     * @since   0.2.0
     */
    private static function answers(array $dlids, bool $network, bool $force = false): array
    {
        $cache = self::cache();
        $now   = time();
        $ask   = [];
        $byFp  = [];

        foreach (array_unique(array_filter($dlids, [AccountHelper::class, 'isValidDlid'])) as $dlid) {
            $fp  = self::fingerprint($dlid);
            $hit = $cache[$fp] ?? null;

            $byFp[$fp] = $dlid;

            // Never asked; or the last try was over an hour ago and failed, or its answer is a day old.
            $due = $hit === null
                || ($now - (int) ($hit['checked'] ?? 0) >= self::RETRY && (empty($hit['ok']) || $now - (int) ($hit['at'] ?? 0) >= self::TTL));

            if ($network && ($force || $due)) {
                $ask[$fp] = StoreClient::apiUrl('verifyaccess', ['dlid' => $dlid], 'json');
            }
        }

        if ($ask !== []) {
            foreach (StoreClient::getMany($ask) as $fp => $response) {
                // verifyaccess answers JSON with 403/404/409 too: those are answers.
                $json   = $response['body'] !== '' ? json_decode($response['body'], true) : null;
                $answer = self::answer(\is_array($json) ? $json : null);

                if (!empty($answer['ok'])) {
                    $cache[$fp] = $answer + ['at' => $now, 'checked' => $now];
                } elseif (!empty($cache[$fp]['ok'])) {
                    // Keep the last good answer; try again in an hour.
                    $cache[$fp]['checked'] = $now;
                } else {
                    $cache[$fp] = ['ok' => false, 'at' => 0, 'checked' => $now];
                }
            }

            self::saveCache($cache);
        }

        $result = [];

        foreach ($byFp as $fp => $dlid) {
            if (!empty($cache[$fp]['ok'])) {
                $result[$dlid] = $cache[$fp];
            }
        }

        return $result;
    }

    /**
     * @param   string                     $state   STATE_* constant.
     * @param   string                     $dlid    The ID it's about.
     * @param   array<string, mixed>|null  $answer  Its store answer.
     *
     * @return  array{state: string, dlid: string, answer_state: string, message: string, renewal_url: string, signup_url: string}
     *
     * @since   0.2.0
     */
    private static function result(string $state, string $dlid, ?array $answer): array
    {
        return [
            'state'        => $state,
            'dlid'         => $dlid,
            'answer_state' => (string) ($answer['state'] ?? ''),
            'message'      => (string) ($answer['message'] ?? ''),
            'renewal_url'  => (string) ($answer['renewal_url'] ?? ''),
            'signup_url'   => (string) ($answer['signup_url'] ?? ''),
        ];
    }

    /**
     * A register / link / verify step failed: log it and say so.
     *
     * @param   array<string, mixed>  $item    Item.
     * @param   string                $email   Email tried.
     * @param   string                $reason  Store's text or ours.
     *
     * @return  array{ok: bool, linked: bool, state: string, message: string, renewal_url: string, signup_url: string}
     *
     * @since   0.2.0
     */
    private static function failed(array $item, string $email, string $reason): array
    {
        $title   = (string) $item['title'];
        $message = Text::sprintf('COM_CSEXTENSIONMANAGER_ACTIVATE_FAILED', $title, mb_substr(trim(strip_tags($reason)), 0, 500));

        LogHelper::log(LogHelper::ACTION_ACCOUNT, LogHelper::STATUS_ERROR, strtolower((string) $item['element']), $title, '', '', $message, $email);

        return ['ok' => false, 'linked' => false, 'state' => '', 'message' => $message, 'renewal_url' => '', 'signup_url' => ''];
    }

    /**
     * Put the ID on every store update site for this element, in extra_query
     * and location, like AccountHelper::syncUpdateSites() does.
     *
     * @param   string  $element  Store element.
     * @param   string  $dlid     Download ID.
     *
     * @return  integer  Rows changed.
     *
     * @since   0.2.0
     */
    private static function writeFeeds(string $element, string $dlid): int
    {
        $db      = Factory::getContainer()->get(DatabaseInterface::class);
        $written = 0;

        $rows = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['update_site_id', 'location', 'extra_query']))
                ->from($db->quoteName('#__update_sites'))
                ->where($db->quoteName('location') . ' LIKE ' . $db->quote('%com_csreleasemanager%'))
        )->loadObjectList() ?: [];

        foreach ($rows as $row) {
            $location = (string) $row->location;

            if (!StoreClient::isStoreUrl($location, ['api.updatexml']) || HealthHelper::feedElement($location) !== $element) {
                continue;
            }

            $newLocation = StoreClient::withQueryParam($location, 'dlid', $dlid);
            $newExtra    = 'dlid=' . $dlid;

            if ($newLocation === $location && $newExtra === (string) $row->extra_query) {
                continue;
            }

            $id = (int) $row->update_site_id;

            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__update_sites'))
                    ->set($db->quoteName('location') . ' = :location')
                    ->set($db->quoteName('extra_query') . ' = :extra')
                    ->set($db->quoteName('last_check_timestamp') . ' = 0')
                    ->where($db->quoteName('update_site_id') . ' = :id')
                    ->bind(':location', $newLocation)
                    ->bind(':extra', $newExtra)
                    ->bind(':id', $id, ParameterType::INTEGER)
            )->execute();

            $written++;
        }

        return $written;
    }

    /**
     * The activations made here.
     *
     * @return  array<string, array<string, mixed>>  By store element.
     *
     * @since   0.2.0
     */
    private static function links(): array
    {
        return array_filter(self::readRow(self::MADE_KEY), 'is_array');
    }

    /**
     * Merge values into one element's activation.
     *
     * @param   string                $element  Store element.
     * @param   array<string, mixed>  $values   Values.
     *
     * @return  void
     *
     * @since   0.2.0
     */
    private static function saveLink(string $element, array $values): void
    {
        $links           = self::links();
        $links[$element] = array_merge($links[$element] ?? [], $values);

        self::writeRow(self::MADE_KEY, $links);
    }

    /**
     * The ID of an activation made here for this element, or ''.
     *
     * @param   string  $element  Store element.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    private static function madeHereDlid(string $element): string
    {
        $link = self::links()[$element] ?? [];
        $dlid = (string) ($link['installation_id'] ?? '') . ':' . (string) ($link['email_hash'] ?? '');

        return AccountHelper::isValidDlid($dlid) ? $dlid : '';
    }

    /**
     * The ID of the extension's own link, or ''.
     *
     * @param   string  $element  Store element.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    private static function ownLinkDlid(string $element): string
    {
        $link = self::ownLink($element);
        $dlid = $link['installation_id'] . ':' . $link['email_hash'];

        return AccountHelper::isValidDlid($dlid) ? $dlid : '';
    }

    /**
     * The extension's own link, read the way its own helper reads it.
     *
     * @param   string  $element  Store element.
     *
     * @return  array{installation_id: string, email: string, email_hash: string}
     *
     * @since   0.2.0
     */
    private static function ownLink(string $element): array
    {
        $empty = ['installation_id' => '', 'email' => '', 'email_hash' => ''];
        $where = self::OWN_LINKS[$element] ?? null;
        $row   = $where !== null ? self::extensionRow($where) : null;

        if ($row === null) {
            return $empty;
        }

        $string = static fn ($value): string => \is_string($value) ? $value : '';

        if ($where[0] === 'kit') {
            $column = json_decode((string) $row->custom_data, true);
            $link   = \is_array($column['csrm_account'] ?? null) ? $column['csrm_account'] : [];

            return [
                'installation_id' => $string($link['installation_id'] ?? ''),
                'email'           => $string($link['email'] ?? ''),
                'email_hash'      => $string($link['email_hash'] ?? ''),
            ];
        }

        $params = new Registry((string) $row->params);
        $keys   = self::PARAM_KEYS[$where[0]];

        return [
            'installation_id' => $string($params->get($keys[0], '')),
            'email'           => $string($params->get($keys[1], '')),
            'email_hash'      => $string($params->get($keys[2], '')),
        ];
    }

    /**
     * Write the link where the extension's own screen reads it. Only the
     * formats in OWN_LINKS; everything else in the row is kept.
     *
     * @param   string                $element         Store element.
     * @param   string                $title           Extension title.
     * @param   string                $installationId  Installation id.
     * @param   string                $email           Email.
     * @param   string                $hash            sha256 of the email.
     * @param   array<string, mixed>  $answer          Store answer.
     *
     * @return  boolean  Written.
     *
     * @since   0.2.0
     */
    private static function writeOwnLink(string $element, string $title, string $installationId, string $email, string $hash, array $answer): bool
    {
        $where = self::OWN_LINKS[$element] ?? null;
        $row   = $where !== null ? self::extensionRow($where) : null;

        if ($row === null) {
            return false;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $id = (int) $row->extension_id;

        try {
            if ($where[0] === 'kit') {
                $column = json_decode((string) $row->custom_data, true);
                $column = \is_array($column) ? $column : [];
                $old    = \is_array($column['csrm_account'] ?? null) ? $column['csrm_account'] : [];

                $column['csrm_account'] = array_merge($old, [
                    'installation_id' => $installationId,
                    'email'           => $email,
                    'email_hash'      => $hash,
                    'status'          => (string) $answer['state'],
                    'message'         => (string) $answer['message'],
                    'renewal_url'     => (string) $answer['renewal_url'],
                    'signup_url'      => (string) $answer['signup_url'],
                    'package_title'   => mb_substr($title, 0, 255),
                    'last_verified'   => time(),
                    'last_attempt'    => 0,
                ]);

                $value = (string) json_encode($column, JSON_UNESCAPED_SLASHES);
                $field = 'custom_data';
            } else {
                $params = new Registry((string) $row->params);
                $values = [
                    $installationId,
                    $email,
                    $hash,
                    (string) $answer['state'],
                    (string) $answer['message'],
                    (string) $answer['renewal_url'],
                    (string) $answer['signup_url'],
                    mb_substr($title, 0, 255),
                    (string) time(),
                ];

                foreach (array_combine(self::PARAM_KEYS[$where[0]], $values) as $key => $v) {
                    $params->set($key, $v);
                }

                if ($where[0] === 'account') {
                    $params->set('account_last_attempt', '0');
                }

                $value = $params->toString();
                $field = 'params';
            }

            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName($field) . ' = :value')
                    ->where($db->quoteName('extension_id') . ' = :id')
                    ->bind(':value', $value)
                    ->bind(':id', $id, ParameterType::INTEGER)
            )->execute();
        } catch (\Throwable $e) {
            return false;
        }

        // Plugins' params are cached per request group, components' in _system.
        if ($field === 'params') {
            ParamsHelper::cleanCacheGroup($where[1] === 'component' ? '_system' : 'com_plugins');
        }

        return true;
    }

    /**
     * #__extensions row for an OWN_LINKS entry.
     *
     * @param   string[]  $where  [format, type, folder, element].
     *
     * @return  object|null
     *
     * @since   0.2.0
     */
    private static function extensionRow(array $where): ?object
    {
        [, $type, $folder, $element] = $where;

        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select($db->quoteName(['extension_id', 'params', 'custom_data']))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = :type')
                ->where($db->quoteName('element') . ' = :element')
                ->where($db->quoteName('folder') . ' = :folder')
                ->bind(':type', $type)
                ->bind(':element', $element)
                ->bind(':folder', $folder);

            return $db->setQuery($query)->loadObject() ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return  array<string, array<string, mixed>>
     *
     * @since   0.2.0
     */
    private static function cache(): array
    {
        return self::$cache ??= array_filter(self::readRow(self::CACHE_KEY), 'is_array');
    }

    /**
     * @param   array<string, array<string, mixed>>  $cache  Answers by fingerprint.
     *
     * @return  void
     *
     * @since   0.2.0
     */
    private static function saveCache(array $cache): void
    {
        $now   = time();
        $cache = array_filter($cache, static fn (array $e): bool => $now - (int) ($e['checked'] ?? 0) < self::KEEP);

        self::$cache = $cache;
        self::writeRow(self::CACHE_KEY, $cache);
    }

    /**
     * One JSON row of #__csextensionmanager_cache.
     *
     * @param   string  $key  cache_key.
     *
     * @return  array<string, mixed>
     *
     * @since   0.2.0
     */
    private static function readRow(string $key): array
    {
        try {
            $db  = Factory::getContainer()->get(DatabaseInterface::class);
            $raw = $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName('data'))
                    ->from($db->quoteName('#__csextensionmanager_cache'))
                    ->where($db->quoteName('cache_key') . ' = :key')
                    ->bind(':key', $key)
            )->loadResult();
        } catch (\Throwable $e) {
            return [];
        }

        $data = json_decode((string) $raw, true);

        return \is_array($data) ? $data : [];
    }

    /**
     * @param   string                $key   cache_key.
     * @param   array<string, mixed>  $data  Replaces the row.
     *
     * @return  void
     *
     * @since   0.2.0
     */
    private static function writeRow(string $key, array $data): void
    {
        try {
            $db      = Factory::getContainer()->get(DatabaseInterface::class);
            $fetched = Factory::getDate()->toSql();
            $data    = (string) json_encode($data, JSON_UNESCAPED_SLASHES);

            // Update in place (never delete first): two requests at once must not lose the row.
            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__csextensionmanager_cache'))
                    ->set($db->quoteName('fetched') . ' = :fetched')
                    ->set($db->quoteName('data') . ' = :data')
                    ->where($db->quoteName('cache_key') . ' = :key')
                    ->bind(':key', $key)
                    ->bind(':fetched', $fetched)
                    ->bind(':data', $data)
            )->execute();

            if ($db->getAffectedRows() > 0) {
                return;
            }
        } catch (\Throwable $e) {
            // Cache: asked again next time. Activations: a retry registers anew.
            return;
        }

        try {
            $db->setQuery(
                $db->createQuery()
                    ->insert($db->quoteName('#__csextensionmanager_cache'))
                    ->columns($db->quoteName(['cache_key', 'fetched', 'data']))
                    ->values(':key, :fetched, :data')
                    ->bind(':key', $key)
                    ->bind(':fetched', $fetched)
                    ->bind(':data', $data)
            )->execute();
        } catch (\Throwable $e) {
            // The row is already there (another request wrote it, or it held these same values).
        }
    }

    /**
     * Cache key for an ID (the ID itself is a credential; it isn't stored here).
     *
     * @param   string  $dlid  Download ID.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    private static function fingerprint(string $dlid): string
    {
        return substr(hash('sha256', $dlid), 0, 32);
    }

    /**
     * @param   mixed  $url  URL from the store.
     *
     * @return  string  The URL when it's plain https on cybersalt.com, '' otherwise
     *                  (these go into other extensions' settings and into links).
     *
     * @since   0.2.0
     */
    private static function httpsUrl($url): string
    {
        return \is_string($url) && \strlen($url) <= 2048 && preg_match('#^https://[^\s"\'<>\\\\]+$#i', $url) && StoreClient::isTrustedHost($url) ? $url : '';
    }
}
