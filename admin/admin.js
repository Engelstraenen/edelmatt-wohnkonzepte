(function () {
  'use strict';
  var body = document.body;
  var csrf = body.getAttribute('data-csrf');
  var S = { pages: [], slug: '', fields: [], byId: {}, dirty: 0, pending: {}, tokens: [], tokPending: {}, saving: false, base: '', caps: {}, mustChange: body.getAttribute('data-must-change') === '1', tab: 'edit', selected: '', query: '' };
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var frame = $('#frame'), tabbody = $('#tabbody'), statusEl = $('#status');
  var saveTimer = null;

  function el(tag, attrs) {
    var n = document.createElement(tag);
    if (attrs) Object.keys(attrs).forEach(function (k) {
      var v = attrs[k];
      if (v === false || v == null) return;
      if (k === 'class') n.className = v;
      else if (k === 'text') n.textContent = v;
      else if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), v);
      else n.setAttribute(k, v === true ? '' : v);
    });
    for (var i = 2; i < arguments.length; i++) {
      var c = arguments[i];
      if (c == null || c === false) continue;
      n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
    }
    return n;
  }
  function api(a, opt) {
    opt = opt || {};
    var init = { method: opt.method || 'GET', headers: { 'X-PEX-CSRF': csrf }, credentials: 'same-origin' };
    if (opt.json) { init.method = 'POST'; init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(opt.json); }
    if (opt.form) { init.method = 'POST'; init.body = opt.form; }
    if (opt.post && !init.body) { init.method = 'POST'; init.body = '{}'; init.headers['Content-Type'] = 'application/json'; }
    return fetch('api.php?a=' + a + (opt.q || ''), init).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: 'Unerwartete Antwort vom Server.' }; }).then(function (j) {
        if (r.status === 401) { location.href = './?view=login'; throw new Error('abgemeldet'); }
        if (!j.ok) throw new Error(j.error || 'Fehler');
        return j;
      });
    });
  }
  function say(t, cls) { statusEl.textContent = t; statusEl.className = 'status' + (cls ? ' ' + cls : ''); }
  function fmtDate(ts) { try { return new Date(ts).toLocaleString('de-DE', { timeZone: 'Europe/Berlin', dateStyle: 'medium', timeStyle: 'short' }); } catch (e) { return ts; } }
  function fmtBytes(n) { return n < 1024 ? n + ' B' : n < 1048576 ? Math.round(n / 1024) + ' KB' : (n / 1048576).toFixed(1).replace('.', ',') + ' MB'; }
  function setDirty(n) {
    S.dirty = n;
    $('#publish').disabled = n < 1;
    say(n > 0 ? n + (n === 1 ? ' Änderung' : ' Änderungen') + ' im Entwurf – noch nicht veröffentlicht' : 'Alles veröffentlicht', n > 0 ? 'draft' : 'ok');
  }

  /* ---------- Dialog ---------- */
  function dialog(title, content, actions) {
    var d = $('#dlg');
    $('#dlg-title').textContent = title;
    var b = $('#dlg-body'); b.textContent = ''; if (content) b.appendChild(content);
    var a = $('#dlg-actions'); a.textContent = '';
    actions.forEach(function (x) {
      a.appendChild(el('button', { type: 'button', class: 'btn' + (x.primary ? ' primary' : ''), onclick: function () { d.close(); x.run && x.run(); } }, x.label));
    });
    if (!d.open) d.showModal();
    var first = a.querySelector('.primary') || a.querySelector('button');
    if (first) first.focus();
  }

  /* ---------- Speichern ---------- */
  function queueSave() {
    say('Änderungen werden gespeichert …', 'busy');
    clearTimeout(saveTimer);
    saveTimer = setTimeout(flush, 650);
  }
  function flush() {
    if (S.saving) { saveTimer = setTimeout(flush, 300); return; }
    var changes = S.pending, tokens = S.tokPending;
    if (!Object.keys(changes).length && !Object.keys(tokens).length) return Promise.resolve();
    S.pending = {}; S.tokPending = {}; S.saving = true;
    return api('save', { json: { changes: changes, tokens: tokens } }).then(function (j) {
      setDirty(j.changes);
    }).catch(function (e) { say('Speichern fehlgeschlagen: ' + e.message, 'err'); }).then(function () { S.saving = false; });
  }
  function flushNow() { clearTimeout(saveTimer); return flush(); }

  function touch(f, part) {
    var c = S.pending[f.id] || (S.pending[f.id] = {});
    if (part.value !== undefined) { f.value = part.value; c.value = part.value; }
    if (part.href !== undefined) { f.href = part.href; c.href = part.href; }
    if (part.alt !== undefined) { f.alt = part.alt; c.alt = part.alt; }
    f.changed = true;
    var card = $('[data-fid="' + f.id + '"]');
    if (card) card.classList.add('changed');
    queueSave();
  }

  /* ---------- Vorschau ---------- */
  function toFrame(msg) { try { frame.contentWindow.postMessage(Object.assign({ source: 'pex-admin' }, msg), location.origin); } catch (e) {} }
  function loadFrame() { frame.src = 'preview.php?slug=' + encodeURIComponent(S.slug) + '&t=' + Date.now(); }
  window.addEventListener('message', function (ev) {
    if (ev.origin !== location.origin) return;
    var d = ev.data || {};
    if (d.source !== 'pex-preview') return;
    if (d.type === 'ready') {
      var vars = {}; S.tokens.forEach(function (t) { vars[t.key] = t.value; });
      toFrame({ type: 'colors', vars: vars });
    }
    if (d.type === 'select' && S.byId[d.id]) selectField(d.id, true);
  });

  /* ---------- Bearbeiten ---------- */
  function selectField(id, fromPreview) {
    S.selected = id;
    if (S.tab !== 'edit') showTab('edit');
    var f = S.byId[id];
    S.query = '';
    var q = $('#q'); if (q) q.value = '';
    renderFields();
    var card = $('[data-fid="' + id + '"]');
    if (card) {
      var det = card.closest('details'); if (det) det.open = true;
      card.classList.add('selected');
      card.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth' });
      var inp = card.querySelector('input[type=text],textarea');
      if (inp && !fromPreview) inp.focus();
      if (inp && fromPreview && matchMedia('(pointer:fine)').matches) inp.focus({ preventScroll: true });
    }
  }
  function hasQuery(f) {
    if (!S.query) return true;
    var q = S.query.toLowerCase();
    return (f.label + ' ' + (f.value || '') + ' ' + (f.group || '') + ' ' + (f.alt || '')).toLowerCase().indexOf(q) >= 0;
  }
  function fieldCard(f) {
    var card = el('div', { class: 'field' + (f.changed ? ' changed' : '') + (S.selected === f.id ? ' selected' : ''), 'data-fid': f.id, 'data-type': f.type });
    var head = el('div', { class: 'fhead' }, el('span', { class: 'flabel', text: typeLabel(f) }));
    if (f.legal) head.appendChild(el('span', { class: 'badge', text: 'Rechtstext' }));
    var reset = el('button', { type: 'button', class: 'linkbtn', text: 'Zurücksetzen', onclick: function () { resetField(f); } });
    head.appendChild(reset);
    card.appendChild(head);
    var onFocus = function () { toFrame({ type: 'focus', id: f.id }); };
    if (f.type === 'image') {
      var url = imgUrl(f);
      var img = el('img', { class: 'thumb', src: url, alt: '' });
      var info = el('div', { class: 'imginfo', 'data-info': f.id });
      var file = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', class: 'sr', id: 'file-' + f.id });
      var crop = el('input', { type: 'checkbox', checked: true, id: 'crop-' + f.id });
      file.addEventListener('change', function () { if (file.files[0]) upload(f, file.files[0], crop.checked, img, info); file.value = ''; });
      card.appendChild(el('div', { class: 'imgrow' }, img, el('div', { class: 'imgside' },
        el('label', { class: 'btn', for: 'file-' + f.id, tabindex: '0', onkeydown: function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); file.click(); } } }, 'Bild ersetzen …'), file,
        el('label', { class: 'check' }, crop, el('span', { text: 'An das Seitenformat anpassen (empfohlen)' })), info)));
      var alt = el('input', { type: 'text', value: f.alt || '', 'aria-label': 'Bildbeschreibung', placeholder: 'Bildbeschreibung (für Blinde und Google)' });
      alt.addEventListener('input', function () { touch(f, { alt: alt.value }); toFrame({ type: 'update', id: f.id, alt: alt.value }); });
      alt.addEventListener('focus', onFocus);
      card.appendChild(alt);
      if (f.under_video) card.appendChild(el('p', { class: 'hint warn', text: 'Hier läuft ein Scroll-Video. Dieses Bild ist nur das Standbild vor dem Start. Videos tauscht das PROJEKT-EX-Team aus.' }));
      var rst = el('button', { type: 'button', class: 'linkbtn', text: 'Original-Bild wiederherstellen', onclick: function () { resetImage(f, img); } });
      card.appendChild(rst);
      return card;
    }
    var multi = f.type === 'textarea' || f.type === 'html' || (f.value || '').indexOf('\n') >= 0;
    var input = multi ? el('textarea', { rows: f.type === 'html' ? 4 : Math.min(8, Math.max(2, Math.ceil((f.value || '').length / 50))), 'aria-label': f.label }) : el('input', { type: 'text', 'aria-label': f.label });
    input.value = f.value || '';
    if (f.type === 'html') input.className = 'code';
    input.addEventListener('input', function () {
      touch(f, { value: input.value });
      toFrame({ type: 'update', id: f.id, value: input.value, kind: (f.type === 'html' || f.html) ? 'html' : 'text', href: f.href });
    });
    input.addEventListener('focus', onFocus);
    card.appendChild(input);
    if (f.type === 'html') card.appendChild(el('p', { class: 'hint', text: 'Dieser Text enthält Formatierungen oder Links in spitzen Klammern. Bitte nur den Wortlaut ändern.' }));
    if (f.type === 'link') {
      if (f.href_edit) {
        var h = el('input', { type: 'text', value: f.href || '', 'aria-label': 'Link-Adresse', placeholder: 'https://… oder tel:… oder mailto:…' });
        h.addEventListener('input', function () { touch(f, { href: h.value }); });
        card.appendChild(el('label', { class: 'sub' }, el('span', { text: 'Link-Adresse' }), h));
      } else {
        card.appendChild(el('p', { class: 'hint', text: 'Verweist auf einen Bereich dieser Website. Die Adresse bleibt fest.' }));
      }
    }
    if (f.tag === 'meta' || f.tag === 'title') card.appendChild(el('p', { class: 'hint', text: 'Erscheint bei Google und beim Teilen, nicht auf der Seite selbst.' }));
    return card;
  }
  function typeLabel(f) {
    var base = f.label || 'Text';
    if (f.type === 'image') return 'Bild: ' + base;
    if (f.type === 'link') return 'Link: ' + base;
    return base.length > 46 ? base.slice(0, 44) + '…' : base;
  }
  function imgUrl(f) { return (S.base || '') + '/' + (f.src || '').replace(/^\//, ''); }
  function resetField(f) {
    if (f.type === 'image') return resetImage(f);
    var l = f.live || {};
    var c = {};
    if (l.value != null) c.value = l.value;
    if (l.href != null) c.href = l.href;
    touch(f, c);
    f.changed = false;
    toFrame({ type: 'update', id: f.id, value: l.value, kind: (f.type === 'html' || f.html) ? 'html' : 'text', href: l.href });
    renderFields();
  }
  function resetImage(f, img) {
    f.src = f.orig_src;
    api('save', { json: { changes: (function () { var o = {}; o[f.id] = { reset_image: true }; return o; })() } }).then(function (j) {
      setDirty(j.changes); f.changed = false; loadFrame(); renderFields();
    }).catch(function (e) { say(e.message, 'err'); });
  }
  function upload(f, file, crop, img, info) {
    info.textContent = 'Bild wird verkleinert und gespeichert …';
    var fd = new FormData(); fd.append('field', f.id); fd.append('file', file); fd.append('crop', crop ? '1' : '0');
    flushNow().then(function () { return api('upload', { form: fd }); }).then(function (j) {
      f.src = j.src; f.changed = true;
      img.src = j.url + '?t=' + Date.now();
      info.textContent = '';
      info.appendChild(el('span', { class: 'ok', text: 'Fertig: ' + fmtBytes(j.orig_bytes) + ' → ' + fmtBytes(j.bytes) + ' (' + j.w + ' × ' + j.h + ' Pixel)' }));
      (j.hints || []).forEach(function (h) { info.appendChild(el('span', { class: 'warn', text: h })); });
      setDirty(j.changes);
      toFrame({ type: 'update', id: f.id, src: j.url + '?t=' + Date.now() });
      var card = $('[data-fid="' + f.id + '"]'); if (card) card.classList.add('changed');
    }).catch(function (e) { info.textContent = ''; info.appendChild(el('span', { class: 'err', text: e.message })); });
  }
  function renderFields() {
    var host = $('#fields'); if (!host) return;
    host.textContent = '';
    var groups = [], map = {};
    S.fields.forEach(function (f) {
      if (!hasQuery(f)) return;
      var g = f.group || 'Seite';
      if (!map[g]) { map[g] = []; groups.push(g); }
      map[g].push(f);
    });
    if (!groups.length) host.appendChild(el('p', { class: 'empty', text: 'Nichts gefunden.' }));
    groups.forEach(function (g, i) {
      var open = !!S.query || map[g].some(function (f) { return f.id === S.selected; }) || (!S.query && i < 1);
      var det = el('details', { class: 'grp' }, el('summary', {}, el('span', { text: g }), el('em', { text: String(map[g].length) })));
      if (open) det.open = true;
      var wrap = el('div', { class: 'grpbody' });
      map[g].forEach(function (f) { wrap.appendChild(fieldCard(f)); });
      det.appendChild(wrap);
      host.appendChild(det);
    });
  }
  function tabEdit() {
    var page = S.pages.filter(function (p) { return p.slug === S.slug; })[0] || {};
    var box = el('div', {});
    if (page.legal) box.appendChild(el('p', { class: 'msg warn', text: 'Rechtstext-Seite: Änderungen werden im Protokoll festgehalten. Für den Inhalt sind Sie als Betreiber verantwortlich.' }));
    var q = el('input', { type: 'search', id: 'q', placeholder: 'Suchen, z. B. „Telefon“ oder „Preis“', 'aria-label': 'Texte suchen', value: S.query });
    q.addEventListener('input', function () { S.query = q.value; renderFields(); });
    box.appendChild(q);
    box.appendChild(el('div', { id: 'fields' }));
    tabbody.appendChild(box);
    renderFields();
  }

  /* ---------- Kontakt ---------- */
  function tabContact() {
    if (S.note) { tabbody.appendChild(el('p', { class: 'msg ok', role: 'status', text: S.note })); S.note = ''; }
    tabbody.appendChild(el('p', { class: 'lead', text: 'Telefonnummer oder E-Mail-Adresse ändern Sie hier einmal. Sie wird auf allen Seiten ersetzt: im Text, im Link und in den Daten für Google.' }));
    api('state').then(function (j) {
      S.contacts = j.contacts;
      if (!j.contacts.length) tabbody.appendChild(el('p', { class: 'empty', text: 'Keine Telefonnummer oder E-Mail-Adresse als Link gefunden. Einzelne Angaben ändern Sie unter „Bearbeiten“.' }));
      j.contacts.forEach(function (c) {
        var isTel = c.kind === 'tel';
        var now = c.texts[0] || c.href.replace(/^(tel:|mailto:)/i, '');
        var inp = el('input', { type: isTel ? 'tel' : 'email', value: now, 'aria-label': isTel ? 'Neue Telefonnummer' : 'Neue E-Mail-Adresse', autocomplete: 'off' });
        var msg = el('p', { class: 'hint', role: 'status' });
        var cur = el('p', { class: 'hint', text: 'Aktuell: ' + now });
        var btn = el('button', { type: 'button', class: 'btn primary', text: 'Überall ändern', onclick: function () {
          msg.textContent = '';
          flushNow().then(function () { return api('contact', { json: { href: c.href, value: inp.value } }); }).then(function (j2) {
            setDirty(j2.changes);
            S.note = 'Geändert an ' + j2.replaced + ' Stellen. Noch nicht veröffentlicht.';
            return loadPage().then(function () { loadFrame(); showTab('contact'); });
          }).catch(function (e) { msg.className = 'hint err'; msg.textContent = e.message; });
        } });
        tabbody.appendChild(el('div', { class: 'field' },
          el('div', { class: 'fhead' }, el('span', { class: 'flabel', text: isTel ? 'Telefon' : 'E-Mail' }), el('span', { class: 'badge', text: c.count + '× auf der Website' })),
          cur, inp, btn, msg));
      });
    }).catch(function (e) { tabbody.appendChild(el('p', { class: 'err', text: e.message })); });
  }

  /* ---------- Farben ---------- */
  function tabColors() {
    tabbody.appendChild(el('p', { class: 'lead', text: 'Hier ändern Sie die Grundfarben der Website. Die Vorschau zeigt sofort, wie es wirkt. Schriften und Animationen bleiben unverändert.' }));
    if (!S.tokens.length) tabbody.appendChild(el('p', { class: 'empty', text: 'Auf dieser Website lassen sich keine Farben einstellen.' }));
    S.tokens.forEach(function (t) {
      var hex6 = function (v) { return v.length === 4 ? '#' + v[1] + v[1] + v[2] + v[2] + v[3] + v[3] : v; };
      var pick = el('input', { type: 'color', value: hex6(t.value), 'aria-label': t.label + ' Farbe' });
      var txt = el('input', { type: 'text', value: t.value, maxlength: '7', 'aria-label': t.label + ' Farbwert', class: 'hex' });
      function set(v) {
        if (!/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(v)) return;
        t.value = v; S.tokPending[t.key] = v; queueSave();
        var vars = {}; S.tokens.forEach(function (x) { vars[x.key] = x.value; }); toFrame({ type: 'colors', vars: vars });
      }
      pick.addEventListener('input', function () { txt.value = pick.value; set(pick.value); });
      txt.addEventListener('input', function () { if (/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(txt.value)) { pick.value = hex6(txt.value); set(txt.value); } });
      tabbody.appendChild(el('div', { class: 'field color' }, el('div', { class: 'fhead' }, el('span', { class: 'flabel', text: t.label })),
        el('div', { class: 'crow' }, pick, txt, el('button', { type: 'button', class: 'linkbtn', text: 'Original', onclick: function () { txt.value = t.orig; pick.value = hex6(t.orig); set(t.orig); } }))));
    });
  }

  /* ---------- Versionen ---------- */
  function tabVersions() {
    tabbody.appendChild(el('p', { class: 'lead', text: 'Vor jeder Veröffentlichung wird der alte Stand gesichert. Mit „Wiederherstellen“ kehren Sie zu einem früheren Stand zurück. Auch das lässt sich wieder rückgängig machen.' }));
    if (S.dirty > 0) {
      tabbody.appendChild(el('div', { class: 'ver' }, el('div', {}, el('strong', { text: 'Entwurf (nicht veröffentlicht)' }), el('span', { class: 'hint', text: S.dirty + (S.dirty === 1 ? ' Änderung' : ' Änderungen') })),
        el('button', { type: 'button', class: 'btn', id: 'discard', text: 'Verwerfen', onclick: function () {
          dialog('Entwurf verwerfen?', el('p', { text: 'Alle noch nicht veröffentlichten Änderungen gehen verloren. Die veröffentlichte Website bleibt unverändert.' }), [
            { label: 'Abbrechen' },
            { label: 'Verwerfen', primary: true, run: function () {
              say('Wird verworfen …', 'busy');
              api('discard', { json: {} }).then(function () { return reloadAll(); }).then(function () { say('Entwurf verworfen', 'ok'); }).catch(function (e) { say(e.message, 'err'); });
            } }]);
        } })));
    }
    var host = el('div', {}); tabbody.appendChild(host);
    api('versions').then(function (j) {
      if (!j.versions.length) host.appendChild(el('p', { class: 'empty', text: 'Noch keine Versionen. Sie entstehen beim ersten Veröffentlichen.' }));
      j.versions.forEach(function (v) {
        var what = { publish: 'Vor einer Veröffentlichung', 'vor-wiederherstellen': 'Vor einer Wiederherstellung' }[v.action] || v.action;
        host.appendChild(el('div', { class: 'ver' }, el('div', {}, el('strong', { text: fmtDate(v.ts) }), el('span', { class: 'hint', text: what + (v.note ? ' · ' + v.note : '') })),
          el('button', { type: 'button', class: 'btn', text: 'Wiederherstellen', onclick: function () { confirmRestore(v.id, fmtDate(v.ts)); } })));
      });
    }).catch(function (e) { host.appendChild(el('p', { class: 'err', text: e.message })); });
  }
  function confirmRestore(id, when) {
    dialog('Stand vom ' + when + ' wiederherstellen?', el('p', { text: 'Die Website wird auf diesen Stand zurückgesetzt. Nicht veröffentlichte Änderungen im Entwurf gehen dabei verloren. Der heutige Stand wird vorher gesichert.' }), [
      { label: 'Abbrechen' },
      { label: 'Wiederherstellen', primary: true, run: function () {
        say('Wird wiederhergestellt …', 'busy');
        api('restore', { json: { id: id } }).then(function () { return reloadAll(); }).then(function () { say('Stand wiederhergestellt', 'ok'); }).catch(function (e) { say(e.message, 'err'); });
      } }]);
  }

  /* ---------- Mehr ---------- */
  function tabMore() {
    var b = tabbody;
    b.appendChild(el('h3', { text: 'Sicherung' }));
    b.appendChild(el('p', { class: 'hint', text: 'Lädt alle Texte, Seiten und Ihre hochgeladenen Bilder als ZIP-Datei herunter (ohne Passwörter).' }));
    b.appendChild(S.caps.zip ? el('a', { class: 'btn', href: 'api.php?a=backup', text: 'Sicherung herunterladen' }) : el('p', { class: 'warn', text: 'Auf diesem Webspace ist ZIP nicht verfügbar. Die automatischen Versionen bleiben aktiv.' }));

    b.appendChild(el('h3', { text: 'Konto' }));
    if (S.mustChange) b.appendChild(el('p', { class: 'msg warn', text: 'Bitte legen Sie jetzt ein eigenes Passwort fest. Bis dahin kann nichts veröffentlicht werden.' }));
    var cur = el('input', { type: 'password', autocomplete: 'current-password', 'aria-label': 'Aktuelles Passwort' });
    var nw = el('input', { type: 'password', autocomplete: 'new-password', minlength: '10', 'aria-label': 'Neues Passwort' });
    var nw2 = el('input', { type: 'password', autocomplete: 'new-password', minlength: '10', 'aria-label': 'Neues Passwort wiederholen' });
    var em = el('input', { type: 'email', autocomplete: 'email', value: S.email || '', 'aria-label': 'E-Mail für „Passwort vergessen“' });
    var pm = el('p', { class: 'hint' });
    b.appendChild(el('form', { class: 'acct', onsubmit: function (e) {
      e.preventDefault(); pm.className = 'hint'; pm.textContent = '';
      if (nw.value !== nw2.value) { pm.className = 'hint err'; pm.textContent = 'Die beiden neuen Passwörter sind nicht gleich.'; return; }
      api('password', { json: { current: cur.value, new: nw.value, email: em.value } }).then(function () {
        pm.className = 'hint ok'; pm.textContent = 'Passwort gespeichert.'; S.mustChange = false; cur.value = nw.value = nw2.value = '';
      }).catch(function (er) { pm.className = 'hint err'; pm.textContent = er.message; });
    } },
      el('label', {}, el('span', { text: 'Aktuelles Passwort' }), cur),
      el('label', {}, el('span', { text: 'Neues Passwort (mindestens 10 Zeichen)' }), nw),
      el('label', {}, el('span', { text: 'Neues Passwort wiederholen' }), nw2),
      el('label', {}, el('span', { text: 'E-Mail-Adresse für „Passwort vergessen“' }), em),
      el('button', { class: 'btn primary', type: 'submit', text: 'Speichern' }), pm));

    b.appendChild(el('h3', { text: 'Protokoll' }));
    var logHost = el('div', { class: 'log' });
    b.appendChild(el('button', { type: 'button', class: 'btn', text: 'Letzte Änderungen anzeigen', onclick: function () {
      api('audit').then(function (j) {
        logHost.textContent = '';
        j.log.forEach(function (l) {
          var t = { publish: 'Veröffentlicht', login: 'Angemeldet', logout: 'Abgemeldet', restore: 'Stand wiederhergestellt', upload: 'Bild hochgeladen', contact: 'Kontaktdaten geändert', password_change: 'Passwort geändert', backup: 'Sicherung geladen', discard: 'Entwurf verworfen', login_failed: 'Fehlgeschlagene Anmeldung' }[l.action] || l.action;
          var row = el('div', { class: 'logrow' + (l.legal ? ' legal' : '') }, el('span', { text: fmtDate(l.ts) }), el('strong', { text: t + (l.legal ? ' (mit Rechtstexten)' : '') }));
          logHost.appendChild(row);
          ((l.detail && l.detail.legal) || []).forEach(function (x) {
            logHost.appendChild(el('div', { class: 'logdetail' }, el('b', { text: x.page + ' · ' + x.label }), el('div', { text: 'Vorher: ' + x.old }), el('div', { text: 'Nachher: ' + x.new })));
          });
        });
        if (!j.log.length) logHost.appendChild(el('p', { class: 'empty', text: 'Noch keine Einträge.' }));
      }).catch(function (e) { logHost.textContent = e.message; });
    } }));
    b.appendChild(logHost);

    b.appendChild(el('h3', { text: 'Kurzanleitung' }));
    var help = el('div', { class: 'help' });
    ['Texte: In der Vorschau auf den Text tippen, rechts ändern. Die Vorschau zeigt es sofort.',
     'Bilder: In „Bearbeiten“ das Bild suchen und „Bild ersetzen“ wählen. Größe und Format passen wir automatisch an.',
     'Telefon und E-Mail: Reiter „Kontakt“, einmal ändern, gilt überall.',
     'Erst „Veröffentlichen“ macht Änderungen für Besucher sichtbar. Vorher sieht nur Sie den Entwurf.',
     'Etwas falsch gemacht? „Rückgängig“ oder Reiter „Versionen“.',
     'Passwort vergessen? Auf der Anmeldeseite „Passwort vergessen?“ wählen.'].forEach(function (t) { help.appendChild(el('p', { text: t })); });
    b.appendChild(help);
    b.appendChild(el('button', { type: 'button', class: 'btn', text: 'Abmelden', onclick: function () { $('#logout-form').submit(); } }));
    b.appendChild(el('p', { class: 'hint', text: 'PROJEKT EX Seiten-Editor ' + (S.v || '') }));
  }

  function showTab(t) {
    S.tab = t;
    document.querySelectorAll('.tabs [role=tab]').forEach(function (b) { b.setAttribute('aria-selected', b.getAttribute('data-tab') === t ? 'true' : 'false'); });
    tabbody.textContent = '';
    tabbody.scrollTop = 0;
    ({ edit: tabEdit, contact: tabContact, colors: tabColors, versions: tabVersions, more: tabMore })[t]();
  }

  /* ---------- Laden ---------- */
  function loadPage() {
    return api('page', { q: '&slug=' + encodeURIComponent(S.slug) }).then(function (j) {
      S.fields = j.fields; S.byId = {};
      j.fields.forEach(function (f) { S.byId[f.id] = f; });
    });
  }
  function reloadAll() {
    return api('state').then(function (j) {
      S.pages = j.pages; S.tokens = j.tokens; S.base = j.base; S.caps = j.caps; S.email = j.email; S.v = j.v;
      if (!S.pages.some(function (p) { return p.slug === S.slug; })) S.slug = S.pages[0].slug;
      fillSelect(); setDirty(j.changes);
      return loadPage();
    }).then(function () { loadFrame(); showTab(S.tab); });
  }
  function fillSelect() {
    var s = $('#page'); s.textContent = '';
    S.pages.forEach(function (p) { var o = el('option', { value: p.slug, text: p.title || p.slug }); if (p.slug === S.slug) o.selected = true; s.appendChild(o); });
  }

  /* ---------- Veröffentlichen / Rückgängig ---------- */
  $('#publish').addEventListener('click', function () {
    flushNow().then(function () { return api('diff'); }).then(function (j) {
      if (S.mustChange) {
        dialog('Erst ein eigenes Passwort festlegen', el('p', { text: 'Aus Sicherheitsgründen ändern Sie bitte zuerst das Startpasswort unter „Mehr“ → „Konto“.' }), [{ label: 'Zu „Mehr“', primary: true, run: function () { showTab('more'); } }]);
        return;
      }
      var list = el('ul', { class: 'difflist' });
      j.changes.forEach(function (c) {
        var li = el('li', {}, el('strong', { text: c.page + ' · ' + (c.label || '').slice(0, 50) + (c.legal ? '  (Rechtstext)' : '') }));
        if (c.kind === 'image') li.appendChild(el('div', { class: 'd-new', text: 'Neues Bild' }));
        else { var plain = function (v) { return String(v).replace(/<[^>]+>/g, ''); }; li.appendChild(el('div', { class: 'd-old', text: plain(c.old) })); li.appendChild(el('div', { class: 'd-new', text: plain(c.new) })); }
        list.appendChild(li);
      });
      dialog('Jetzt veröffentlichen?', el('div', {}, el('p', { text: j.changes.length + ' Änderung(en) werden für alle Besucher sichtbar. Der bisherige Stand wird gesichert und lässt sich zurückholen.' }), list), [
        { label: 'Abbrechen' },
        { label: 'Veröffentlichen', primary: true, run: doPublish }]);
    }).catch(function (e) { say(e.message, 'err'); });
  });
  function doPublish() {
    say('Wird veröffentlicht …', 'busy');
    api('publish', { post: true }).then(function (j) {
      var warn = (j.warnings || []).join(' ');
      return reloadAll().then(function () { say(warn ? 'Veröffentlicht. Hinweis: ' + warn : 'Veröffentlicht um ' + new Date().toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }), warn ? 'warn' : 'ok'); });
    }).catch(function (e) { say('Nicht veröffentlicht: ' + e.message, 'err'); });
  }
  $('#undo').addEventListener('click', function () {
    dialog('Letzte Veröffentlichung rückgängig machen?', el('p', { text: 'Die Website kehrt zum Stand vor der letzten Veröffentlichung zurück. Nicht veröffentlichte Änderungen im Entwurf gehen verloren. Ein zweiter Klick auf „Rückgängig“ holt den neueren Stand wieder zurück.' }), [
      { label: 'Abbrechen' },
      { label: 'Rückgängig machen', primary: true, run: function () {
        say('Wird zurückgesetzt …', 'busy');
        api('restore', { json: { id: 'latest' } }).then(function () { return reloadAll(); }).then(function () { say('Zurückgesetzt auf den vorherigen Stand', 'ok'); }).catch(function (e) { say(e.message, 'err'); });
      } }]);
  });

  /* ---------- Steuerung ---------- */
  $('#page').addEventListener('change', function (e) {
    flushNow().then(function () { S.slug = e.target.value; S.selected = ''; return loadPage(); }).then(function () { loadFrame(); if (S.tab === 'edit') showTab('edit'); });
  });
  document.querySelectorAll('.seg button').forEach(function (b) {
    b.addEventListener('click', function () {
      document.querySelectorAll('.seg button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      $('#frame-wrap').className = 'frame-wrap ' + b.getAttribute('data-w');
    });
  });
  document.querySelectorAll('.tabs [role=tab]').forEach(function (b) { b.addEventListener('click', function () { flushNow().then(function () { showTab(b.getAttribute('data-tab')); }); }); });
  window.addEventListener('beforeunload', function (e) { if (Object.keys(S.pending).length || Object.keys(S.tokPending).length) { e.preventDefault(); e.returnValue = ''; } });
  window.addEventListener('pagehide', function () {
    if (Object.keys(S.pending).length && navigator.sendBeacon) { /* Autosave läuft nach 650 ms, hier nur Hinweis */ }
  });
  var firstFrame = true;
  frame.addEventListener('load', function () { $('#stage-hint').classList.add('gone'); });

  reloadAll().then(function () {
    if (S.mustChange) say('Bitte zuerst unter „Mehr“ ein eigenes Passwort festlegen', 'warn');
  }).catch(function (e) { say('Laden fehlgeschlagen: ' + e.message, 'err'); });
})();
