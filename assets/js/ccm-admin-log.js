document.addEventListener('click', function (e) {
	var btn = e.target.closest('.ccm-copy-btn');
	if (!btn) return;

	var text = btn.getAttribute('data-copy') || '';
	var restoreLabel = btn.getAttribute('data-label') || '📋';

	function flashCopied() {
		btn.textContent = '✓';
		btn.classList.add('ccm-copied');
		setTimeout(function () {
			btn.textContent = restoreLabel;
			btn.classList.remove('ccm-copied');
		}, 1200);
	}

	if (navigator.clipboard && navigator.clipboard.writeText) {
		navigator.clipboard.writeText(text).then(flashCopied);
	} else {
		var tmp = document.createElement('textarea');
		tmp.value = text;
		tmp.style.position = 'fixed';
		tmp.style.opacity = '0';
		document.body.appendChild(tmp);
		tmp.select();
		try { document.execCommand('copy'); } catch (err) { /* no-op */ }
		document.body.removeChild(tmp);
		flashCopied();
	}
});
