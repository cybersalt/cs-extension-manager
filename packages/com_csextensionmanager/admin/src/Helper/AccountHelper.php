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
use Joomla\CMS\Log\Log;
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
     * #__csextensionmanager_cache row that holds the site activation and a
     * download ID pasted in Options. Until 0.2.1 these were component params,
     * so the Options page carried them in its HTML (hidden fields) for anyone
     * with Options rights to read.
     *
     * @var    string
     * @since  0.2.1
     */
    private const ACCOUNT_KEY = 'account.v1';

    /**
     * What the activation stores (the account_* component params before 0.2.1).
     *
     * @var    string[]
     * @since  0.2.1
     */
    public const ACCOUNT_FIELDS = [
        'installation_id', 'email', 'email_hash', 'status', 'message', 'entitled',
        'renewal_url', 'signup_url', 'verified_at', 'verified_for',
    ];

    /**
     * The stored activation, read once per request.
     *
     * @var    array<string, mixed>|null
     * @since  0.2.1
     */
    private static ?array $account = null;

    /** deactivate(): the download ID pasted in Options. */
    public const DEACTIVATE_PASTED = 'pasted';

    /** deactivate(): this manager's own activation. */
    public const DEACTIVATE_ACCOUNT = 'account';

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
        $account  = self::account();
        $resolved = self::resolve();
        $verified = self::value('verified_for') === self::fingerprint($resolved['dlid']);

        return [
            'source'        => $resolved['source'],
            'dlid'          => $resolved['dlid'],
            'dlid_masked'   => self::mask($resolved['dlid']),
            'email'         => $resolved['source'] === self::SOURCE_ACCOUNT ? self::value('email') : $resolved['email'],
            'status'        => $verified ? self::value('status') : '',
            'message'       => $verified ? self::value('message') : '',
            'entitled'      => $verified ? self::entitledElements() : [],
            'verified_at'   => $verified ? self::value('verified_at') : '',
            'renewal_url'   => self::safeUrl(self::value('renewal_url')),
            'signup_url'    => self::safeUrl(self::value('signup_url')),
            'mcpforj_ready' => self::mcpforjDlid()['dlid'] !== '',
            'manual_invalid' => trim((string) ($account['manual'] ?? '')) !== '' && $resolved['source'] !== self::SOURCE_MANUAL,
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
        $raw  = self::account()['entitled'] ?? [];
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

        $installationId = self::value('installation_id');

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
            self::saveAccount(['installation_id' => $installationId]);

            return ['ok' => false, 'message' => Text::sprintf('COM_CSEXTENSIONMANAGER_ACCOUNT_LINK_FAILED', self::serverError($link))];
        }

        $json = $link['json'];
        $dlid = $installationId . ':' . $hash;

        self::saveAccount([
            'installation_id' => $installationId,
            'email'           => $email,
            'email_hash'      => $hash,
            'status'          => (string) ($json['access_state'] ?? ''),
            'message'         => (string) ($json['message'] ?? ''),
            'entitled'        => array_values(array_map('strval', (array) ($json['entitled_elements'] ?? []))),
            'renewal_url'     => (string) ($json['renewal_url'] ?? ''),
            'signup_url'      => (string) ($json['signup_url'] ?? ''),
            'verified_at'     => Factory::getDate()->toSql(),
            'verified_for'    => self::fingerprint($dlid),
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
     * Only MCP for J's activation runs by itself. This manager's own
     * activation (the account card's Activate) and a pasted ID need only
     * Options rights, and activating here already spreads; for those the
     * admin is asked to click "Put the ID on all update sites" (a form with a
     * token).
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

        if (!$force && self::value('verified_for') === self::fingerprint($dlid)) {
            $last = strtotime(self::value('verified_at') . ' UTC') ?: 0;

            if (time() - $last < self::VERIFY_EVERY) {
                return ['ok' => true, 'state' => self::value('status'), 'message' => self::value('message')];
            }
        }

        $result = StoreClient::getJson(StoreClient::apiUrl('verifyaccess', ['dlid' => $dlid], 'json'));
        $json   = $result['json'];

        // A refusal (too many requests) or a state this version doesn't know isn't an answer: keep the last one.
        if (!\is_array($json) || !\in_array(ProLinkHelper::stateOf($json), ProLinkHelper::KNOWN_STATES, true)) {
            return ['ok' => false, 'state' => '', 'message' => Text::sprintf('COM_CSEXTENSIONMANAGER_ACCOUNT_VERIFY_FAILED', (string) $result['error'])];
        }

        $state = ProLinkHelper::stateOf($json);

        self::saveAccount([
            'status'       => $state,
            'message'      => (string) ($json['message'] ?? ''),
            'entitled'     => array_values(array_map('strval', (array) ($json['entitled_elements'] ?? []))),
            'renewal_url'  => (string) ($json['renewal_url'] ?? ''),
            'signup_url'   => (string) ($json['signup_url'] ?? ''),
            'verified_at'  => Factory::getDate()->toSql(),
            'verified_for' => self::fingerprint($dlid),
        ]);

        return ['ok' => \in_array($state, ['active', 'lapsed', 'not_a_member'], true), 'state' => $state, 'message' => (string) ($json['message'] ?? '')];
    }

    /**
     * Forget a download ID pasted in Options (valid or not), or this
     * manager's own activation (MCP for J's activation is left alone), and
     * take it off the update sites.
     *
     * @param   string  $target  DEACTIVATE_PASTED or DEACTIVATE_ACCOUNT, as the
     *                           button the admin clicked says; '' = the pasted
     *                           ID when one is stored, else the activation.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public static function deactivate(string $target = ''): void
    {
        $old = self::getDlid();

        if ($target === '') {
            $target = self::hasManual() ? self::DEACTIVATE_PASTED : self::DEACTIVATE_ACCOUNT;
        }

        if ($target === self::DEACTIVATE_PASTED) {
            self::saveAccount(['manual' => null]);
        } else {
            // Removing the whole activation may replace a row that can't be read.
            self::saveAccount(array_fill_keys(self::ACCOUNT_FIELDS, null), false, true);
        }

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
     * The activation's email, '' when this manager has none of its own.
     *
     * @return  string
     *
     * @since   0.2.1
     */
    public static function accountEmail(): string
    {
        return self::value('email');
    }

    /**
     * The last four characters of a download ID pasted in Options (`…c1d0`), or ''.
     *
     * @return  string
     *
     * @since   0.2.1
     */
    public static function savedManualTail(): string
    {
        $manual = trim((string) (self::account()['manual'] ?? ''));

        return $manual === '' ? '' : '…' . substr($manual, -4);
    }

    /**
     * Move what older versions kept in component params (the account_* values
     * and the pasted download ID) into the cache table and take them out of
     * the params, so the Options page never carries them again. It also picks
     * up a download ID just typed into Options: that box is write-only now.
     * Runs on every read (no database work when there's nothing to move) and
     * from the package script on update.
     *
     * @return  boolean  Something was moved.
     *
     * @since   0.2.1
     */
    public static function absorbParams(): bool
    {
        static $tried = '';

        $params = ParamsHelper::get();
        $moved  = self::paramsToMove($params->toArray());

        // Once per state of the params: a failed params write isn't retried on every read.
        if ($moved === null || $tried === md5($params->toString())) {
            return false;
        }

        $tried = md5($params->toString());

        // Row and params in one transaction: both change or neither does, so
        // leftover params can never undo a later Activate or Deactivate.
        // Keep in step with moveAccountParams() in the package script.
        self::saveAccount($moved['values'], true, false, static function () use ($moved): void {
            ParamsHelper::save(array_fill_keys($moved['remove'], null));
        });

        return true;
    }

    /**
     * Is a download ID pasted in Options stored (valid or not)?
     *
     * @return  boolean
     *
     * @since   0.2.1
     */
    public static function hasManual(): bool
    {
        return trim((string) (self::account()['manual'] ?? '')) !== '';
    }

    /**
     * Merge moved values into the stored row: an empty value from the params
     * never replaces a filled one (an old Options form posts its hidden fields
     * empty). Pure, unit tested.
     *
     * @param   array<string, mixed>  $row     Stored values.
     * @param   array<string, mixed>  $values  Values to merge.
     *
     * @return  array<string, mixed>
     *
     * @since   0.2.1
     */
    public static function mergeKeepingFilled(array $row, array $values): array
    {
        foreach ($values as $name => $value) {
            $empty = $value === '' || $value === [];

            if ($empty && isset($row[$name]) && $row[$name] !== '' && $row[$name] !== []) {
                continue;
            }

            $row[$name] = $value;
        }

        return $row;
    }

    /**
     * What absorbParams() moves. Pure, unit tested. Keep in step with
     * moveAccountParams() in the package script (used while an older copy of
     * this class is loaded).
     *
     * @param   array<string, mixed>  $params  Component params.
     *
     * @return  array{values: array<string, mixed>, remove: string[]}|null  null when there's nothing to move.
     *
     * @since   0.2.1
     */
    public static function paramsToMove(array $params): ?array
    {
        $values = [];
        $remove = [];

        foreach (self::ACCOUNT_FIELDS as $field) {
            if (!\array_key_exists('account_' . $field, $params)) {
                continue;
            }

            $value = $params['account_' . $field];

            if ($field === 'entitled') {
                $list  = \is_array($value) ? $value : json_decode((string) $value, true);
                $value = array_values(array_map('strval', \is_array($list) ? $list : []));
            } else {
                $value = \is_scalar($value) ? (string) $value : '';
            }

            $values[$field] = $value;
            $remove[]       = 'account_' . $field;
        }

        $manual = \array_key_exists('download_id', $params) && \is_scalar($params['download_id']) ? trim((string) $params['download_id']) : '';

        if ($manual !== '') {
            $values['manual'] = $manual;
        }

        // An empty Options box means "keep the saved one". Joomla saves the
        // empty key with every Options save; it's only removed along with
        // something else, so an empty box alone never writes anything.
        if (\array_key_exists('download_id', $params) && ($manual !== '' || $remove !== [] || !\is_scalar($params['download_id']))) {
            $remove[] = 'download_id';
        }

        return $remove === [] ? null : ['values' => $values, 'remove' => $remove];
    }

    /**
     * The stored activation (plus `manual`, a download ID pasted in Options).
     *
     * @return  array<string, mixed>
     *
     * @since   0.2.1
     */
    private static function account(): array
    {
        try {
            self::absorbParams();
        } catch (\Throwable $e) {
            // Left in the params; the next request tries again.
            Log::add('Extensions Manager: moving the activation out of the component params failed: ' . $e->getMessage(), Log::WARNING, 'csextensionmanager');
        }

        return self::$account ??= self::readAccount();
    }

    /**
     * One stored value as a string.
     *
     * @param   string  $field  An ACCOUNT_FIELDS name.
     *
     * @return  string
     *
     * @since   0.2.1
     */
    private static function value(string $field): string
    {
        $value = self::account()[$field] ?? '';

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return  array<string, mixed>  The stored row; [] when there is none or it can't be read.
     *
     * @since   0.2.1
     */
    private static function readAccount(): array
    {
        try {
            return self::readAccountStrict(Factory::getContainer()->get(DatabaseInterface::class), false);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * The stored row. Throws on a database error or a row that won't decode,
     * so a write never mistakes "couldn't read" for "nothing stored".
     *
     * @param   DatabaseInterface  $db         Database.
     * @param   boolean            $forUpdate  Lock the row (inside a transaction).
     *
     * @return  array<string, mixed>  [] when there's no row.
     *
     * @since   0.2.1
     */
    private static function readAccountStrict(DatabaseInterface $db, bool $forUpdate): array
    {
        $sql = (string) $db->createQuery()
            ->select($db->quoteName('data'))
            ->from($db->quoteName('#__csextensionmanager_cache'))
            ->where($db->quoteName('cache_key') . ' = ' . $db->quote(self::ACCOUNT_KEY));

        $raw = $db->setQuery($sql . ($forUpdate ? ' FOR UPDATE' : ''))->loadResult();

        if ($raw === null) {
            return [];
        }

        $data = json_decode((string) $raw, true);

        if (!\is_array($data)) {
            throw new \UnexpectedValueException('The stored activation could not be read.');
        }

        return $data;
    }

    /**
     * Merge values into the stored activation; a null value removes the key.
     * Read, merge and write happen in one transaction (a savepoint when the
     * caller already has one) with the row locked, so two requests can't drop
     * each other's values. Throws when the database refuses, so a caller never
     * drops the old copy.
     *
     * @param   array<string, mixed>  $values             Values to set.
     * @param   boolean               $keepFilled         Empty values don't replace filled ones (moving old params).
     * @param   boolean               $replaceUnreadable  A row that won't decode is replaced instead of refused
     *                                                    (removing the whole activation).
     * @param   callable|null         $alsoDo             Runs inside the same transaction before it commits.
     *
     * @return  void
     *
     * @since   0.2.1
     */
    private static function saveAccount(array $values, bool $keepFilled = false, bool $replaceUnreadable = false, ?callable $alsoDo = null): void
    {
        $db      = Factory::getContainer()->get(DatabaseInterface::class);
        $key     = self::ACCOUNT_KEY;
        $fetched = Factory::getDate()->toSql();
        $empty   = '{}';

        // Make sure the row exists first, so FOR UPDATE always locks a real row
        // (a missing row takes no lock under READ COMMITTED, and two first
        // writes could deadlock on gap locks under REPEATABLE READ).
        $db->setQuery(
            $db->createQuery()
                ->setQuery(
                    'INSERT IGNORE INTO ' . $db->quoteName('#__csextensionmanager_cache')
                    . ' (' . implode(', ', $db->quoteName(['cache_key', 'fetched', 'data'])) . ')'
                    . ' VALUES (:key, :fetched, :data)'
                )
                ->bind(':key', $key)
                ->bind(':fetched', $fetched)
                ->bind(':data', $empty)
        )->execute();

        $db->transactionStart(true);

        try {
            try {
                $data = self::readAccountStrict($db, true);
            } catch (\UnexpectedValueException $e) {
                if (!$replaceUnreadable) {
                    throw $e;
                }

                $data = [];
            }

            if ($keepFilled) {
                $data = self::mergeKeepingFilled($data, $values);
            } else {
                foreach ($values as $name => $value) {
                    if ($value === null) {
                        unset($data[$name]);
                    } else {
                        $data[$name] = $value;
                    }
                }
            }

            $json = json_encode((object) $data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__csextensionmanager_cache'))
                    ->set($db->quoteName('fetched') . ' = :fetched')
                    ->set($db->quoteName('data') . ' = :data')
                    ->where($db->quoteName('cache_key') . ' = :key')
                    ->bind(':key', $key)
                    ->bind(':fetched', $fetched)
                    ->bind(':data', $json)
            )->execute();

            if ($alsoDo !== null) {
                $alsoDo();
            }

            $db->transactionCommit(true);
        } catch (\Throwable $e) {
            $db->transactionRollback(true);

            throw $e;
        }

        self::$account = $data;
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

        $account     = self::account();
        $fingerprint = md5(ParamsHelper::get()->toString() . json_encode($account));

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
        $manual = trim((string) (self::account()['manual'] ?? ''));

        if ($manual !== '' && self::isValidDlid($manual)) {
            return ['dlid' => $manual, 'source' => self::SOURCE_MANUAL, 'email' => ''];
        }

        $installationId = self::value('installation_id');
        $hash           = self::value('email_hash');

        if ($installationId !== '' && $hash !== '') {
            return ['dlid' => $installationId . ':' . $hash, 'source' => self::SOURCE_ACCOUNT, 'email' => self::value('email')];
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
