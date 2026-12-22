/* Go Top Design & Texts – admin controller. No dependencies. */
(function () {
	'use strict';
	var G = window.cartwingGtd;
	var root = document.querySelector('.gtd');
	if (!G || !root) { return; }
	var form = document.getElementById('gtd-form');
	var frame = document.getElementById('gtd-frame');
	var urlSel = document.getElementById('gtd-preview-url');
	var status = root.querySelector('.gtd-status');
	var loading = root.querySelector('.gtd-preview__loading');
	var dirty = false;
	var id = G.css.id;

	/* ---------- Tabs (WAI-ARIA, arrow keys) ---------- */
	var tabs = Array.prototype.slice.call(root.querySelectorAll('.gtd-tab'));
	function select(tab, focus) {
		tabs.forEach(function (t) {
			var on = t === tab;
			t.setAttribute('aria-selected', on ? 'true' : 'false');
			t.tabIndex = on ? 0 : -1;
			document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
		});
		form.querySelector('.gtd-tab-field').value = tab.getAttribute('data-tab');
		if (focus) { tab.focus(); }
		try { history.replaceState(null, '', location.href.replace(/([?&])tab=[^&]*/, '$1').replace(/[?&]$/, '') + (location.search ? '&' : '?') + 'tab=' + tab.getAttribute('data-tab')); } catch (e) {}
	}
	tabs.forEach(function (t, i) {
		t.addEventListener('click', function () { select(t); });
		t.addEventListener('keydown', function (e) {
			var rtl = root.getAttribute('dir') === 'rtl';
			var next = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1, Home: -i, End: tabs.length - 1 - i }[e.key];
			if (next === undefined) { return; }
			e.preventDefault();
			select(tabs[(i + next + tabs.length) % tabs.length], true);
		});
	});

	/* ---------- Read the form into the payload shape ---------- */
	function collect() {
		var v = { tokens: {}, components: {}, strings: {}, rules: { types: [], cats: [], devices: [] } };
		Array.prototype.forEach.call(form.elements, function (el) {
			var m = el.name && el.name.match(/^gtd\[(\w+)\]\[(\w+)\](?:\[(\w*)\])?(\[\])?$/);
			if (!m) { return; }
			if ((el.type === 'radio' || el.type === 'checkbox') && !el.checked) { return; }
			var g = m[1], k = m[2], f = m[3];
			if (g === 'components') { v.components[k] = v.components[k] || {}; v.components[k][f] = el.value; }
			else if (g === 'rules' && (m[4] || f === '')) { v.rules[k].push(el.value); }
			else { v[g][k] = el.value; }
		});
		return v;
	}

	/* ---------- CSS builder (mirrors Cartwing_GTD::css) ---------- */
	function cssValue(k, t) {
		var v = t[k] === undefined || t[k] === null ? '' : String(t[k]).trim();
		if (v === '') { return ''; }
		switch (k) {
			case 'font_family': return v === 'custom' ? (t.font_custom || '') : (G.css.fonts[v] || '');
			case 'font_custom': case 'layout': return '';
			case 'shadow': return G.css.shadows[v] || '';
			case 'spacing': return { compact: '.8', normal: '1', roomy: '1.25' }[v] || '';
			case 'font_size': case 'heading_size': case 'radius': return parseInt(v, 10) + 'px';
			case 'primary': case 'on_primary': case 'accent': case 'text': case 'muted': case 'background': case 'border':
				return /^#?[0-9a-f]{3}([0-9a-f]{3})?$/i.test(v) ? (v.charAt(0) === '#' ? v : '#' + v) : '';
		}
		return v.replace(/[^\w\s,"'\-.֐-׿]/g, '');
	}
	function buildCss(v) {
		var C = G.css, vars = '', rules = '';
		Object.keys(v.tokens).forEach(function (k) {
			var val = cssValue(k, v.tokens);
			if (!val) { return; }
			vars += '--' + C.id + '-t-' + k.replace(/_/g, '-') + ':' + val + ';';
			(C.map[k] || []).forEach(function (n) { vars += n + ':' + val + (C.imp || '') + ';'; });
			if (C.apply[k]) { rules += C.apply[k].split('{v}').join(val); }
		});
		Object.keys(C.comps).forEach(function (k) {
			var c = C.comps[k], row = v.components[k] || {};
			if (row.z !== undefined && row.z !== '' && c.selector) { rules += c.selector + '{z-index:' + parseInt(row.z, 10) + '!important}'; }
			['x', 'y'].forEach(function (f) {
				if (row[f] !== undefined && row[f] !== '' && c[f + '_prop'] && c.selector) { rules += c.selector + '{' + c[f + '_prop'] + ':' + parseInt(row[f], 10) + 'px!important}'; }
				if (row[f] !== undefined && row[f] !== '' && c[f + '_var']) { vars += c[f + '_var'] + ':' + parseInt(row[f], 10) + 'px' + (C.imp || '') + ';'; }
			});
		});
		return (vars ? C.scope + '{' + vars + '}' : '') + rules;
	}

	/* ---------- Preview ---------- */
	var ready = false;
	function push() {
		if (!frame.contentWindow || !ready) { return; }
		try { frame.contentWindow.postMessage({ gtd: id, css: buildCss(collect()) }, new URL(frame.src).origin); } catch (e) {}
	}
	frame.addEventListener('load', function () {
		ready = frame.src !== 'about:blank';
		loading.hidden = true;
		push();
	});
	window.addEventListener('message', function (e) {
		if (e.source === frame.contentWindow && e.data && e.data.gtdReady === id) { ready = true; push(); }
	});
	var draftTimer = null, drafting = false;
	function load(useDraft) {
		var url = urlSel.value + (useDraft ? '&gtd_draft=1' : '') + '&_t=' + Date.now();
		loading.hidden = false;
		ready = false;
		frame.src = url;
	}
	function saveDraft(then) {
		var body = new FormData();
		body.append('action', 'cartwing_gtd_draft');
		body.append('id', id);
		body.append('nonce', G.nonce);
		body.append('gtd', JSON.stringify(collect()));
		drafting = true;
		fetch(G.ajax, { method: 'POST', body: body, credentials: 'same-origin' }).then(function () { drafting = false; then && then(); }).catch(function () { drafting = false; });
	}
	function reloadSoon() {
		clearTimeout(draftTimer);
		loading.hidden = false;
		draftTimer = setTimeout(function () { saveDraft(function () { load(true); }); }, 700);
	}
	urlSel.addEventListener('change', function () { dirty ? saveDraft(function () { load(true); }) : load(false); });
	document.getElementById('gtd-reload').addEventListener('click', function () { saveDraft(function () { load(true); }); });
	Array.prototype.forEach.call(root.querySelectorAll('.gtd-dev'), function (b) {
		b.addEventListener('click', function () {
			Array.prototype.forEach.call(root.querySelectorAll('.gtd-dev'), function (o) { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
			frame.style.width = b.getAttribute('data-w');
		});
	});

	/* ---------- Conditional fields ---------- */
	function conditions() {
		Array.prototype.forEach.call(root.querySelectorAll('[data-gtd-show-if]'), function (el) {
			var rule = el.getAttribute('data-gtd-show-if'), neg = rule.indexOf('!=') > -1;
			var p = rule.split(neg ? '!=' : '='), name = p[0], want = p[1], cur = '';
			var sel = name.indexOf('rules_') === 0 ? 'gtd[rules][' + name.slice(6) + ']' : 'gtd[tokens][' + name + ']';
			Array.prototype.forEach.call(form.querySelectorAll('[name="' + sel + '"]'), function (i) {
				if ((i.type !== 'radio' || i.checked)) { cur = i.value; }
			});
			el.hidden = neg ? cur === want : cur !== want;
		});
	}

	/* ---------- Change tracking ---------- */
	function mark() {
		dirty = true;
		status.textContent = G.i18n.unsaved;
		status.classList.add('is-dirty');
	}
	function onChange(e) {
		var t = e.target;
		if (!t.name || t.name.indexOf('gtd[') !== 0) { return; }
		mark();
		conditions();
		if (t.classList.contains('gtd-color__hex')) {
			var pick = root.querySelector('.gtd-color__pick[data-for="' + t.id + '"]');
			if (pick && /^#[0-9a-f]{6}$/i.test(t.value)) { pick.value = t.value; }
		}
		if (t.hasAttribute('data-string')) {
			t.closest('.gtd-string').classList.toggle('is-custom', t.value.trim() !== '');
		}
		push();
		// Texts, positions and rules render on the server: refresh the preview with a draft.
		if (t.hasAttribute('data-string') || t.hasAttribute('data-reload') || t.hasAttribute('data-rule') || t.name.indexOf('[font_custom]') > -1) {
			reloadSoon();
		}
	}
	form.addEventListener('input', onChange);
	form.addEventListener('change', onChange);
	Array.prototype.forEach.call(root.querySelectorAll('.gtd-color__pick'), function (p) {
		p.addEventListener('input', function () {
			var hex = document.getElementById(p.getAttribute('data-for'));
			hex.value = p.value;
			hex.dispatchEvent(new Event('input', { bubbles: true }));
		});
	});
	Array.prototype.forEach.call(root.querySelectorAll('.gtd-clear'), function (b) {
		b.addEventListener('click', function () {
			var hex = document.getElementById(b.getAttribute('data-clear'));
			hex.value = '';
			hex.dispatchEvent(new Event('input', { bubbles: true }));
			hex.focus();
		});
	});

	/* ---------- Templates ---------- */
	function setToken(k, val) {
		var els = form.querySelectorAll('[name="gtd[tokens][' + k + ']"]');
		Array.prototype.forEach.call(els, function (el) {
			if (el.type === 'radio') { el.checked = String(el.value) === String(val); }
			else { el.value = val; }
			if (el.classList.contains('gtd-color__hex')) {
				var pick = root.querySelector('.gtd-color__pick[data-for="' + el.id + '"]');
				if (pick && val) { pick.value = val; }
			}
		});
	}
	Array.prototype.forEach.call(root.querySelectorAll('.gtd-tpl'), function (b) {
		b.addEventListener('click', function () {
			var t = G.templates[b.getAttribute('data-template')];
			Object.keys(t.tokens).forEach(function (k) { setToken(k, t.tokens[k]); });
			Array.prototype.forEach.call(root.querySelectorAll('.gtd-tpl'), function (o) { o.setAttribute('aria-pressed', o === b ? 'true' : 'false'); });
			mark();
			conditions();
			push();
			status.textContent = G.i18n.applied;
		});
	});

	/* ---------- Texts search ---------- */
	var search = document.getElementById('gtd-text-search');
	var onlyCustom = document.getElementById('gtd-only-custom');
	function filterTexts() {
		var q = (search.value || '').toLowerCase().trim(), any = false;
		Array.prototype.forEach.call(root.querySelectorAll('.gtd-strings'), function (set) {
			var shown = 0;
			Array.prototype.forEach.call(set.querySelectorAll('.gtd-string'), function (row) {
				var ok = (!q || row.getAttribute('data-search').indexOf(q) > -1 || row.querySelector('[data-string]').value.toLowerCase().indexOf(q) > -1) && (!onlyCustom.checked || row.classList.contains('is-custom'));
				row.hidden = !ok;
				if (ok) { shown++; }
			});
			set.hidden = !shown;
			if (shown) { any = true; }
		});
		var none = document.getElementById('gtd-no-results');
		none.hidden = any;
		none.textContent = any ? '' : G.i18n.noresult;
	}
	if (search) {
		search.addEventListener('input', filterTexts);
		onlyCustom.addEventListener('change', filterTexts);
		// Keep the search box out of the payload.
		search.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
	}

	/* ---------- Import / reset ---------- */
	Array.prototype.forEach.call(root.querySelectorAll('[data-do]'), function (b) {
		b.addEventListener('click', function () {
			var what = b.getAttribute('data-do');
			if (what === 'reset' && !window.confirm(G.i18n.confirm)) { return; }
			var go = function (json) {
				form.querySelector('[name="gtd_do"]').value = what;
				if (json !== undefined) {
					var h = document.createElement('input');
					h.type = 'hidden'; h.name = 'gtd_import'; h.value = json;
					form.appendChild(h);
				}
				dirty = false;
				form.submit();
			};
			if (what === 'import') {
				var file = document.getElementById('gtd-file');
				if (file.files && file.files[0]) {
					var r = new FileReader();
					r.onload = function () { go(String(r.result)); };
					r.readAsText(file.files[0]);
				} else {
					go(document.getElementById('gtd-import').value);
				}
			} else {
				go();
			}
		});
	});

	form.addEventListener('submit', function () { dirty = false; });
	window.addEventListener('beforeunload', function (e) {
		if (dirty) { e.preventDefault(); e.returnValue = G.i18n.leave; return G.i18n.leave; }
	});

	conditions();
	load(false);
}());
