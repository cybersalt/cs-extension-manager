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
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * The site's Cybersalt download ID and what it unlocks.
 *
 * A download ID is `<installation_id>:<sha256 of the account email>`, the
 * format cs-release-manager issues. It can come from three places, first
 * match wins:
 *
 * 1. `manual`  - pasted into Options (e.g. from cybersalt.com "My licenses").
 * 2. `account` - this manager's own "activate with your email" flow.
 * 3. `mcpforj` - MCP for J's Pro activation, reused so a site that
 *                already activated there doesn't register a second install
 *                (the store counts installs per account).
 *
 * Free extensions never need one.
 *
 * @since  0.1.0
 */
final class AccountHelper
{
    public const SOURCE_NONE    = '';
    public const SOURCE_MANUAL  = 'manual';
    public const SOURCE_ACCOUNT = 'account';
    public const SOURCE_MCPFORJ = 'mcpforj';

    /**
     * The store package the activation registers against. All-Access and the
     * per-add-on plans all hang off it on cybersalt.com.
     *
     * @var    string
     * @since  0.1.0
     */
    public const ANCHOR_ELEMENT = 'csmcpforjpro';

    /**
     * Re-check the download ID with the store at most this often.
     *
     * @var    integer
     * @since  0.1.0
     */
    private const VERIFY_EVERY = 86400;

    /**
     * The download ID in use, or ''.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function getDlid(): string
    {
        return self::resolve()['dlid'];
    }

    /**
     * Where the download ID came from (SOURCE_* constant).
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function getSource(): string
    {
        return self::resolve()['source'];
    }

    /**
     * Everything the account card needs.
     *
     * @return  array<string, mixed>
     *
     * @since   0.1.0
     */
    public static function getState(): array
    {
        $params   = ParamsHelper::get();
        $resolved = self::resolve();
        $verified = (string) $params->get('account_verified_for', '') === self::fingerprint($resolved['dlid']);

        return [
            'source'        => $resolved['source'],
            'dlid'          => $resolved['dlid'],
            'dlid_masked'   => self::mask($resolved['dlid']),
            'email'         => $resolved['source'] === self::SOURCE_ACCOUNT ? (string) $params->get('account_email', '') : $resolved['email'],
            'status'        => $verified ? (string) $params->get('account_status', '') : '',
            'message'       => $verified ? (string) $params->get('account_message', '') : '',
            'entitled'      => $verified ? self::entitledElements() : [],
            'verified_at'   => $verified ? (string) $params->get('account_verified_at', '') : '',
            'renewal_url'   => self::safeUrl((string) $params->get('account_renewal_url', '')),
            'signup_url'    => self::safeUrl((string) $params->get('account_signup_url', '')),
            'mcpforj_ready' => self::mcpforjDlid()['dlid'] !== '',
            'manual_invalid' => trim((string) $params->get('download_id', '')) !== '' && $resolved['source'] !== self::SOURCE_MANUAL,
        ];
    }

    /**
     * Does a string look like a Release Manager download ID?
     *
     * @param   string  $dlid  Candidate.
     *
     * @return  boolean
     *
     * @since   0.1.0
     */
    public static function isValidDlid(string $dlid): bool
    {
        return preg_match('/^\d{8,14}_[A-Za-z0-9._-]{1,80}:[a-f0-9]{64}$/', $dlid) === 1;
    }

    /**
     * Is this catalog item installable with the current download ID?
     * Free items always are. For Pro items an unverified ID gets the benefit
     * of the doubt; the store has the final say when the download starts.
     *
     * @param   array<string, mixed>  $item  Catalog item.
     *
     * @return  boolean
     *
     * @since   0.1.0
     */
    public static function isEntitled(array $item): bool
    {
        if (($item['tier'] ?? 'free') !== 'pro') {
            return true;
        }

        $state = self::getState();

        if ($state['dlid'] === '') {
            return false;
        }

        if ($state['status'] === '') {
            return true;
        }

        return $state['status'] === 'active' || \in_array((string) $item['element'], $state['entitled'], true);
    }

    /**
     * Elements the account may install (from the last verification).
     *
     * @return  string[]
     *
     * @since   0.1.0
     */
    public static function entitledElements(): array
    {
        $raw  = ParamsHelper::get()->get('account_entitled', '[]');
        $list = \is_array($raw) ? $raw : json_decode((string) $raw, true);

        return \is_array($list) ? array_values(array_filter(array_map('strval', $list))) : [];
    }

    /**
     * Activate this site with a cybersalt.com account email: register an
     * installation, then link the email. The store emails the account owner
     * either way.
     *
     * @param   string  $email  Account email.
     *
     * @return  array{ok: bool, message: string}
     *
     * @since   0.1.0
     */
    public static function activate(string $email): array
    {
        $email = strtolower(trim($email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => Text::_('COM_CSEXTENSIONMANAGER_ACCOUNT_BAD_EMAIL')];
        }

        $params         = ParamsHelper::get();
        $installationId = (string) $params->get('account_installation_id', '');

        if ($installationId === '') {
            $installationId = self::newInstallationId();
        }

        $register = StoreClient::postJson(StoreClient::apiUrl('register', [], 'json'), [
            'installation_id' => $installationId,
            'package_element' => self::ANCHOR_ELEMENT,
            'domain'          => self::domain(),
        ]);

        if (!\in_array($register['code'], [200, 201], true)) {
            return ['ok' => false, 'message' => Text::sprintf('COM_CSEXTENSIONMANAGER_ACCOUNT_REGISTER_FAILED', self::serverError($register))];
        }

        $hash = hash('sha256', $email);
        $link = StoreClient::postJson(StoreClient::apiUrl('linkemail', [], 'json'), [
            'installation_id' => $installationId,
            'email_hash'      => $hash,
            'email'           => $email,
        ]);

        if ($link['code'] !== 200 || !\is_array($link['json'])) {
            // Keep the registered id so a retry reuses it instead of piling up rows.
            ParamsHelper::save(['account_installation_id' => $installationId]);

            return ['ok' => false, 'message' => Text::sprintf('COM_CSEXTENSIONMANAGER_ACCOUNT_LINK_FAILED', self::serverError($link))];
        }

        $json = $link['json'];
        $dlid = $installationId . ':' . $hash;

        ParamsHelper::save([
            'account_installation_id' => $installationId,
            'account_email'           => $email,
            'account_email_hash'      => $hash,
            'account_status'          => (string) ($json['access_state'] ?? ''),
            'account_message'         => (string) ($json['message'] ?? ''),
            'account_entitled'        => json_encode(array_values((array) ($json['entitled_elements'] ?? []))),
            'account_renewal_url'     => (string) ($json['renewal_url'] ?? ''),
            'account_signup_url'      => (string) ($json['signup_url'] ?? ''),
            'account_verified_at'     => Factory::getDate()->toSql(),
            'account_verified_for'    => self::fingerprint($dlid),
        ]);

        self::syncUpdateSites();
        LogHelper::log(LogHelper::ACTION_ACCOUNT, LogHelper::STATUS_SUCCESS, '', '', '', '', Text::sprintf('COM_CSEXTENSIONMANAGER_LOG_ACCOUNT_ACTIVATED', $email));

        $parts = array_merge([Text::sprintf('COM_CSEXTENSIONMANAGER_ACCOUNT_ACTIVATED', $email)], self::spread($dlid, $email));

        return ['ok' => true, 'message' => implode(' ', $parts)];
    }

    /**
     * The same ID for every other Pro extension the account owns (see
     * ProLinkHelper::spread()), after activating here or from "Put the ID on
     * all update sites" with whatever ID the site has (MCP for J's, a pasted
     * one). That decides what this site may download, so it takes the right
     * to install, as activating one extension does; Options alone only
     * activates the site.
     *
     * @param   string  $dlid   Download ID.
     * @param   string  $email  Its email, '' when not known (a pasted ID).
     *
     * @return  string[]  Message sentences.
     *
     * @since   0.2.0
     */
    public static function spread(string $dlid, string $email): array
    {
        if ($dlid === '') {
            return [];
        }

        if (!PermissionHelper::canInstall()) {
            return [Text::_('COM_CSEXTENSIONMANAGER_ACCOUNT_SPREAD_NEEDS_INSTALL')];
        }

        $spread = ProLinkHelper::spread($dlid, $email, static fn (): array => StateHelper::enrich(CatalogHelper::get()['items']));
        $parts  = [];

        if ($spread['asked']) {
            ProLinkHelper::markSpread($dlid);
        } else {
            ProLinkHelper::markSpreadFailed($dlid);
        }

        foreach (['linked' => 'ACCOUNT_ALSO_UNLOCKED', 'missing' => 'ACCOUNT_NOT_INCLUDED'] as $list => $string) {
            if ($spread[$list] !== []) {
                // Titles come from the store's catalog, and Joomla shows messages as HTML.
                $titles  = array_map(static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8'), $spread[$list]);
                $parts[] = Text::sprintf('COM_CSEXTENSIONMANAGER_' . $string, implode(', ', $titles));
            }
        }

        return $parts;
    }

    /**
     * Run spread() once for an activation this manager hasn't spread yet, such
     * as one just made in MCP for J, the next time someone who may install
     * opens the manager. Nobody has to find a button (Tim, 2026-12-03: "one
     * address to activate everything").
     *
     * Only MCP for J's activation runs by itself. This manager's own account
     * fields and a pasted ID can be set by someone with Options rights alone,
     * and activating here already spreads; for those the admin is asked to
     * click "Put the ID on all update sites" (a form with a token).
     *
     * @return  void
     *
     * @since   0.2.0
     */
    public static function spreadIfNew(): void
    {
        $state = self::getState();

        if (!PermissionHelper::canInstall() || !ProLinkHelper::spreadDue($state['dlid'])) {
            return;
        }

        if ($state['source'] !== self::SOURCE_MCPFORJ) {
            Factory::getApplication()->enqueueMessage(Text::_('COM_CSEXTENSIONMANAGER_ACCOUNT_SPREAD_ASK'), 'notice');

            return;
        }

        $parts = self::spread($state['dlid'], (string) $state['email']);

        if ($parts !== []) {
            CatalogHelper::clear();
            Factory::getApplication()->enqueueMessage(implode(' ', $parts), 'message');
        }
    }

    /**
     * Ask the store what the current download ID unlocks, and remember it.
     *
     * @param   boolean  $force  Ignore the once-a-day throttle.
     *
     * @return  array{ok: bool, state: string, message: string}
     *
     * @since   0.1.0
     */
    public static function verify(bool $force = false): array
    {
        $dlid = self::getDlid();

        if ($dlid === '') {
            return ['ok' => false, 'state' => '', 'message' => Text::_('COM_CSEXTENSIONMANAGER_ACCOUNT_NO_DLID')];
        }

        $params = ParamsHelper::get();

        if (!$force && (string) $params->get('account_verified_for', '') === self::fingerprint($dlid)) {
            $last = strtotime((string) $params->get('account_verified_at', '') . ' UTC') ?: 0;

            if (time() - $last < self::VERIFY_EVERY) {
                return ['ok' => true, 'state' => (string) $params->get('account_status', ''), 'message' => (string) $params->get('account_message', '')];
            }
        }

        $result = StoreClient::getJson(StoreClient::apiUrl('verifyaccess', ['dlid' => $dlid], 'json'));
        $json   = $result['json'];

        // A refusal (too many requests) or a state this version doesn't know isn't an answer: keep the last one.
        if (!\is_array($json) || !\in_array(ProLinkHelper::stateOf($json), ProLinkHelper::KNOWN_STATES, true)) {
            return ['ok' => false, 'state' => '', 'message' => Text::sprintf('COM_CSEXTENSIONMANAGER_ACCOUNT_VERIFY_FAILED', (string) $result['error'])];
        }

        $state = ProLinkHelper::stateOf($json);

        ParamsHelper::save([
            'account_status'       => $state,
            'account_message'      => (string) ($json['message'] ?? ''),
            'account_entitled'     => json_encode(array_values((array) ($json['entitled_elements'] ?? []))),
            'account_renewal_url'  => (string) ($json['renewal_url'] ?? ''),
            'account_signup_url'   => (string) ($json['signup_url'] ?? ''),
            'account_verified_at'  => Factory::getDate()->toSql(),
            'account_verified_for' => self::fingerprint($dlid),
        ]);

        return ['ok' => \in_array($state, ['active', 'lapsed', 'not_a_member'], true), 'state' => $state, 'message' => (string) ($json['message'] ?? '')];
    }

    /**
     * Forget this manager's own activation (the manual field and MCP for J's
     * activation are left alone) and take its ID off the update sites.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public static function deactivate(): void
    {
        $old = self::getDlid();

        ParamsHelper::save([
            'account_installation_id' => null,
            'account_email'           => null,
            'account_email_hash'      => null,
            'account_status'          => null,
            'account_message'         => null,
            'account_entitled'        => null,
            'account_renewal_url'     => null,
            'account_signup_url'      => null,
            'account_verified_at'     => null,
            'account_verified_for'    => null,
        ]);

        // Whatever wins now (manual / MCP for J / nothing) goes onto the update sites.
        self::syncUpdateSites($old);
        LogHelper::log(LogHelper::ACTION_ACCOUNT, LogHelper::STATUS_SUCCESS, '', '', '', '', Text::_('COM_CSEXTENSIONMANAGER_LOG_ACCOUNT_DEACTIVATED'));
    }

    /**
     * Put the current download ID on every Cybersalt update site, in
     * `extra_query` (Joomla adds it to downloads) and in `location` (so the
     * store sees who's asking and can put the ID in the download URL it
     * returns). Rows that aren't Cybersalt feeds but carry the ID lose it.
     *
     * A feed whose own ID works for it keeps it, and one made for that
     * extension (here or on its own screen) wins over the site's main ID:
     * see ProLinkHelper::wantedDlid().
     *
     * @param   string  $previous  A download ID being retired, to scrub as well.
     *
     * @return  integer  Rows changed.
     *
     * @since   0.1.0
     */
    public static function syncUpdateSites(string $previous = ''): int
    {
        if ((int) ParamsHelper::get()->get('sync_update_sites', 1) !== 1) {
            return 0;
        }

        $dlid    = self::getDlid();
        $db      = Factory::getContainer()->get(DatabaseInterface::class);
        $written = 0;

        try {
            $rows = $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName(['update_site_id', 'location', 'extra_query']))
                    ->from($db->quoteName('#__update_sites'))
                    ->where($db->quoteName('location') . ' LIKE ' . $db->quote('%com_csreleasemanager%'))
            )->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            return 0;
        }

        $ours = null;

        foreach ($rows as $row) {
            $location = (string) $row->location;
            $isFeed   = StoreClient::isStoreUrl($location, ['api.updatexml']);

            if (!$isFeed) {
                // Never leave one of our IDs on a URL that isn't ours: the site's, or one an
                // extension was activated with. Another Release Manager shop's own ID stays.
                $ours ??= array_merge(array_filter([$dlid, $previous]), ProLinkHelper::siteDlids());

                if (!ProLinkHelper::carriesAny($location, (string) $row->extra_query, $ours)) {
                    continue;
                }

                $newLocation = StoreClient::withQueryParam($location, 'dlid', '');
                $newExtra    = '';
            } else {
                $current     = ProLinkHelper::dlidsOn($location, (string) $row->extra_query);
                $want        = ProLinkHelper::wantedDlid(HealthHelper::feedElement($location), $current, $dlid, $previous);
                $newLocation = StoreClient::withQueryParam($location, 'dlid', $want);
                $newExtra    = $want === '' ? '' : 'dlid=' . $want;
            }

            if ($newLocation === $location && $newExtra === (string) $row->extra_query) {
                continue;
            }

            $id = (int) $row->update_site_id;

            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__update_sites'))
                    ->set($db->quoteName('location') . ' = :location')
                    ->set($db->quoteName('extra_query') . ' = :extra')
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
     * `YmdHis_<host>_<6 hex>`, the id format the store expects.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    public static function newInstallationId(): string
    {
        $host = preg_replace('/[^A-Za-z0-9.-]/', '', self::domain()) ?: 'site';

        // 64 random bits, like the Release Manager client kit: the time and host
        // can be guessed and sha256(email) is known to anyone with the address,
        // so this is the download ID's only secret. Ids made before keep their 6 hex.
        return gmdate('YmdHis') . '_' . substr($host, 0, 60) . '_' . bin2hex(random_bytes(8));
    }

    /**
     * This site's host name, as the store's `domain` field wants it.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    public static function siteDomain(): string
    {
        return self::domain();
    }

    /**
     * The store's error text from a postJson() result, or the HTTP status.
     *
     * @param   array{code: int, json: array<string, mixed>|null, error: string|null}  $result  postJson() result.
     *
     * @return  string
     *
     * @since   0.2.0
     */
    public static function storeError(array $result): string
    {
        return self::serverError($result);
    }

    /**
     * Pick the download ID: manual, own activation, MCP for J.
     *
     * @return  array{dlid: string, source: string, email: string}
     *
     * @since   0.1.0
     */
    private static function resolve(): array
    {
        static $memo = [];

        $params      = ParamsHelper::get();
        $fingerprint = md5($params->toString());

        return $memo[$fingerprint] ??= self::resolveUncached();
    }

    /**
     * @return  array{dlid: string, source: string, email: string}
     *
     * @since   0.1.0
     */
    private static function resolveUncached(): array
    {
        $params = ParamsHelper::get();
        $manual = trim((string) $params->get('download_id', ''));

        if ($manual !== '' && self::isValidDlid($manual)) {
            return ['dlid' => $manual, 'source' => self::SOURCE_MANUAL, 'email' => ''];
        }

        $installationId = (string) $params->get('account_installation_id', '');
        $hash           = (string) $params->get('account_email_hash', '');

        if ($installationId !== '' && $hash !== '') {
            return ['dlid' => $installationId . ':' . $hash, 'source' => self::SOURCE_ACCOUNT, 'email' => (string) $params->get('account_email', '')];
        }

        if ((int) $params->get('use_mcpforj_activation', 1) === 1) {
            $mcp = self::mcpforjDlid();

            if ($mcp['dlid'] !== '') {
                return ['dlid' => $mcp['dlid'], 'source' => self::SOURCE_MCPFORJ, 'email' => $mcp['email']];
            }
        }

        return ['dlid' => '', 'source' => self::SOURCE_NONE, 'email' => ''];
    }

    /**
     * MCP for J's Pro activation, if it has one.
     *
     * @return  array{dlid: string, email: string}
     *
     * @since   0.1.0
     */
    private static function mcpforjDlid(): array
    {
        $mcp            = ParamsHelper::readComponentParams('com_csmcpforj');
        $installationId = (string) $mcp->get('pro_installation_id', '');
        $hash           = (string) $mcp->get('pro_email_hash', '');

        if ($installationId === '' || $hash === '') {
            return ['dlid' => '', 'email' => ''];
        }

        return ['dlid' => $installationId . ':' . $hash, 'email' => (string) $mcp->get('pro_email', '')];
    }

    /**
     * Short fingerprint so a stored verification is only trusted for the ID it was made for.
     *
     * @param   string  $dlid  Download ID.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    private static function fingerprint(string $dlid): string
    {
        return $dlid === '' ? '' : substr(hash('sha256', $dlid), 0, 16);
    }

    /**
     * `20261020…_www.example.com_9fef96:3f2a…c1d0` with the middle hidden.
     *
     * @param   string  $dlid  Download ID.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    private static function mask(string $dlid): string
    {
        if ($dlid === '') {
            return '';
        }

        [$id, $hash] = array_pad(explode(':', $dlid, 2), 2, '');

        return $id . ':' . substr($hash, 0, 4) . '…' . substr($hash, -4);
    }

    /**
     * @param   string  $url  URL from the store.
     *
     * @return  string  The URL when it's https on cybersalt.com, '' otherwise (the
     *                  params it comes from can be posted by anyone with Options rights).
     *
     * @since   0.1.0
     */
    private static function safeUrl(string $url): string
    {
        return preg_match('#^https://#i', $url) && StoreClient::isTrustedHost($url) ? $url : '';
    }

    /**
     * This site's host name.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    private static function domain(): string
    {
        return strtolower((string) Uri::getInstance(Uri::root())->getHost());
    }

    /**
     * The store's error text, or the HTTP status.
     *
     * @param   array{code: int, json: array<string, mixed>|null, error: string|null}  $result  postJson() result.
     *
     * @return  string
     *
     * @since   0.1.0
     */
    private static function serverError(array $result): string
    {
        $json = $result['json'] ?? null;

        if (\is_array($json)) {
            foreach (['message', 'error'] as $key) {
                if (!empty($json[$key]) && \is_string($json[$key])) {
                    return $json[$key];
                }
            }
        }

        return (string) ($result['error'] ?? ('HTTP ' . $result['code']));
    }
}
