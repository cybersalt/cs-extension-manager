<?php

/**
 * Minimal test runner for the network-free helpers (no Joomla needed).
 *
 *     php tests/run.php
 *
 * @package    com_csextensionmanager
 * @copyright  Copyright (C) 2026 Cybersalt. All rights reserved.
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

\define('_JEXEC', 1);
\define('JVERSION', '6.1.4');

$src = __DIR__ . '/../packages/com_csextensionmanager/admin/src/Helper/';

require $src . 'AccountHelper.php';
require $src . 'DisplayHelper.php';
require $src . 'FeedParser.php';
require $src . 'InstallHelper.php';
require $src . 'ProLinkHelper.php';
require $src . 'StateHelper.php';
require $src . 'StoreClient.php';
require $src . 'TemplatesHelper.php';

use Cybersalt\Component\Csextensionmanager\Administrator\Helper\AccountHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\DisplayHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\FeedParser;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\InstallHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\ProLinkHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\StateHelper;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\StoreClient;
use Cybersalt\Component\Csextensionmanager\Administrator\Helper\TemplatesHelper;

$failures = 0;
$count    = 0;

$check = static function (string $name, bool $ok) use (&$failures, &$count): void {
    $count++;

    if (!$ok) {
        $failures++;
        echo "FAIL  {$name}\n";
    } else {
        echo "ok    {$name}\n";
    }
};

$fixture = static fn (string $name): string => (string) file_get_contents(__DIR__ . '/fixtures/' . $name);

// --- parseUpdate ---------------------------------------------------------
$u = FeedParser::parseUpdate($fixture('updatexml-package.xml'));
$check('package feed parses', \is_array($u) && $u['available'] === true);
$check('package version', $u['version'] === '0.2.1');
$check('package element', $u['element'] === 'pkg_cspageprotector');
$check('package download url decoded', str_contains($u['download_url'], '&element=pkg_cspageprotector&version=0.2.1'));
$check('package sha256', $u['sha256'] === '299185008a8afdc26c0dfa16f115f2469dbb079bbdd58d43ff46bda77464b780');
$check('package targetplatform', $u['targetplatform'] === '(5|6)\.[0-9]+');
$check('package php minimum', $u['php_minimum'] === '8.1');
$check('package stable', $u['stability'] === 'stable');
$check('package not denied', $u['denied'] === '');

$p = FeedParser::parseUpdate($fixture('updatexml-plugin.xml'));
$check('plugin folder', $p['folder'] === 'system' && $p['type'] === 'plugin');

$e = FeedParser::parseUpdate('<?xml version="1.0" encoding="utf-8"?><updates></updates>');
$check('empty feed = not available', $e === ['available' => false]);

$d = FeedParser::parseUpdate($fixture('updatexml-denied.xml'));
$check('denied reason extracted', $d['denied'] === 'Your membership has expired.');
$check('denied info url', $d['info_url'] === 'https://www.cybersalt.com/membership-plans');
$check('beta tag', $d['stability'] === 'beta');

$check('HTML is not a feed', FeedParser::parseUpdate('<html><body>Error</body></html>') === null);
$check('garbage is not a feed', FeedParser::parseUpdate('Not found') === null);
$check('XXE entity not expanded', !str_contains((string) json_encode(FeedParser::parseUpdate($fixture('updatexml-xxe.xml'))), 'root:'));

// --- parseChangelog --------------------------------------------------------
$c = FeedParser::parseChangelog($fixture('changelogxml.xml'));
$check('changelog parses', \is_array($c) && \count($c) === 3);
$check('changelog newest first', $c[0]['version'] === '0.2.1' && $c[2]['version'] === '0.1.0');
$check('changelog items', \count($c[1]['items']) === 3 && $c[1]['items'][0]['type'] === 'change');
$check('changelog typed items', $c[0]['items'][1]['type'] === 'fix');
$check('changelog of a feed is null', FeedParser::parseChangelog($fixture('updatexml-package.xml')) === null);

// --- matchesPlatform --------------------------------------------------------
$check('platform 5|6 matches 6.1.4', FeedParser::matchesPlatform('(5|6)\.[0-9]+', '6.1.4'));
$check('platform 5|6 matches 5.4.10', FeedParser::matchesPlatform('(5|6)\.[0-9]+', '5.4.10'));
$check('platform 5|6 rejects 4.4.9', !FeedParser::matchesPlatform('(5|6)\.[0-9]+', '4.4.9'));
$check('platform 5 rejects 6.0.0', !FeedParser::matchesPlatform('5\.[0-9]+', '6.0.0'));
$check('platform empty matches all', FeedParser::matchesPlatform('', '4.0.0'));
$check('platform bad regex does not match', !FeedParser::matchesPlatform('(5|6', '6.0.0'));

// --- updateType ---------------------------------------------------------------
$check('patch', StateHelper::updateType('1.2.3', '1.2.4') === 'patch');
$check('minor', StateHelper::updateType('1.2.3', '1.3.0') === 'minor');
$check('major', StateHelper::updateType('1.9.9', '2.0.0') === 'major');
$check('short versions', StateHelper::updateType('1.2', '1.2.1') === 'patch');
$check('suffixes ignored', StateHelper::updateType('1.2.3-beta', '1.2.4') === 'patch');

// --- isTrustedHost / isStoreUrl ------------------------------------------------
$dl = 'https://www.cybersalt.com/index.php?option=com_csreleasemanager&task=api.userdownload&format=raw&element=x';
$check('store download trusted', StoreClient::isStoreUrl($dl, ['api.userdownload']));
$check('bare domain trusted', StoreClient::isTrustedHost('https://cybersalt.com/index.php'));
$check('explicit 443 trusted', StoreClient::isTrustedHost('https://www.cybersalt.com:443/x'));
$check('wrong task refused', !StoreClient::isStoreUrl($dl, ['api.download']));
$check('http refused', !StoreClient::isTrustedHost('http://www.cybersalt.com/index.php'));
$check('other port refused', !StoreClient::isTrustedHost('https://www.cybersalt.com:8443/index.php'));
$check('userinfo refused', !StoreClient::isTrustedHost('https://www.cybersalt.com@evil.example/index.php'));
$check('userinfo on store refused', !StoreClient::isTrustedHost('https://user:pass@www.cybersalt.com/index.php'));
$check('lookalike suffix refused', !StoreClient::isTrustedHost('https://www.cybersalt.com.evil.example/index.php'));
$check('subdomain refused', !StoreClient::isTrustedHost('https://evil.cybersalt.com/index.php'));
$check('entity-encoded refused', !StoreClient::isTrustedHost('https://www.cybersalt.com/index.php?option=com_csreleasemanager&amp;task=api.download'));
$check('backslash refused', !StoreClient::isTrustedHost('https://evil.example\\@www.cybersalt.com/'));
$check('whitespace refused', !StoreClient::isTrustedHost("https://www.cybersalt.com /x"));
$check('other option refused', !StoreClient::isStoreUrl('https://www.cybersalt.com/index.php?option=com_content&task=api.download'));

// --- withQueryParam -------------------------------------------------------------
$check('adds param', StoreClient::withQueryParam('https://a.test/i.php?x=1', 'dlid', 'abc') === 'https://a.test/i.php?x=1&dlid=abc');
$check('replaces param', StoreClient::withQueryParam('https://a.test/i.php?dlid=old&x=1', 'dlid', 'new') === 'https://a.test/i.php?x=1&dlid=new');
$check('removes param', StoreClient::withQueryParam('https://a.test/i.php?x=1&dlid=old', 'dlid', '') === 'https://a.test/i.php?x=1');
$check('encodes value', StoreClient::withQueryParam('https://a.test/i.php', 'v', 'a&b') === 'https://a.test/i.php?v=a%26b');

// --- TemplatesHelper ------------------------------------------------------------
$check('template link: brand site', TemplatesHelper::link('https://www.energizethemes.com/templates/x') !== '');
$check('template link: demo subdomain', TemplatesHelper::link('https://demo.virtuemarttemplates.net/x/') !== '');
$check('template link: http refused', TemplatesHelper::link('http://www.energizethemes.com/') === '');
$check('template link: other host refused', TemplatesHelper::link('https://evil.example/energizethemes.com') === '');
$check('template link: lookalike refused', TemplatesHelper::link('https://energizethemes.com.evil.example/') === '');
$check('template link: suffix-only refused', TemplatesHelper::link('https://notenergizethemes.com/') === '');
$check('template link: userinfo refused', TemplatesHelper::link('https://www.energizethemes.com@evil.example/') === '');
$check('template link: javascript refused', TemplatesHelper::link('javascript:alert(1)//energizethemes.com') === '');
$check('template link: quote refused', TemplatesHelper::link('https://www.energizethemes.com/"onerror=x') === '');
$check('template link: port refused', TemplatesHelper::link('https://www.energizethemes.com:8443/') === '');

$brands = TemplatesHelper::sanitise(['brands' => [
    [
        'key' => 'e t!', 'name' => '<b>Energize</b> Themes', 'url' => 'https://www.energizethemes.com', 'plans_url' => 'https://evil.example/',
        'templates' => [
            ['name' => 'Good', 'url' => 'https://www.energizethemes.com/a', 'demo_url' => 'https://demo.energizethemes.com/a', 'image' => 'https://evil.example/a.png', 'joomla' => ['5', 6, '10', 'x']],
            ['name' => 'No link', 'url' => 'https://evil.example/b'],
            'not an array',
        ],
    ],
    ['key' => 'empty', 'name' => 'No templates', 'url' => 'https://www.virtuemarttemplates.net', 'templates' => []],
    ['key' => 'bad', 'name' => 'Off-site brand', 'url' => 'https://evil.example', 'templates' => [['name' => 'X', 'url' => 'https://www.energizethemes.com/x']]],
]]);
$check('templates: only the good brand kept', \count($brands) === 1 && $brands[0]['key'] === 'et');
$check('templates: tags stripped from names', ($brands[0]['name'] ?? '') === 'Energize Themes');
$check('templates: off-site plans link dropped', ($brands[0]['plans_url'] ?? 'x') === '');
$check('templates: off-site template dropped', \count($brands[0]['templates'] ?? []) === 1);
$check('templates: off-site image dropped', ($brands[0]['templates'][0]['image'] ?? 'x') === '');
$check('templates: demo kept', ($brands[0]['templates'][0]['demo_url'] ?? '') === 'https://demo.energizethemes.com/a');
$check('templates: Joomla versions cleaned', ($brands[0]['templates'][0]['joomla'] ?? []) === ['5', '6']);
$check('templates: garbage feed = nothing', TemplatesHelper::sanitise(['brands' => 'x']) === [] && TemplatesHelper::sanitise([]) === []);
$check('templates: count', TemplatesHelper::count($brands) === 1);

$parsed = TemplatesHelper::parse([
    'topics' => ['shop' => 'Online shops', 'Bad Slug!' => 'x', 'unused' => 'Nobody has this', 'nolabel' => ''],
    'brands' => [[
        'key' => 'vmt', 'name' => 'VMT', 'url' => 'https://www.virtuemarttemplates.net/',
        'templates' => [
            ['name' => 'Zed', 'url' => 'https://www.virtuemarttemplates.net/z', 'tags' => ['shop', 'nolabel', 'Bad Slug!', 'shop']],
            ['name' => 'alpha', 'url' => 'https://www.virtuemarttemplates.net/a', 'tags' => 'shop'],
        ],
    ]],
]);
$check('topics: only used, labelled, valid slugs', $parsed['topics'] === ['shop' => 'Online shops']);
$check('topics: unlabelled tags dropped from templates', $parsed['brands'][0]['templates'][0]['tags'] === ['shop']);
$check('topics: a string is not a tag list', $parsed['brands'][0]['templates'][1]['tags'] === ['shop'] || $parsed['brands'][0]['templates'][1]['tags'] === []);
$flat = TemplatesHelper::flatten($parsed['brands']);
$check('flatten: sorted by name, brand attached', $flat[0]['name'] === 'alpha' && $flat[1]['brand'] === 'vmt' && $flat[1]['brand_name'] === 'VMT');

$bundled = TemplatesHelper::parse(json_decode((string) file_get_contents(__DIR__ . '/../packages/com_csextensionmanager/admin/catalog/templates.json'), true));
$check('bundled list: 2 brands, 140+ templates, every one tagged', \count($bundled['brands']) === 2
    && TemplatesHelper::count($bundled['brands']) >= 140
    && array_filter(TemplatesHelper::flatten($bundled['brands']), static fn (array $t): bool => $t['tags'] === []) === []);

// --- documentation links in seed.json ------------------------------------
$seed     = json_decode((string) file_get_contents(__DIR__ . '/../packages/com_csextensionmanager/admin/catalog/seed.json'), true);
$docsUrls = array_merge(
    array_column($seed['items'], 'docs_url'),
    array_values($seed['docs_products']),
    array_values($seed['addon_docs']),
    [$seed['addon_docs_fallback']]
);
$check('docs links: every seed product has one', \count(array_filter(array_column($seed['items'], 'docs_url'))) === \count($seed['items']));
$check('docs links: all https on docs.cybersalt.com/extensions/', array_filter($docsUrls, static fn ($u): bool => !preg_match('#^https://docs\.cybersalt\.com/extensions/[a-z0-9-]+$#', (string) $u)) === []);
$check('docs links: add-on pages are mcp-for-* pages, fallback is MCP for J', array_filter($seed['addon_docs'], static fn ($u): bool => !str_contains($u, '/extensions/mcp-for-')) === []
    && $seed['addon_docs_fallback'] === 'https://docs.cybersalt.com/extensions/mcp-for-j');

// --- ProLinkHelper: is this Pro extension's feed linked? -------------------
$jk      = 'pkg_csnewsletterjackknife';
$seo     = 'csmcpforj4seo';
$anchor  = 'csmcpforjpro';
$ans     = static fn (array $a): array => ProLinkHelper::answer($a);
$decide  = static fn (string $el, ?array $a, array $own = []): string => ProLinkHelper::decide($el, $a, $own);

$check('linked: active for its own package', $decide($jk, $ans(['state' => 'active', 'extension_element' => $jk])) === ProLinkHelper::STATE_LINKED);
$check('linked: listed in entitled_elements (à-la-carte add-on, anchor lapsed)', $decide($seo, $ans(['state' => 'lapsed', 'extension_element' => $anchor, 'entitled_elements' => [$seo]])) === ProLinkHelper::STATE_LINKED);
$check('linked: element case ignored', $decide('PKG_X', $ans(['state' => 'active', 'extension_element' => 'pkg_x'])) === ProLinkHelper::STATE_LINKED);
$check('not linked: active, but for another package (the anchor on Jackknife)', $decide($jk, $ans(['state' => 'active', 'extension_element' => $anchor, 'entitled_elements' => [$seo]])) === ProLinkHelper::STATE_UNLINKED);
$check('not linked: not_a_member only gets free elements', $decide($jk, $ans(['state' => 'not_a_member', 'extension_element' => $jk, 'entitled_elements' => ['csmcpforjfree']])) === ProLinkHelper::STATE_DENIED);
$check('denied: its own package lapsed', $decide($jk, $ans(['state' => 'lapsed', 'extension_element' => $jk])) === ProLinkHelper::STATE_DENIED);
$check('denied: over the site limit', $decide($jk, $ans(['state' => 'over_limit', 'extension_element' => $jk])) === ProLinkHelper::STATE_DENIED);
$check('denied: add-on refused through the All-Access plan', $decide($seo, $ans(['state' => 'lapsed', 'extension_element' => $anchor]), [$anchor]) === ProLinkHelper::STATE_DENIED);
$check('unlinked: answer names no package (email_mismatch)', $decide($jk, $ans(['state' => 'email_mismatch'])) === ProLinkHelper::STATE_UNLINKED);
$check('unknown: store not asked / unreachable', $decide($jk, null) === ProLinkHelper::STATE_UNKNOWN);
$check('unknown: not an answer', $decide($jk, $ans(['message' => 'Not found'])) === ProLinkHelper::STATE_UNKNOWN);

// One Activate: the store lists every catalog's elements for the site's ID.
$check('one activate: anchor active + Jackknife listed = linked', $decide($jk, $ans(['state' => 'active', 'extension_element' => $anchor, 'entitled_elements' => [$seo, $jk, 'csvideoschema']])) === ProLinkHelper::STATE_LINKED);
$check('one activate: anchor lapsed but bought on its own = linked', $decide('csvideoschema', $ans(['state' => 'lapsed', 'extension_element' => $anchor, 'entitled_elements' => ['csvideoschema']])) === ProLinkHelper::STATE_LINKED);
$check('one activate: anchor active, product not listed = not linked', $decide('csautogallery', $ans(['state' => 'active', 'extension_element' => $anchor, 'entitled_elements' => [$seo, $jk]])) === ProLinkHelper::STATE_UNLINKED);
$check('one activate: scope all only when the store says so', $ans(['state' => 'active', 'entitlement_scope' => 'all'])['scope'] === 'all'
    && $ans(['state' => 'active'])['scope'] === 'catalog' && $ans(['state' => 'active', 'entitlement_scope' => '<b>'])['scope'] === 'catalog');
$check('refusal is not an answer: 429 body without a state, or an unknown state', $ans(['error' => 'Too many requests', 'rate_limit' => 'ip'])['ok'] === false
    && $ans(['state' => 'rate_limited'])['ok'] === false && $decide($jk, $ans(['state' => 'rate_limited'])) === ProLinkHelper::STATE_UNKNOWN);
$check('one activate: blacklisted answer never links, even if listed', $decide($jk, $ans(['state' => 'blacklisted', 'extension_element' => $anchor, 'entitled_elements' => [$jk]])) === ProLinkHelper::STATE_UNLINKED);

$a = $ans([
    'state' => 'Active', 'message' => '<b>Hi</b> &amp; welcome', 'renewal_url' => 'javascript:alert(1)',
    'signup_url' => 'https://www.cybersalt.com/plans', 'entitled_elements' => ['ok_el', 'bad el<', 7], 'extension_element' => '<x>',
]);
$check('answer: state normalised', $a['state'] === 'active');
$check('answer: message is plain text', $a['message'] === 'Hi & welcome');
$check('answer: only https links kept', $a['renewal_url'] === '' && $a['signup_url'] === 'https://www.cybersalt.com/plans');
$check('answer: odd elements dropped', $a['entitled_elements'] === ['ok_el'] && $a['extension_element'] === '');

$id1 = '20261125120000_example.com_0123456789abcdef:' . str_repeat('a', 64);
$id2 = '20261125120000_example.com_fedcba:' . str_repeat('b', 64);
$id3 = '20261125120000_example.com_abcdef:' . str_repeat('c', 64);
$feed = 'https://www.cybersalt.com/index.php?option=com_csreleasemanager&task=api.updatexml&format=raw&element=' . $jk;
$check('dlidsOn: from location and extra_query, once', ProLinkHelper::dlidsOn($feed . '&dlid=' . rawurlencode($id1), 'dlid=' . $id1) === [$id1]);
$check('dlidsOn: &amp; in the location', ProLinkHelper::dlidsOn(str_replace('&', '&amp;', $feed) . '&amp;dlid=' . $id2, '') === [$id2]);
$check('dlidsOn: extra_query (what Joomla downloads with) first', ProLinkHelper::dlidsOn($feed . '&dlid=' . $id1, 'dlid=' . $id2) === [$id2, $id1]);
$check('answer: an encoded tag is stripped too', $ans(['state' => 'lapsed', 'message' => '&lt;script&gt;x&lt;/script&gt;Renew'])['message'] === 'xRenew');
$check('dlidsOn: malformed IDs ignored', ProLinkHelper::dlidsOn($feed . '&dlid=abc', 'dlid=1:2') === []);

// Another Release Manager shop's update site (php-web-design.com's DataSafe Pro) keeps its own ID.
$otherShop = 'https://www.php-web-design.com/index.php?option=com_csreleasemanager&task=api.updatexml&format=raw&element=pkg_datasafepro&dlid=' . $id3;
$check('carriesAny: another shop\'s own ID is not ours', !ProLinkHelper::carriesAny($otherShop, 'dlid=' . $id3, [$id1, $id2]));
$check('carriesAny: our ID on another shop\'s URL is found', ProLinkHelper::carriesAny($otherShop . '&x=' . $id1, '', [$id1]));
$check('carriesAny: our ID in extra_query is found', ProLinkHelper::carriesAny($otherShop, 'dlid=' . $id2, [$id1, $id2]));
$check('carriesAny: nothing of ours, nothing found', !ProLinkHelper::carriesAny($otherShop, '', ['', $id1]));

// People who may view but not install see "t…@example.com", not the address.
$check('maskEmails: first letter and domain', DisplayHelper::maskEmails('Linked to tim.d@example.com today') === 'Linked to t…@example.com today');
$check('maskEmails: every address, text without one unchanged', DisplayHelper::maskEmails('a@b.co, c@d.org') === 'a…@b.co, c…@d.org' && DisplayHelper::maskEmails('no address') === 'no address');

$answers = [
    $id1 => $ans(['state' => 'active', 'extension_element' => $jk]),
    $id2 => $ans(['state' => 'active', 'extension_element' => $anchor]),
    $id3 => $ans(['state' => 'lapsed', 'extension_element' => $jk, 'message' => 'Expired.', 'renewal_url' => 'https://www.cybersalt.com/renew']),
];
$check('pick: its own working ID on the feed = linked', ProLinkHelper::pick($jk, [$id1], [$id2], $answers)['state'] === ProLinkHelper::STATE_LINKED);
$check('pick: the anchor on the feed, its own link off it = sync to its own', ProLinkHelper::pick($jk, [$id2], [$id1, $id2], $answers) === ['state' => ProLinkHelper::STATE_SYNC, 'dlid' => $id1, 'answer_state' => 'active', 'message' => '', 'renewal_url' => '', 'signup_url' => '']);
$p = ProLinkHelper::pick($jk, [$id3], [$id2], $answers);
$check('pick: refused for it = denied, with the store\'s message and renew link', $p['state'] === ProLinkHelper::STATE_DENIED && $p['message'] === 'Expired.' && $p['renewal_url'] === 'https://www.cybersalt.com/renew');
$check('pick: only an ID for something else = unlinked', ProLinkHelper::pick($jk, [$id2], [], $answers)['state'] === ProLinkHelper::STATE_UNLINKED);
$check('pick: nothing at all = unlinked', ProLinkHelper::pick($jk, [], [], $answers)['state'] === ProLinkHelper::STATE_UNLINKED);
$check('pick: an ID the store wasn\'t asked about = unknown (no false alarm)', ProLinkHelper::pick($jk, ['20261125120000_example.com_999999:' . str_repeat('d', 64)], [], $answers)['state'] === ProLinkHelper::STATE_UNKNOWN);
$check('pick: working beats refused', ProLinkHelper::pick($jk, [$id3, $id1], [], $answers)['state'] === ProLinkHelper::STATE_LINKED);

// --- An update keeps the admin's on/off choice (GitHub #1) ---------------
$on  = ['enabled' => 1, 'protected' => 0, 'locked' => 0];
$off = ['enabled' => 0, 'protected' => 0, 'locked' => 0];
$check('switchedBackOn: a part an install script switched on goes back off', InstallHelper::switchedBackOn([546 => 1, 547 => 0], [546 => $on, 547 => $on]) === [547]);
$check('switchedBackOn: a part the update switched off on purpose stays off', InstallHelper::switchedBackOn([548 => 1], [548 => $off]) === []);
$check('switchedBackOn: nothing changed, nothing to do', InstallHelper::switchedBackOn([546 => 1, 547 => 0], [546 => $on, 547 => $off]) === []);
$check('switchedBackOn: a part the update removed or added is left alone', InstallHelper::switchedBackOn([549 => 0], [550 => $on]) === []);
$check('switchedBackOn: protected or locked rows are never touched', InstallHelper::switchedBackOn([551 => 0, 552 => 0], [551 => ['protected' => 1] + $on, 552 => ['locked' => 1] + $on]) === []);

// --- 0.2.1: the activation leaves the component params ----------------------
$old = [
    'download_id' => '', 'use_mcpforj_activation' => 1, 'health_dismissed' => '[]',
    'account_installation_id' => '20261020120000_www.example.com_a1b2c3', 'account_email' => 'a@example.com',
    'account_email_hash' => str_repeat('a', 64), 'account_status' => 'active', 'account_entitled' => '["pkg_x","csmcpforjjce"]',
    'account_verified_at' => '2026-12-01 10:00:00',
];
$m = AccountHelper::paramsToMove($old);
$check('paramsToMove: every account_* value moves, entitled becomes a list', $m !== null && $m['values']['installation_id'] === '20261020120000_www.example.com_a1b2c3' && $m['values']['entitled'] === ['pkg_x', 'csmcpforjjce'] && $m['values']['status'] === 'active');
$check('paramsToMove: the moved keys and the empty Options box are removed, other params stay', $m !== null && \in_array('account_email_hash', $m['remove'], true) && \in_array('download_id', $m['remove'], true) && !\in_array('use_mcpforj_activation', $m['remove'], true) && !\in_array('health_dismissed', $m['remove'], true));
$check('paramsToMove: an empty box alone moves nothing (every Options save writes it)', AccountHelper::paramsToMove(['download_id' => '', 'cache_hours' => 6]) === null);
$check('paramsToMove: nothing to move', AccountHelper::paramsToMove(['cache_hours' => 6]) === null);
$typed = AccountHelper::paramsToMove(['download_id' => '  20261020120000_www.example.com_a1b2c3:' . str_repeat('b', 64) . ' ']);
$check('paramsToMove: a typed ID moves (trimmed) and leaves the params', $typed !== null && $typed['values'] === ['manual' => '20261020120000_www.example.com_a1b2c3:' . str_repeat('b', 64)] && $typed['remove'] === ['download_id']);
$check('paramsToMove: a broken entitled list becomes empty', AccountHelper::paramsToMove(['account_entitled' => '{oops'])['values']['entitled'] === []);

$check('mergeKeepingFilled: an empty value never replaces a filled one', AccountHelper::mergeKeepingFilled(['installation_id' => 'abc', 'entitled' => ['x']], ['installation_id' => '', 'entitled' => []]) === ['installation_id' => 'abc', 'entitled' => ['x']]);
$check('mergeKeepingFilled: filled values replace, new keys are added', AccountHelper::mergeKeepingFilled(['status' => 'lapsed'], ['status' => 'active', 'email' => 'a@example.com', 'message' => '']) === ['status' => 'active', 'email' => 'a@example.com', 'message' => '']);

echo "\n{$count} checks, {$failures} failed\n";

exit($failures === 0 ? 0 : 1);
