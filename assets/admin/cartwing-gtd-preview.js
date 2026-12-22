/* Go Top Design & Texts – preview receiver. Loaded only inside the admin preview iframe for users who can manage the plugin. */
(function () {
	'use strict';
	var P = window.cartwingGtdPreview;
	if (!P || window.parent === window) { return; }
	var style = null;
	window.addEventListener('message', function (e) {
		if (e.origin !== window.location.origin || !e.data || e.data.gtd !== P.id) { return; }
		if (!style) {
			style = document.createElement('style');
			style.id = 'gtd-live-' + P.id;
			document.head.appendChild(style);
		}
		// The saved block is replaced by the live one so cleared values fall back to defaults.
		var saved = document.getElementById('gtd-' + P.id);
		if (saved) { saved.disabled = true; saved.textContent = ''; }
		style.textContent = String(e.data.css || '').replace(/<\/?style/gi, '');
	});
	// Keep links inside the preview.
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('a[href]');
		if (a && a.host === location.host && a.target !== '_blank') {
			var u = new URL(a.href);
			var q = new URL(location.href).searchParams;
			['gtd_preview', 'gtd_nonce', 'gtd_draft'].forEach(function (k) { if (q.get(k)) { u.searchParams.set(k, q.get(k)); } });
			a.href = u.toString();
		}
	}, true);
	function open() {
		if (!P.click) { return; }
		var el = document.querySelector(P.click);
		if (el) { el.click(); }
	}
	window.addEventListener('load', function () {
		setTimeout(open, 350);
		try { window.parent.postMessage({ gtdReady: P.id }, P.origin.replace(/^(https?:\/\/[^/]+).*$/, '$1')); } catch (err) {}
	});
}());
