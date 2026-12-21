=== Cookie Consent Manager by Paul Potoki ===
Contributors: potokipaul
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.2
License: GPLv2 or later

Cookie consent engine: granular categories, automatic script and embed
blocking, an audit-ready consent log, and Google Consent Mode v2.

== Features ==

* Banner with Accept All / Reject / Customize. Accept and Reject are
  styled identically so refusing is as easy as accepting. Four layouts
  (bottom bar, top bar, bottom-left card, bottom-right card); on phones
  every layout becomes a full-width panel with large stacked buttons.
* Per-category toggles (Preferences, Analytics, Marketing — Necessary is
  always on), with editable labels and descriptions. Hidden categories
  are never granted, not even by "Accept All".
* Floating "Cookie settings" button (on by default) so visitors can
  change or withdraw consent at any time, plus a [cocoman_manage_cookies]
  shortcode and any link to #cocoman-preferences.
* Withdrawing a category deletes that category's known first-party
  cookies and reloads the page so already-running trackers stop.
* Consent lasts a fixed period from when the visitor decided (default
  3 months; 1/3/6/12 months selectable), then they are asked again.
* Google Consent Mode v2: denied by default before any tag loads;
  returning visitors' choices are applied immediately in the page head.
* Automatic script blocking (editable pattern list) for trackers however
  they were added — enqueue, theme header, widget or page builder.
* Embed blocking: YouTube, Vimeo, Maps, Spotify and similar iframes show
  a placeholder with an "Allow and load" button until allowed.
* Manual mapping of wp_enqueue_script() handles to categories (the
  handle's inline before/after code is held back with it).
* Consent log with stats, filters, pagination and streaming CSV export;
  optional automatic retention clean-up.
* Modern admin: its own Cookie Consent menu, tabbed settings, live
  banner preview (desktop and mobile), sticky save bar, responsive down
  to phone width.

== Developer notes ==

**"Cookie settings" link** — any of these opens the preferences panel:

	[cocoman_manage_cookies label="Cookie settings"]
	<a href="#cocoman-preferences">Cookie settings</a>
	<button data-cocoman-open>Cookie settings</button>

**Checking consent in JavaScript:**

	cocomanConsent.hasConsent('analytics');   // true / false
	cocomanConsent.getConsent();              // object or null
	cocomanConsent.openPreferences();
	document.addEventListener('cocomanConsentUpdated', function (e) {
		console.log(e.detail.categories, e.detail.method);
	});

**Printing a third-party snippet from PHP that waits for consent** — pass
the full HTML snippet (e.g. the Meta Pixel code including its <script>
and <noscript>) or bare JavaScript:

	echo Cocoman_Script_Blocker::wrap_inline( $pixel_html, 'marketing' );

**Never block a particular script:** add `data-cocoman-ignore` to its tag.

**Filters:** `cocoman_should_run` (return false to disable consent
handling on a request), `cocoman_cloudflare_ip_ranges`,
`cocoman_buffer_priority` (when the script/embed blocker filters the page;
default PHP_INT_MAX, i.e. before other output filters),
`cocoman_rate_limit` and `cocoman_rate_window` (consent-log rate limit per
visitor IPv4 address or IPv6 /64 network; default 60 per 600 seconds). **Action:** `cocoman_purge_caches` (fires once after the
upgrade from 1.0.x so a host/theme can purge its own cache).

== Known limitations ==

* The automatic blockers only see tags present in the server-rendered
  HTML. Tags injected later by JavaScript — e.g. inside a Google Tag
  Manager container, or video widgets that build their iframe in JS —
  are not caught. For GTM, Consent Mode v2 is the safety net (GA4/Ads
  tags respect it); if you block the GTM container itself, everything in
  it waits for consent.
* Cookies set on other companies' domains (e.g. facebook.com) can't be
  deleted by any website; only first-party cookies are cleaned up.
* The head engine is printed inline. If a caching/optimisation plugin
  still delays or combines it, exclude scripts with the ids
  `cocoman-config`, `cocoman-engine` and `cocoman-banner-js`.

== Changelog ==

= 1.1.2 =
Fixes
* Critical: sites updating straight from 0.1.x to 1.1.x showed an empty
  Consent Log. The old log table has no created_at_utc column, so
  copying it to the new table failed and kept failing. No entries were
  lost: they stayed in the old wp_ccm_consent_logs table. The copy now
  uses only the columns the old table has, and sites stuck on 1.1.0 or
  1.1.1 finish it automatically after updating.
* After a stuck log copy succeeded on a later attempt, the upgrade kept
  re-running on every request. It now completes normally.
* If the old log can't be copied, administrators now see a notice with
  the number of entries waiting and the database error, instead of an
  empty log with no explanation.

= 1.1.1 =
Security
* Fixed a stored cross-site scripting issue (XSS). For returning visitors
  who had given consent, the consent engine would turn any element with
  a data-cocoman-category / data-ccm-category attribute into a running
  script. WordPress lets Authors and Contributors (who can't add
  scripts) put such attributes in post content, so they could run
  JavaScript in the browsers of visitors and administrators. Only
  <script type="text/plain"> and <iframe> tags are restored now.
* A restored embed can no longer be given a javascript: address
  disguised with whitespace or control characters (e.g. "java<tab>script:").
* The consent-log rate limit now counts each IPv6 /64 network as one
  visitor, so it can't be bypassed by rotating through IPv6 addresses.
* Hardened the HTML filter in the admin banner preview.

Fixes
* Critical: on sites without SCRIPT_DEBUG the consent engine was never
  printed, because the minified copy shipped empty. Visitors saw no
  banner, and trackers and embeds stayed blocked for everyone. The
  minified engine is now built properly, and the plugin falls back to
  the readable copy whenever the minified file is missing or empty.
* The consent log no longer accepts a policy version newer than the
  site has published. An older version reported by a cached page is
  still recorded as shown.
* Logged page addresses are stored with a lower-case host.
* Compatibility with optimisation plugins (found testing with
  Autoptimize). With "aggregate JS" on, trackers were merged into the
  combined file before they could be blocked, so they ran without
  consent. With HTML optimisation on, the consent engine was cut apart
  (no banner at all). Blocking now runs before other output filters, and
  the engine contains no HTML markup an optimiser could mistake for page
  structure. The priority is filterable: cocoman_buffer_priority.
* Upgrading from 1.0.x / 0.1.x no longer bumps the policy version, so
  visitors who already chose really aren't asked again.
* Saving settings when the settings row was missing from the database
  (e.g. removed by a clean-up plugin) emptied every blocking pattern,
  script mapping and cookie list. Saving now gives the same result
  however often WordPress runs the sanitiser.
* Old Settings → Cookie Consent links from 0.1.x showed "Cannot load"
  instead of redirecting to the new pages.

Changed
* Consent-log rate limit raised from 20 to 60 decisions per IP every
  10 minutes, so offices, schools and mobile networks that share one
  address don't lose log entries. Still adjustable with the
  cocoman_rate_limit filter.
* Script Blocking now explains how Google Tag Manager is handled and
  what to do about tags in a container that don't support Consent Mode.
* "Visit plugin site" now links to the plugin's page at
  potokipaul.com/portfolio/cookie-consent-manager/ and opens in a new tab.

New
* Translation template (languages/cookie-consent-manager.pot).
* Development tooling, which is not shipped in the plugin: build, build
  check, tests and a packaging command. See "Development" in README.md.

= 1.1.0 =
Renamed
* The plugin is now "Cookie Consent Manager by Paul Potoki". The code
  prefix changed from "ccm" to "cocoman" (functions, classes, settings,
  database table, cookie, shortcode, REST route, JS API).
* Updating from 1.0.x migrates everything automatically: settings,
  every consent log entry and the policy version. Visitors who already
  chose are not asked again; their choice is carried over to the new
  cookie with its original date.
* The old names keep working: [ccm_manage_cookies], #ccm-preferences
  links, data-ccm-ignore / data-ccm-open, ccmConsent and the
  ccmConsentUpdated event, CCM_Script_Blocker::wrap_inline(), the
  ccm_should_run / ccm_cloudflare_ip_ranges filters, old admin URLs, and
  pages still sitting in a page cache.
* After the update, common page caches (WP Rocket, W3 Total Cache, WP
  Super Cache, LiteSpeed, WP Fastest Cache, SiteGround, Autoptimize) are
  purged automatically, and a one-time notice reminds you to purge any
  host or CDN cache.

New
* Full-width banner: on the top and bottom bars the message sits on the
  left and the buttons on the right, edge to edge. Appearance → Content
  width can switch back to a centred column.

Security
* Consent logging endpoint: strict schema for every field (rejects
  malformed IDs, unknown categories, non-boolean values, unknown methods
  and odd policy versions), 4 KB request limit, filterable rate limit.
* Logged page addresses keep only the path: query strings and #fragments
  (which can hold e-mails or tokens) are dropped, and addresses on other
  sites are discarded.
* The banner message now allows only links and basic emphasis (no
  images, forms, iframes, styles or event handlers), checked on save and
  again on output.
* Suggested text added to Settings → Privacy → Policy Guide describing
  exactly what the plugin stores.
* CSV export ready for PHP 8.4; error suppression removed.

= 1.0.0 =
Fixes
* Manual script mapping blocked the wrong tag when the script had inline
  "before" code or translations, leaving the real tracker unable to run
  even after consent. Only the handle's own tags are now blocked.
* wrap_inline() produced nested, broken <script> tags when given a full
  HTML snippet as the documentation showed. It now accepts both.
* The automatic blocker could return a blank page when a page contained
  a very large inline script (regex backtrack limit). It now uses a
  linear scanner and always falls back to the original HTML.
* Cloudflare sites without the proxy option on had consent logging
  rate-limited for everyone. IP source is now an explicit setting
  (Direct / Cloudflare / Other proxy); Cloudflare's header is only
  trusted when the request really comes from Cloudflare, and the
  rightmost X-Forwarded-For entry is used for other proxies.
* Restored scripts now run in their original order, start during page
  load for returning visitors (and still see DOMContentLoaded), and
  Google receives the consent update before any tag loads.
* JSON-LD, JSON config and template scripts are never touched; module
  scripts keep type="module" when restored.
* Accept All no longer grants categories hidden from the banner.
* The consent cookie no longer renews itself on every visit; consent
  expires a fixed time after the decision.
* The policy version now also bumps when visible categories, their
  labels/descriptions or legal links change (not on pattern edits), and
  a "Re-prompt all visitors" button was added. Versions stay in the
  "2.0" form instead of becoming "2".
* Banner no longer steals keyboard focus on page load; Escape closes the
  preferences panel; switches have proper roles and labels.
* PHP 8.1+ deprecation notice from the hidden log page removed.
* Log pagination uses compact page links; the CSV export streams in
  batches and includes a UTF-8 BOM for Excel.
* New log entries are stored in UTC. Entries written by 0.1.x are kept
  exactly as recorded and converted correctly when shown or exported.
* IPv6 addresses are anonymised correctly (compressed notation was
  mishandled). Hashes for IPv6 visitors therefore differ from 0.1.x.
* Database upgrades now run automatically after updating the plugin, and
  multisite network activation installs every site.

New
* Floating cookie settings button, shortcode and #ccm-preferences links.
* Cookie clean-up and page reload on withdrawal.
* Embed (iframe) blocking with placeholders.
* Consent duration setting (default 3 months).
* Editable category labels and descriptions; all banner strings are
  translatable.
* Log retention setting with a daily clean-up task.
* Warnings when a blocking rule points at a hidden category, or when the
  site is behind Cloudflare but the IP source isn't set to Cloudflare.
* New admin UI: top-level menu, tabs, live preview, responsive layout.
  Old Settings → Cookie Consent links redirect automatically.

= 0.1.1 =
* CSV formula-injection protection, REST rate limiting, proxy headers off
  by default, length caps on logged fields.
