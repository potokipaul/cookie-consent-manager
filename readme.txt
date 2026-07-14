=== Cookie Consent Manager ===
Contributors: potokipaul
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later

Core consent engine: granular categories, automatic + manual third-party
script blocking, consent logging, and Google Consent Mode v2 support.

== What's in this MVP ==

* Banner with Accept All / Reject Non-Essential / Customize (per-category
  toggles for Preferences, Analytics, Marketing — Necessary is always on).
* Google Consent Mode v2: default-denied state fires before any tag can
  load; updates to granted/denied per category the moment the visitor
  decides, and again silently on repeat visits.
* Automatic script blocking: a built-in list of common tracker domains
  (Google tags, Meta Pixel, ad networks, Hotjar, Clarity, TikTok/Pinterest
  pixels, etc.) is matched against every <script> tag in the rendered page
  and made inert until the matching category is accepted. Editable from
  Settings > Cookie Consent.
* Manual script blocking: for scripts you enqueue yourself via
  wp_enqueue_script(), map the handle to a category in Settings and this
  plugin blocks it the same way.
* Consent logging: every decision is stored with a timestamp, the
  categories accepted, the consent method, the policy version shown, and
  a salted hash of an *anonymized* IP (last octet zeroed before hashing —
  never stores a reversible IP). Viewable at Settings > Cookie Consent >
  View consent log.
* Basic appearance controls: position, background/text/accent color,
  all button and message text.

== Security (0.1.1) ==

* CSV export now neutralizes formula-injection payloads (CWE-1236) —
  page_url, user_agent and policy_version are visitor-controlled fields;
  a cell starting with =, +, -, @, tab, or CR is now prefixed with a
  quote so spreadsheet apps read it as text, not a formula.
* The consent-logging REST endpoint is rate-limited (20 requests per
  10 minutes per IP) to prevent scripted flooding of the audit log.
* Region/IP-forwarding headers (CF-IPCountry, CF-Connecting-IP,
  X-Forwarded-For, etc.) are no longer trusted by default. Enable
  "This site is proxied through Cloudflare…" under Settings > Cookie
  Consent > Region Detection only if that's actually true — otherwise
  a visitor hitting the origin directly could set those headers
  themselves and fake their IP/region in the log.
* policy_version and page_url are now length-capped before insert to
  match their DB columns.

== NOT in this MVP (planned next phases) ==

* Geo-targeting (stricter opt-in banner for EU/UK/Quebec/Nigeria vs.
  opt-out/GPC handling for US) — the `region` column already exists in
  the log table and the REST payload, just not populated yet.
* Automated periodic cookie scanning / auto-categorization.
* Auto-generated, auto-updating Cookie & Privacy Policy pages.
* Full multilingual (WPML/Polylang hook-in) and a formal WCAG audit
  (current banner has keyboard-operable controls, visible focus states,
  and aria-live/aria-label, but hasn't been screen-reader tested end to
  end).

== Developer notes ==

**Wiring up a "Manage Cookies" link** (footer, privacy page, etc.):

	<a href="#" onclick="ccmConsent.openPreferences();return false;">Manage Cookies</a>

**Checking consent in your own JS:**

	if (window.ccmConsent.hasConsent('analytics')) { ... }
	document.addEventListener('ccmConsentUpdated', function (e) {
		console.log(e.detail.categories);
	});

**Blocking an inline third-party snippet you print from PHP:**

	echo CCM_Script_Blocker::wrap_inline( $facebook_pixel_html, 'marketing' );

**Blocking a script you enqueue normally:** register the handle under
Settings > Cookie Consent > Manual Script Mapping — no code needed.

== Known limitation: GTM containers ==

The automatic blocker matches script *tags present in the server-rendered
HTML*. If you let the GTM container script itself through unblocked, any
tag it injects internally after loading (which happens dynamically, not
as HTML) won't be caught by this scanner — for those, Consent Mode v2 is
the real safety net, since GA4/Ads tags loaded via GTM respect the
consent signal on their own. If you'd rather hard-block the GTM container
too, its default pattern is included in Settings but can be removed if it
ends up blocking necessary tags configured inside it.
