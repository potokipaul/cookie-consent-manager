/*
 * Browser-level tests of the head engine (minified and source), run in
 * jsdom: node tests/engine.test.js  (part of `npm test`).
 */
'use strict';

const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const JS = path.resolve(__dirname, '../assets/js');
const settings = {
	policyVersion: '1.0', expiryDays: 90, restUrl: '',
	categories: { preferences: { enabled: true }, analytics: { enabled: true }, marketing: { enabled: true } },
	cleanup: {}, texts: {}, style: {},
};

function consentCookie(categories) {
	return 'cocoman_consent=' + encodeURIComponent(JSON.stringify({
		uuid: '11111111-1111-4111-8111-111111111111', categories: categories,
		policyVersion: '1.0', ts: Date.now(), v: 2,
	})) + '; path=/';
}

function page(engineFile, body, cookie) {
	const engine = fs.readFileSync(path.join(JS, engineFile), 'utf8');
	const html = '<!DOCTYPE html><html><head><script>window.cocomanSettings=' + JSON.stringify(settings) +
		'</script><script>' + engine + '</script></head><body>' + body + '</body></html>';
	return new Promise((resolve) => {
		const dom = new JSDOM(html, {
			runScripts: 'dangerously', url: 'https://example.test/',
			beforeParse(w) { if (cookie) w.document.cookie = cookie; },
		});
		setTimeout(() => resolve(dom.window), 150);
	});
}

const tests = [];
const test = (name, fn) => tests.push([name, fn]);
const assert = (cond, msg) => { if (!cond) throw new Error(msg); };

for (const file of ['cocoman-early.js', 'cocoman-early.min.js']) {
	test(file + ': restores allowed scripts for a returning visitor, in order', async () => {
		const w = await page(file,
			'<script type="text/plain" data-cocoman-category="analytics">window.order=(window.order||"")+"a"</script>' +
			'<p>x</p><script type="text/plain" data-cocoman-category="analytics">window.order+="b"</script><p>y</p>',
			consentCookie({ necessary: true, analytics: true }));
		assert(w.order === 'ab', 'expected "ab", got ' + w.order);
	});

	test(file + ': keeps refused categories blocked', async () => {
		const w = await page(file,
			'<script type="text/plain" data-cocoman-category="marketing">window.ran=1</script><p>x</p>',
			consentCookie({ necessary: true, analytics: true }));
		assert(w.ran === undefined, 'marketing script ran without consent');
	});

	test(file + ': first visit runs nothing and sets Consent Mode to denied', async () => {
		const w = await page(file, '<script type="text/plain" data-cocoman-category="analytics">window.ran=1</script><p>x</p>');
		assert(w.ran === undefined, 'script ran before consent');
		const def = Array.from(w.dataLayer[0]);
		assert(def[0] === 'consent' && def[1] === 'default' && def[2].analytics_storage === 'denied', 'no denied default');
	});

	// Regression: post content from Authors/Contributors may carry data-*
	// attributes. Such elements must never be turned into scripts.
	test(file + ': non-script elements with the category attribute never run (stored XSS)', async () => {
		const w = await page(file,
			'<a data-cocoman-category="analytics">window.pwned=1</a><p>x</p>' +
			'<span data-ccm-category="analytics">window.pwned=2</span><p>y</p>' +
			'<div data-cocoman-category="analytics" data-cocoman-src="https://evil.test/x.js">z</div><p>end</p>',
			consentCookie({ necessary: true, analytics: true }));
		assert(w.pwned === undefined, 'payload ran: ' + w.pwned);
		assert(!w.document.querySelector('script[src="https://evil.test/x.js"]'), 'external script injected');
		assert(w.document.querySelector('a[data-cocoman-category]'), 'the link was replaced');
	});

	test(file + ': iframes are restored but never to a javascript: address', async () => {
		const w = await page(file,
			'<iframe data-cocoman-category="marketing" data-cocoman-src="https://www.youtube.com/embed/x"></iframe>' +
			'<iframe data-cocoman-category="marketing" data-cocoman-src="java&#9;script:alert(1)"></iframe><p>x</p>',
			consentCookie({ necessary: true, marketing: true }));
		const frames = w.document.querySelectorAll('iframe');
		assert(frames[0].getAttribute('src') === 'https://www.youtube.com/embed/x', 'embed not restored');
		assert(!frames[1].hasAttribute('src'), 'javascript: address was restored');
	});
}

(async () => {
	let failed = 0;
	for (const [name, fn] of tests) {
		try { await fn(); console.log('  ok    ' + name); }
		catch (e) { failed++; console.log('  FAIL  ' + name + '\n        ' + e.message); }
	}
	console.log('\n' + (tests.length - failed) + '/' + tests.length + ' passed');
	process.exit(failed ? 1 : 0);
})();
