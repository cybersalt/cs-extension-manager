# Changelog

All notable changes to Cybersalt Extensions Manager are documented here. Only released versions are listed, plus the version in progress. People whose ideas or reports shaped a change are credited on that entry.

## [0.2.1] - 2026-12-17

### 🔍 Security
- **The Options page no longer carries the site's activation or download ID.** The activation (its email, its download ID and what cybersalt.com last said about it) moves out of the component's settings into the Extensions Manager's own table when you update, so it's no longer in the Options page's code for anyone who may open Options to read. A download ID you paste in Options is moved there too: the box stays empty afterwards and only shows the last four characters of the saved one. Leave it empty to keep that one, paste a new one to replace it, or click **Deactivate** on the Cybersalt account card to remove it (the card now offers Deactivate for a pasted ID as well, including one that isn't a valid download ID, and asks before removing it). If the move can't be done yet, the Options page says so before you save. Translated into all 16 other languages.

### 🔧 Improvements
- **Updates keep an extension switched off when you switched it off.** Updating, reinstalling or rolling back an extension used to switch it back on whenever its own installer switched itself on (every MCP for J add-on did, and MCP for J's package switched its own parts back on). The Extensions Manager now notes the on/off state of the extension and each part of a package just before it installs, and switches back off anything the installer switched on. Something an update switches off on purpose stays off, and Joomla's own protected extensions are never touched. Each one kept off gets its own line in the History. Reported on GitHub (#1).
- Installing from the command line (`php cli/joomla.php extension:install`) no longer fails when Debug System is on. The install message is shown only in the administrator.

## [0.2.0] - 2026-12-15

Ideas from Tim's live stream, 25 November 2026.

### 🚀 New
- **Security releases stand out.** When an update for an installed extension is a security release, or skips past one, it's marked in red everywhere it shows: first under Needs attention on the Dashboard, with an **Install security updates** button and a red Extensions tile; a red alert and a **Security update** badge on the Extensions screen, which sorts them first and can filter to them; a Problem on the Health Check with the update button; the Home dashboard's quick icon; and the release email, which says so in its subject and lists them first. Each one shows how severe it is (Low, Medium, High or Critical) and which security releases the update brings. The store already marks security releases in its update feeds, so nothing changes there.
- **The Health Check suggests MCP for J add-ons** for extensions already on the site, once MCP for J is installed: "Good to know" notes with the add-on's Install button (or Get it, for a Pro add-on the site doesn't have yet) and its documentation. Each one can be hidden like the other notes.
- **Rate us on the JED.** Each installed Cybersalt extension with a listing on the Joomla Extensions Directory has a "Rate us on the JED" link in its row, which opens its listing at the reviews. The Dashboard asks once for a rating of the Extensions Manager itself; close it, or use it, and it stays away in that browser.
- **Activate each Pro extension with your email.** Free extensions keep updating with no account. A Pro extension now gets updates once it's activated on the site with the email of a cybersalt.com membership that includes it, and each one can use its own email. One that isn't activated shows an **Activate** button in its row, under Needs attention on the Dashboard and as a Problem on the Health Check (for an MCP for J add-on it opens MCP for J's own activation, which looks after the add-ons' updates). Enter the email (one already used on the site is filled in) and the manager registers the site for that extension with cybersalt.com; when the membership includes it, its updates come through straight away, and its own "Link your account" screen shows it linked too (Newsletter Jackknife, CS Hosting Bridge, Menu Conditions, Google Reviews, Video Schema, Auto Gallery). When it doesn't, you see what cybersalt.com said with **Renew** and **See plans** buttons, and the Health Check keeps that as a Warning until it's sorted. Each activation goes in the History and Joomla's User Actions Log.
- **One address activates everything it has a licence for.** Once the site is activated with a cybersalt.com email (on the account card, or in MCP for J), the Extensions Manager unlocks every installed Pro extension that email has a licence for: straight away when you activate here, by itself the next time someone allowed to install extensions opens it after an activation made in MCP for J, and with **Put the ID on all update sites** for an activation from an earlier version or a pasted download ID (the Dashboard reminds you). Each one gets the download ID on its update site, and an extension with its own "Link your account" screen (Release Manager's too, now) is registered with the same email, so that screen shows its own licence: an expired one shows as expired and stops updating. One the email has no licence for isn't activated; it's listed as not included, with Renew and See plans. One that already has a working link of its own keeps it. MCP for J add-ons stay with MCP for J. Unlocking takes the right to install extensions. Needs Cybersalt Release Manager 1.19.0 or later on the store.
- **File check on the Dashboard.** Each build now carries a list of every file it installs, with its size and checksum. If an update didn't finish (Joomla doesn't roll back, and security software on some servers can stop the installer halfway, leaving a file empty), the Dashboard shows a red "Installation incomplete" alert naming the files, or a yellow one when files were changed; install the same package again to repair it. It covers the component and all three plugins, and stays quiet when everything matches.
- **Support screen.** A new Support entry (section bar, Joomla's side menu, a Dashboard toolbar button and the "Need a hand?" panel) opens a form that emails your message to the support address in Options → Support through the site's own mail, with the site details support needs listed on the screen so you see exactly what goes (no IP addresses, email addresses or download IDs). You can add the 10 newest warnings and errors from the History. If the site can't send mail, the full text is shown for you to copy.

### 🔧 Improvements
- **No sideways scrolling on phones** on the Extensions and History screens: the table's hidden screen-reader labels no longer make the whole page wider than the screen.
- **One row open at a time** on the Extensions screen: opening an extension's details closes the one that was open, and the row you clicked stays where it was.
- **Pro add-ons link to the developer** of the extension they need ("Events Booking by Ossolution / JoomDonation"), in the row and in its details, and the Health Check's "nothing to work with" note gets a Get button for it.
- **One Clear button clears every filter.** The browser's own × in the search box only emptied the text and left the dropdowns set, so it's gone; the Clear button next to the box resets the text, the dropdowns, the switch and a filter left in the address. The Templates screen's Clear moves next to its search box too.
- **A Pro extension linked on its own screen counts as linked.** The Health Check said "no download ID" for a Pro extension that was linked through its own "Link your account" screen whenever the manager itself wasn't activated. It now asks cybersalt.com whether the ID on each extension's update site works for that extension (once a day, and never shown as a problem when cybersalt.com can't be reached).
- **"Add the download ID" no longer replaces an extension's own link.** It used to put the manager's ID on every Cybersalt update site, over an extension's own working one, and deactivating the manager took every ID off, its own included. An ID that works for its extension is now left alone, and one we know nothing about isn't touched.
- Updates and repairs of a Pro extension download with that extension's own ID when it has one.
- **History: a filter for every column.** New From date / To date (whole days in your own time zone), Version (the version before or after, so "1.2" finds 1.2.0 and 1.2.10 but not 1.20.0), Message contains, and Took at least / at most (milliseconds). A date that isn't a real date is dropped instead of breaking the screen.
- **Fits on a phone.** The long page titles ("Cybersalt — Extensions Manager — Health Check") wrap instead of pushing the page sideways, and the History table scrolls inside its own box.
- Everything new in this release is translated into all 16 other languages the Extensions Manager ships with, including the file-check alert.

### 🔍 Security
- New site registrations use 64 random bits in their installation id (was 24), like the other Cybersalt extensions; that part is the download ID's only secret. Existing ids are kept.
- **Email addresses are blurred on screen** so they aren't shown by accident in a screen share or a recorded video: your account email, the email filled in the Activate box, cybersalt.com's answers that name an email (rows, Dashboard, Health Check) and History messages. Hold the mouse over one for a few seconds (a countdown shows) or click it to see it; it blurs again by itself. Switch it off or change the timings in Options → Privacy. Copying is unaffected.
- **The Download ID box in Options shows dots** until you click its eye button, like a password box.
- People who may view the Extensions Manager but not install extensions see email addresses shortened (t…@example.com) in the History (whose search then leaves messages out), its CSV and text exports, the Health Check and the release-email line.
- The Support form sends at most one message a minute, leaves email addresses out of the History lines it attaches, and shows those lines before you send.
- Renew and See plans links from cybersalt.com only go to cybersalt.com, and links to other developers' websites must use https.

### 🧰 Behind the scenes
- The build checks now run on every branch pushed to GitHub, and the Joomla Brain guide the project follows is up to date.
- The copy of the template list that ships with the Extensions Manager (used when cybersalt.com can't be reached) is refreshed: 153 templates and 11 template types, Churches included.

## [0.1.2] - 2026-11-19

### 🔧 Improvements
- **New name: Cybersalt Extensions Manager** (was Cybersalt Extension Manager), ready for its Joomla Extensions Directory listing. Only the name you see has changed: the menu, page titles, plugins, scheduled task and emails use the new name in all 17 languages. Updating from 0.1.0 or 0.1.1 keeps your settings, history and download ID. The update also renames the update site and the release-email scheduled task, which Joomla would otherwise leave under the old name.

## [0.1.1] - 2026-11-19

### 🚀 New
- **A documentation button in every row.** Each extension on the Extensions screen (and each item under "Needs attention" on the Dashboard) now has a book button beside its main action that opens its page on docs.cybersalt.com in a new tab. It has a tooltip and a screen-reader label naming the extension, "Documentation for <name> (opens in a new tab)". The Documentation entry in the More menu stays.

### 🔧 Improvements
- **Documentation links filled in for every Cybersalt extension that has a docs page**: Extensions Manager, Page Protector, Edge Cache Marker, Articles Module Maxxed, Remove Sample Data, Release Manager and Related Articles join the ones that already had one. An extension with no page gets no button.
- **MCP add-ons link to their own manual** when docs.cybersalt.com has one (AcyMailing, Akeeba Backup, Community Builder, Convert Forms, Gantry 5, J2Commerce, JCE, JComment, JComments, jDownloads, Override Checker, SP Page Builder, StageIt, VirtueMart and YOOtheme Pro) instead of all pointing at the MCP for J page, which stays the fallback for the rest. A link supplied by the store takes priority over the bundled ones.
- The cached catalog is rebuilt once after updating, so the new buttons show straight away.

## [0.1.0] - 2026-11-13

First public release.

### 🚀 New
- **Dashboard.** The manager opens on a dashboard: Extensions, Templates, Health Check and History tiles, what needs updating (with Update all), recent activity, your Cybersalt account, and a few templates that change each day. A section bar at the top of every screen gets you anywhere in one click, and the same entries are in Joomla's side menu.
- **Every Cybersalt extension in one place.** The Extensions screen lists every Cybersalt extension and MCP for J add-on with what's installed here, the latest version, its release date and whether it's free or Pro. One row per extension, sortable by name, status, installed version or release date, with search, filters (status, kind, licence, "only add-ons for extensions on this site") and clickable counts. Click a row to open its details: the full description, the package's parts with on/off switches, and notes.
- **One-click install, update, repair and reinstall**, one at a time or in bulk. Tick rows (or every row the filters show) and use **Install / update selected**, **Reinstall selected** or **Uninstall selected**; each button counts only the rows it applies to. A progress window shows each item live, gives the reason when one fails, and carries on with the rest.
- **Dependencies handled.** Installing an MCP add-on installs CS MCP for J first when it isn't there, add-ons are uninstalled before what they depend on, and uninstalling MCP for J warns which add-ons would stop working.
- **Downloads are checked before installing.** Only https downloads from the Cybersalt store are accepted, the latest release is checked against the SHA-256 checksum in the update feed, and the zip has to contain the extension that was asked for.
- **What's new since your version.** The changelog window highlights every release newer than the one installed, and can install any earlier release to roll back.
- **Compatibility checked first.** Updates this site's Joomla or PHP version can't run are flagged and not offered.
- **Switch parts on and off** from an extension's details. The result shows right beside the switch: no page reload, no jump when you're scrolled down.
- **Health Check with one-click fixes**: missing, switched-off, duplicate, wrong or orphaned update sites; a missing download ID on Pro update sites; half-installed packages; package parts installed without their package (so they never get updates); disabled parts; add-ons without MCP for J or without the extension they're for (with an Uninstall button); updates Joomla still lists after they were installed; a lapsed membership; and the store not answering. "Fix all" repairs the update-site bookkeeping in one go. The Health Check tile is green with nothing to look at, yellow for warnings or notes, and red for real problems.
- **Hide a "Good to know" note** you don't need, such as a part you switched off on purpose. Hidden notes leave the counts and Fix all, and can be shown again from the bottom of the Health Check.
- **Templates.** A Templates screen shows the Joomla templates from Energize Themes and VirtueMart Templates: a thumbnail, who each one is for, the Joomla versions and shop extension it supports, a live demo and its details page. Filter by type (the same template types the two sites use), template site, Joomla version and shop, search, and sort. The list comes from cybersalt.com and is rebuilt every night from both sites, so a new template appears without an Extensions Manager update; a copy ships with the extension in case cybersalt.com can't be reached. Nothing is installed from here. (Idea from Bjørn Ove Bremnes.)
- **Pro extensions**: activate the site with your cybersalt.com account email, paste a download ID in Options, or reuse MCP for J's existing Pro activation automatically. The download ID is written onto every Cybersalt update site, so Joomla's own System → Update screen can download Pro updates too, and an installer plugin adds it back if update sites are rebuilt.
- **Home Dashboard quick icon** with the number of Cybersalt updates, fetched after the dashboard loads so it never slows it down.
- **Release emails, opt-in.** "Email me about new releases" switches on a daily scheduled check that emails you when something new is out (off until you ask). The same task can also install updates automatically, limited to patch releases, patch and minor releases, or all. Extensions can be excluded from automatic updates; the Extensions Manager never updates itself from a task.
- **History**: every install, update, rollback, uninstall, enable/disable, health fix, update check and email, with filters for every column, CSV download, a text dump for support, delete and clear all. Installs, updates and uninstalls also go to Joomla's User Actions Log.
- Options: download ID, MCP for J activation reuse, how often to check, which MCP add-ons to show, beta releases, timeout, email recipients, auto-update exclusions, history retention, support contact details and permissions (view / install / fix).
- **17 languages**: English, Czech, Dutch, French, German, Greek, Italian, Japanese, Norwegian (Bokmål and Nynorsk), Polish, Portuguese (Brazil), Russian, Simplified Chinese, Spanish, Swedish and Turkish.

### 🔍 Security
- Packages are only installed from cybersalt.com, over https, and nothing is installed when the latest release can't be checked with the store first.
- The store address can't be changed from Options, so permission to change Options never becomes permission to choose what gets installed.
- Every action checks the form token and a permission (view / install / fix); installing also needs access to Joomla's own Extensions Manager.
