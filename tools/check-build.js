/*
 * Release check: fails (exit 1) if the files the plugin ships are not
 * ready. Run with `npm run check` (also part of `npm run build`).
 *
 * The head engine is printed inline in a <script> element, and in
 * production the minified copy is used. An empty or stale minified file
 * used to mean no banner at all and trackers blocked forever.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const root = path.resolve(__dirname, '..');
const src = path.join(root, 'assets/js/cocoman-early.js');
const min = path.join(root, 'assets/js/cocoman-early.min.js');
const pot = path.join(root, 'languages/cookie-consent-manager.pot');

const errors = [];
const LANDMARKS = /<\s*\/?\s*(?:script|style|head|body|html|title|meta|link|noscript|base)\b|<!--|<!doctype/i;

function check(file, label) {
	if (!fs.existsSync(file)) {
		errors.push(label + ' is missing: ' + path.relative(root, file));
		return null;
	}
	const code = fs.readFileSync(file, 'utf8');
	if (!code.trim()) {
		errors.push(label + ' is empty: ' + path.relative(root, file));
		return null;
	}
	return code;
}

for (const [file, label] of [[src, 'Engine source'], [min, 'Minified engine']]) {
	const code = check(file, label);
	if (code === null) continue;
	try {
		new vm.Script(code, { filename: path.basename(file) });
	} catch (e) {
		errors.push(label + ' does not parse: ' + e.message);
	}
	// No document-structure markup at all, even inside a string or comment.
	// The browser only cares about "</script" and "<!--", but HTML optimisers
	// (e.g. Autoptimize) use script, style, head, body and similar tags as
	// landmarks anywhere in the page, and would cut an inline script apart.
	const bad = code.match(LANDMARKS);
	if (bad) {
		const at = bad.index;
		errors.push(label + ' contains "' + bad[0] + '" near: ' + JSON.stringify(code.slice(Math.max(0, at - 40), at + 40)) +
			'. It is printed inline, so this breaks the page or confuses HTML optimisers.');
	}
}

if (fs.existsSync(src) && fs.existsSync(min) && fs.statSync(min).mtimeMs + 1000 < fs.statSync(src).mtimeMs) {
	errors.push('Minified engine is older than its source. Run `npm run build:js`.');
}

check(pot, 'Translation template');

if (errors.length) {
	console.error('Build check failed:\n - ' + errors.join('\n - '));
	process.exit(1);
}
console.log('Build check passed.');
