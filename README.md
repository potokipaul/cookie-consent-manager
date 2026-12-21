# Cookie Consent Manager by Paul Potoki

A WordPress cookie consent engine: granular consent categories, automatic
script and embed blocking, an audit-ready consent log, and Google Consent
Mode v2 support.

## Features (v1.1.2)

- **Banner**: Accept All / Reject / Customize, with Accept and Reject styled
  identically. It renders in a Shadow DOM so theme CSS can't touch it, and
  adapts to phones with full-width stacked buttons.
- **Change or withdraw consent at any time** through a floating cookie
  settings button, the `[cocoman_manage_cookies]` shortcode, or any link to
  `#cocoman-preferences`. Withdrawing a category deletes its known cookies and
  reloads the page.
- **Consent duration** defaults to 3 months from the decision, after which
  visitors are asked again.
- **Google Consent Mode v2**: denied by default; returning visitors'
  choices are applied before any tag loads.
- **Automatic script blocking** with an editable pattern list. It runs
  safely on large pages and leaves JSON-LD and data scripts alone.
- **Embed blocking**: YouTube, Vimeo, Maps and similar embeds show an
  "Allow and load" placeholder until allowed.
- **Manual script mapping** for `wp_enqueue_script()` handles.
- **Consent log** with stats, filters, streaming CSV export (with
  formula-injection protection) and optional retention clean-up. IPs are
  stored only as salted hashes of anonymised addresses.
- **Admin dashboard** with its own menu, tabbed settings, a live banner
  preview (desktop and mobile), and a responsive layout.

See `readme.txt` for developer notes, known limitations and the full
changelog.

## Before going live

Banner copy and category descriptions are starting points, not legal text.
Confirm the wording and region-specific requirements (opt-in vs. opt-out)
with whoever owns the site before launch. On a site behind Cloudflare, set
**Advanced → Visitor IP address → Cloudflare**.

## Development

Requires Node.js and PHP on the command line. Run `npm install` once.

| Command | What it does |
| --- | --- |
| `npm run build` | Minifies the head engine, regenerates the translation template and runs the build check |
| `npm run check` | Fails if the minified engine is missing, empty, stale, unparseable or could break its inline `<script>` |
| `npm test` | Runs the PHP tests in `tests/` (no WordPress or Composer needed), then the browser tests of the head engine in jsdom |
| `npm run package` | Runs the build and the tests, then writes `dist/cookie-consent-manager-<version>.zip` |

After editing `assets/js/cocoman-early.js`, run `npm run build`. The site
uses the minified copy unless `SCRIPT_DEBUG` is on. Always release from
`npm run package`: it leaves out the development files listed in
`.distignore`.

## License

GPLv2 or later. See [LICENSE](LICENSE).
