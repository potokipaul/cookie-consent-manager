/*
 * Builds the release zip: dist/cookie-consent-manager-<version>.zip
 * Usage: npm run package   (runs the build, the build check and the tests first)
 *
 * Copies everything except the paths in .distignore into
 * dist/cookie-consent-manager/, then zips that folder with the system
 * `tar` (bsdtar on Windows 10+ and macOS writes .zip with -a).
 */
'use strict';

const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const root = path.resolve(__dirname, '..');
const slug = 'cookie-consent-manager';
const dist = path.join(root, 'dist');
const stage = path.join(dist, slug);

const ignore = fs.readFileSync(path.join(root, '.distignore'), 'utf8')
	.split(/\r?\n/)
	.map((l) => l.trim())
	.filter((l) => l && !l.startsWith('#'))
	.map((l) => l.replace(/^\//, '').replace(/\/$/, ''));

const header = fs.readFileSync(path.join(root, slug + '.php'), 'utf8');
const version = (header.match(/^\s*\*\s*Version:\s*(\S+)/m) || [])[1] || 'dev';

fs.rmSync(dist, { recursive: true, force: true });
fs.mkdirSync(stage, { recursive: true });

function copy(rel) {
	if (ignore.includes(rel)) return;
	const from = path.join(root, rel);
	const to = path.join(stage, rel);
	if (fs.statSync(from).isDirectory()) {
		fs.mkdirSync(to, { recursive: true });
		for (const name of fs.readdirSync(from)) copy(rel ? rel + '/' + name : name);
	} else {
		fs.copyFileSync(from, to);
	}
}
for (const name of fs.readdirSync(root)) copy(name);

// Windows' own bsdtar, not a GNU tar that Git Bash may put first on PATH
// (GNU tar can't write zip files).
const tar = process.platform === 'win32'
	? path.join(process.env.SystemRoot || 'C:\\Windows', 'System32', 'tar.exe')
	: 'tar';
const zipName = slug + '-' + version + '.zip';
execFileSync(tar, ['-a', '-c', '-f', zipName, slug], { cwd: dist, stdio: 'inherit' });
console.log('Wrote dist/' + zipName);
