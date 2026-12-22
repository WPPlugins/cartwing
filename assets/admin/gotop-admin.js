/*! Go Top Admin UI v1.0.0 | vanilla, no deps (optional: jQuery wpColorPicker, wp.media) */
(function (w, d) {
  'use strict';
  var $$ = function (s, r) { return Array.prototype.slice.call((r || d).querySelectorAll(s)); };
  var i18n = function (root, k, f) { return root.getAttribute('data-i18n-' + k) || f; };

  function serialize(form) {
    var out = [];
    $$('input,select,textarea', form).forEach(function (el) {
      if (!el.name || el.disabled || el.type === 'file' || el.hasAttribute('data-gta-ignore')) return;
      if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) return;
      out.push(el.name + '=' + el.value);
    });
    return out.join('&');
  }

  function toast(msg, type, root) {
    root = root || d.querySelector('.gta');
    var wrap = root.querySelector('.gta-toasts');
    if (!wrap) { wrap = d.createElement('div'); wrap.className = 'gta-toasts'; root.appendChild(wrap); }
    wrap.setAttribute('role', 'status'); wrap.setAttribute('aria-live', 'polite');
    var t = d.createElement('div');
    t.className = 'gta-toast' + (type === 'error' ? ' gta-toast--error' : '');
    if (type === 'error') t.setAttribute('role', 'alert');
    t.textContent = msg;
    wrap.appendChild(t);
    setTimeout(function () { t.classList.add('is-out'); setTimeout(function () { t.remove(); }, 200); }, type === 'error' ? 7000 : 3600);
  }

  function initNav(root) {
    var links = $$('.gta-nav a[href^="#"]', root);
    if (!links.length || !('IntersectionObserver' in w)) return;
    var set = function (id) {
      links.forEach(function (a) {
        var on = a.getAttribute('href') === '#' + id;
        if (on) { a.setAttribute('aria-current', 'true'); if (a.scrollIntoView && w.innerWidth < 961) a.parentNode.scrollTo({ left: a.offsetLeft - 16, behavior: 'smooth' }); }
        else a.removeAttribute('aria-current');
      });
    };
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) set(e.target.id); });
    }, { rootMargin: '-30% 0px -60% 0px' });
    links.forEach(function (a) {
      var t = d.getElementById(a.getAttribute('href').slice(1));
      if (t) io.observe(t);
      a.addEventListener('click', function () { set(a.getAttribute('href').slice(1)); });
    });
  }

  function syncColor(box) {
    var txt = box.querySelector('.gta-input'), pick = box.querySelector('input[type=color]'), sw = box.querySelector('.gta-color__sw');
    var apply = function (v) { if (/^#[0-9a-f]{6}$/i.test(v)) { sw && sw.style.setProperty('--gta-sw', v); return true; } };
    if (w.jQuery && w.jQuery.fn.wpColorPicker && box.hasAttribute('data-wp')) {
      if (sw) sw.remove();
      w.jQuery(txt).wpColorPicker({ change: function (e, ui) { txt.value = ui.color.toString(); txt.dispatchEvent(new Event('input', { bubbles: true })); } });
      return;
    }
    if (pick) pick.addEventListener('input', function () { txt.value = pick.value.toUpperCase(); apply(txt.value); txt.dispatchEvent(new Event('input', { bubbles: true })); });
    txt.addEventListener('input', function () { var ok = apply(txt.value); if (ok && pick) pick.value = txt.value; txt.setAttribute('aria-invalid', ok || !txt.value ? 'false' : 'true'); });
    apply(txt.value);
  }

  function initMedia(box) {
    var input = box.querySelector('input[type=hidden]'), thumb = box.querySelector('.gta-media__thumb');
    var pick = box.querySelector('[data-gta-media-pick]'), clear = box.querySelector('[data-gta-media-clear]');
    var show = function (url) { thumb.style.backgroundImage = url ? 'url("' + url.replace(/"/g, '') + '")' : ''; thumb.classList.toggle('has-img', !!url); if (clear) clear.hidden = !url; };
    if (pick) pick.addEventListener('click', function () {
      if (!w.wp || !w.wp.media) return;
      var f = w.wp.media({ title: pick.textContent, multiple: false, library: { type: 'image' } });
      f.on('select', function () { var a = f.state().get('selection').first().toJSON(); input.value = a.id; show((a.sizes && a.sizes.thumbnail || a).url); input.dispatchEvent(new Event('change', { bubbles: true })); });
      f.open();
    });
    if (clear) clear.addEventListener('click', function () { input.value = ''; show(''); input.dispatchEvent(new Event('change', { bubbles: true })); pick && pick.focus(); });
  }

  function renumber(list) {
    $$('.gta-rep__item', list).forEach(function (it, i) {
      $$('[name]', it).forEach(function (el) { el.name = el.name.replace(/\[\d+\]/, '[' + i + ']'); });
    });
    list.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function initRepeater(list) {
    var tpl = d.getElementById(list.getAttribute('data-gta-template'));
    var root = list.closest('.gta');
    var add = root.querySelector('[data-gta-add="' + list.id + '"]');
    var empty = root.querySelector('[data-gta-empty="' + list.id + '"]');
    var refresh = function () { var n = list.children.length; if (empty) empty.hidden = n > 0; list.hidden = n === 0; };
    if (add && tpl) add.addEventListener('click', function () {
      var frag = tpl.content.cloneNode(true); list.appendChild(frag); renumber(list); refresh();
      var f = list.lastElementChild.querySelector('input,select'); f && f.focus();
    });
    list.addEventListener('click', function (e) {
      var rm = e.target.closest('[data-gta-remove]'); if (!rm) return;
      var it = rm.closest('.gta-rep__item'), nxt = it.nextElementSibling || it.previousElementSibling;
      it.remove(); renumber(list); refresh();
      (nxt ? nxt.querySelector('.gta-handle') : add) && (nxt ? nxt.querySelector('.gta-handle') : add).focus();
    });
    // keyboard reorder: handle + ArrowUp/ArrowDown
    list.addEventListener('keydown', function (e) {
      var h = e.target.closest('.gta-handle'); if (!h || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
      e.preventDefault();
      var it = h.closest('.gta-rep__item');
      if (e.key === 'ArrowUp' && it.previousElementSibling) list.insertBefore(it, it.previousElementSibling);
      else if (e.key === 'ArrowDown' && it.nextElementSibling) list.insertBefore(it.nextElementSibling, it);
      else return;
      h.focus(); renumber(list);
    });
    // pointer drag
    list.addEventListener('pointerdown', function (e) {
      var h = e.target.closest('.gta-handle'); if (!h || e.button) return;
      var it = h.closest('.gta-rep__item'); it.classList.add('is-drag'); h.setPointerCapture(e.pointerId);
      var move = function (ev) {
        var over = d.elementFromPoint(ev.clientX, ev.clientY); over = over && over.closest('.gta-rep__item');
        if (!over || over === it || over.parentNode !== list) return;
        var r = over.getBoundingClientRect();
        list.insertBefore(it, ev.clientY < r.top + r.height / 2 ? over : over.nextElementSibling);
      };
      var up = function () { it.classList.remove('is-drag'); h.removeEventListener('pointermove', move); h.removeEventListener('pointerup', up); renumber(list); };
      h.addEventListener('pointermove', move); h.addEventListener('pointerup', up);
    });
    refresh();
  }

  function initDeps(root) {
    var rows = $$('[data-gta-show-if]', root);
    var run = function () {
      rows.forEach(function (r) {
        var p = r.getAttribute('data-gta-show-if').split('='), name = p[0], want = p[1];
        var els = $$('[name="' + name + '"]', root), val = '';
        els.forEach(function (el) { if ((el.type !== 'checkbox' && el.type !== 'radio') || el.checked) val = el.value; });
        r.hidden = want === undefined ? !val : val !== want;
      });
    };
    root.addEventListener('change', run); root.addEventListener('input', run); run();
  }

  function initBind(root) {
    var binds = $$('[data-gta-bind]', root);
    var run = function () {
      binds.forEach(function (el) {
        var spec = el.getAttribute('data-gta-bind').split(':'), src = root.querySelector('[name="' + spec[0] + '"]:checked') || root.querySelector('[name="' + spec[0] + '"]:not([type=radio]):not([type=checkbox])') || root.querySelector('[name="' + spec[0] + '"]');
        if (!src) return;
        var v = (src.type === 'checkbox') ? (src.checked ? '1' : '') : src.value, prop = spec[1] || 'text';
        if (prop === 'text') el.textContent = v;
        else if (prop === 'hidden') el.hidden = !v;
        else if (prop === 'data') el.setAttribute('data-' + spec[0].replace(/\W+/g, '-'), v);
        else el.style.setProperty(prop, v + (spec[2] || ''));
      });
    };
    root.addEventListener('input', run); root.addEventListener('change', run); run();
  }

  function initRoot(root) {
    var form = root.querySelector('form.gta-form') || root.closest('form') || root.querySelector('form');
    $$('.gta-color', root).forEach(syncColor);
    $$('.gta-media', root).forEach(initMedia);
    $$('.gta-rep[data-gta-template]', root).forEach(initRepeater);
    initNav(root); initDeps(root); initBind(root);
    // server-side notices: <div class="gta-flash" data-type="success|error">text</div>
    $$('.gta-flash', root).forEach(function (f) { toast(f.textContent.trim(), f.getAttribute('data-type'), root); f.remove(); });
    if (!form) return;
    var base = serialize(form), snap = form.cloneNode(true), dirty = false;
    var bar = root.querySelector('.gta-savebar');
    var check = function () {
      var now = serialize(form) !== base;
      if (now === dirty) return; dirty = now;
      root.classList.toggle('is-dirty', dirty);
      if (bar) bar.setAttribute('aria-hidden', dirty ? 'false' : 'true');
      $$('button,a', bar || d.createElement('i')).forEach(function (b) { b.tabIndex = dirty ? 0 : -1; });
    };
    form.addEventListener('input', check); form.addEventListener('change', check);
    if (bar) { bar.setAttribute('aria-hidden', 'true'); $$('button', bar).forEach(function (b) { b.tabIndex = -1; }); }
    var discard = root.querySelector('[data-gta-discard]');
    if (discard) discard.addEventListener('click', function () {
      // restore every field to its snapshot value, including repeater structure
      $$('.gta-rep[data-gta-template]', form).forEach(function (l) {
        var orig = snap.querySelector('#' + l.id); if (orig) { l.innerHTML = orig.innerHTML; renumber(l); }
        var e = root.querySelector('[data-gta-empty="' + l.id + '"]'); if (e) { e.hidden = l.children.length > 0; l.hidden = !l.children.length; }
      });
      var a = $$('input,select,textarea', snap), b = $$('input,select,textarea', form);
      b.forEach(function (el, i) {
        var o = a[i]; if (!o || o.name !== el.name) return;
        if (el.type === 'checkbox' || el.type === 'radio') el.checked = o.checked; else el.value = o.value;
        el.dispatchEvent(new Event('input', { bubbles: true }));
      });
      form.dispatchEvent(new Event('change', { bubbles: true }));
      toast(i18n(root, 'discarded', 'Changes discarded'), 'success', root);
    });
    form.addEventListener('submit', function () {
      var s = root.querySelector('.gta-savebar [type=submit]');
      if (s) { s.setAttribute('aria-busy', 'true'); s.textContent = i18n(root, 'saving', 'Saving…'); }
      dirty = false;
    });
    d.addEventListener('keydown', function (e) {
      if ((e.metaKey || e.ctrlKey) && e.key === 's' && dirty) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.submit(); }
    });
    w.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    root.gta = { markClean: function () { base = serialize(form); snap = form.cloneNode(true); dirty = true; check(); } };
  }

  w.GTA = { toast: toast, init: initRoot };
  var boot = function () { $$('.gta').forEach(initRoot); };
  d.readyState === 'loading' ? d.addEventListener('DOMContentLoaded', boot) : boot();
})(window, document);
