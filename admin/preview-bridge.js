/* Editor-Bote in der Vorschau: markiert änderbare Stellen und meldet Klicks an den Editor. Läuft nur im Editor-Rahmen. */
(function () {
  'use strict';
  if (window.__pexBridge || window.parent === window) return;
  window.__pexBridge = true;
  var st = document.createElement('style');
  st.textContent = '[data-pex-id]{cursor:pointer}'
    + '.pex-hover{outline:2px solid #fff!important;outline-offset:2px;box-shadow:0 0 0 4px #000!important}'
    + '.pex-on{outline:3px solid #fff!important;outline-offset:3px;box-shadow:0 0 0 6px #111!important}'
    + '@media (prefers-reduced-motion:no-preference){.pex-hover,.pex-on{transition:outline-offset .12s ease-out}}';
  document.documentElement.appendChild(st);

  var ALLOWED = { B: 1, STRONG: 1, EM: 1, I: 1, U: 1, SMALL: 1, SUB: 1, SUP: 1, MARK: 1, BR: 1, WBR: 1, SPAN: 1, ABBR: 1, TIME: 1, A: 1 };
  function safeHtml(s) {
    var doc = new DOMParser().parseFromString('<body>' + s + '</body>', 'text/html');
    (function walk(n) {
      Array.prototype.slice.call(n.childNodes).forEach(function (c) {
        if (c.nodeType === 8) { n.removeChild(c); return; }
        if (c.nodeType !== 1) return;
        if (!ALLOWED[c.tagName]) {
          if (/^(SCRIPT|STYLE|IFRAME|OBJECT|EMBED|SVG|MATH|TEMPLATE|NOSCRIPT)$/.test(c.tagName)) { n.removeChild(c); return; }
          while (c.firstChild) n.insertBefore(c.firstChild, c);
          n.removeChild(c); return;
        }
        Array.prototype.slice.call(c.attributes).forEach(function (a) {
          var nm = a.name.toLowerCase();
          if (!/^(class|lang|title|datetime|dir|href|style|aria-label|data-[a-z0-9-]+)$/.test(nm)) c.removeAttribute(a.name);
          else if (nm === 'href' && !/^(https?:|mailto:|tel:|#|\/|\.)/i.test(a.value)) c.removeAttribute(a.name);
          else if (nm === 'style' && /url\s*\(|expression|@import|javascript:/i.test(a.value)) c.removeAttribute(a.name);
        });
        walk(c);
      });
    })(doc.body);
    return doc.body.innerHTML;
  }
  function post(m) { try { parent.postMessage(Object.assign({ source: 'pex-preview' }, m), location.origin); } catch (e) {} }
  function byId(id) { return document.querySelector('[data-pex-id="' + String(id).replace(/[^a-zA-Z0-9_-]/g, '') + '"]'); }
  function clearOn() { document.querySelectorAll('.pex-on,.pex-hover').forEach(function (n) { n.classList.remove('pex-on', 'pex-hover'); }); }

  /* Treffer unter Überlagerungen (Scroll-Seiten legen oft Schichten über den Text) */
  function shown(n) {
    for (var c = n; c && c.nodeType === 1; c = c.parentElement) {
      var cs = getComputedStyle(c);
      if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) < 0.05) return false;
    }
    return true;
  }
  function findAt(e) {
    var el = e.target.closest && e.target.closest('[data-pex-id]');
    if (el) return el;
    var x = e.clientX, y = e.clientY, best = null, area = 1e12;
    var all = document.querySelectorAll('[data-pex-id]');
    for (var i = 0; i < all.length; i++) {
      var c = all[i];
      if (!shown(c)) continue;
      var r = c.getBoundingClientRect();
      if (r.width < 2 || r.height < 2 || x < r.left || x > r.right || y < r.top || y > r.bottom) continue;
      var a = r.width * r.height;
      if (a < area) { area = a; best = c; }
    }
    return best;
  }
  document.addEventListener('mouseover', function (e) {
    var el = findAt(e);
    document.querySelectorAll('.pex-hover').forEach(function (n) { n.classList.remove('pex-hover'); });
    if (el) el.classList.add('pex-hover');
  }, true);
  function pick(e) {
    var el = findAt(e);
    if (!el) return;
    e.preventDefault(); e.stopPropagation();
    document.querySelectorAll('.pex-on').forEach(function (n) { n.classList.remove('pex-on'); });
    el.classList.add('pex-on');
    post({ type: 'select', id: el.getAttribute('data-pex-id') });
  }
  document.addEventListener('click', pick, true);
  document.addEventListener('mousemove', function (e) {
    var el = findAt(e);
    document.querySelectorAll('.pex-hover').forEach(function (n) { if (n !== el) n.classList.remove('pex-hover'); });
    if (el) el.classList.add('pex-hover');
  }, true);
  document.addEventListener('submit', function (e) { e.preventDefault(); }, true);

  window.addEventListener('message', function (ev) {
    if (ev.origin !== location.origin) return;
    var d = ev.data || {};
    if (d.source !== 'pex-admin') return;
    if (d.type === 'update') {
      var el = byId(d.id);
      if (!el) return;
      if (el.tagName === 'IMG') {
        if (d.src) { el.removeAttribute('srcset'); el.setAttribute('src', d.src); el.removeAttribute('data-pex-src'); el.classList.remove('ph'); }
        if (typeof d.alt === 'string') el.setAttribute('alt', d.alt);
        return;
      }
      if (el.tagName === 'META') { el.setAttribute('content', d.value || ''); return; }
      if (el.tagName === 'TITLE') { el.textContent = d.value || ''; return; }
      if (d.kind === 'html') {
        el.innerHTML = safeHtml(d.value || '');
      } else {
        var parts = String(d.value || '').split('\n');
        el.textContent = '';
        parts.forEach(function (p, i) { if (i) el.appendChild(document.createElement('br')); el.appendChild(document.createTextNode(p)); });
      }
      if (typeof d.href === 'string' && el.tagName === 'A' && /^(https?:|mailto:|tel:|#|\/|\.)/i.test(d.href)) el.setAttribute('href', d.href);
    } else if (d.type === 'colors') {
      var s = document.getElementById('pex-draft-colors');
      var css = ':root{' + Object.keys(d.vars || {}).filter(function (k) { return /^--[a-zA-Z0-9-]+$/.test(k) && /^#[0-9a-fA-F]{3,6}$/.test(d.vars[k]); })
        .map(function (k) { return k + ':' + d.vars[k] + ';'; }).join('') + '}';
      if (!s) { s = document.createElement('style'); s.id = 'pex-draft-colors'; document.head.appendChild(s); }
      s.textContent = css;
    } else if (d.type === 'focus') {
      clearOn();
      var t = byId(d.id);
      if (t) { t.classList.add('pex-on'); try { t.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth' }); } catch (e) { t.scrollIntoView(); } }
    }
  });
  post({ type: 'ready' });
})();
