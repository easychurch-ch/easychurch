// EasyChurch – kleine Helfer im Browser (Anmelde-Menü, Dunkelmodus, Filter, Suche)
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  // Anmelde-Menü
  var btn = $('#user-btn'), pop = $('#user-pop');
  function setPop(open) {
    if (!pop) return;
    pop.classList.toggle('open', open);
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) { var f = $('input[name="username"]', pop); if (f) setTimeout(function () { f.focus(); }, 30); }
  }
  if (btn) btn.addEventListener('click', function (e) { e.stopPropagation(); setPop(!pop.classList.contains('open')); });
  document.addEventListener('click', function (e) { if (pop && pop.classList.contains('open') && !pop.contains(e.target)) setPop(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setPop(false); });
  $$('[data-open-login]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      if (!pop) return;
      e.preventDefault(); e.stopPropagation();
      window.scrollTo({ top: 0, behavior: 'smooth' });
      setPop(true);
    });
  });

  // Glocke: Fenster mit neuen Meldungen (ohne JavaScript führt der Link zu den privaten Chats)
  var bell = $('#bell-btn'), bellPop = $('#bell-pop');
  function setBell(open) { bellPop.classList.toggle('open', open); bell.setAttribute('aria-expanded', open ? 'true' : 'false'); }
  if (bell && bellPop) {
    bell.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault(); setBell(!bellPop.classList.contains('open'));
    });
    bell.addEventListener('keydown', function (e) { if (e.key === ' ') { e.preventDefault(); bell.click(); } });
    document.addEventListener('click', function (e) { if (!bell.parentNode.contains(e.target)) setBell(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setBell(false); });
  }

  // Seitenleiste: Hauptmenü <-> Einstellungen (Slide)
  var side = $('#side'), gear = $('#settings-btn'), back = $('#settings-back');
  if (side) requestAnimationFrame(function () { requestAnimationFrame(function () { side.classList.remove('no-anim'); }); });
  function showSettings(on) {
    if (!side) return;
    side.classList.toggle('show-settings', on);
    if (gear) gear.setAttribute('aria-expanded', on ? 'true' : 'false');
    var m = $('.panel-main', side), s = $('.panel-settings', side);
    // inert hält die verdeckte Ebene aus Tastatur, Klicks und Screenreader heraus
    if (m) { m.setAttribute('aria-hidden', on ? 'true' : 'false'); m.inert = on; }
    if (s) { s.setAttribute('aria-hidden', on ? 'false' : 'true'); s.inert = !on; }
    if (gear) gear.classList.toggle('active', on);
  }
  if (gear) gear.addEventListener('click', function () { showSettings(!side.classList.contains('show-settings')); });
  if (back) back.addEventListener('click', function () { showSettings(false); });

  // Dunkelmodus
  var mode = $('#mode-btn');
  if (mode) mode.addEventListener('click', function () {
    var dark = document.documentElement.dataset.theme !== 'dark';
    if (dark) document.documentElement.dataset.theme = 'dark'; else delete document.documentElement.dataset.theme;
    try { localStorage.setItem('ec-theme', dark ? 'dark' : 'light'); } catch (e) {}
  });

  // Filter (Termingruppen / Objekte), gespeichert im Browser
  $$('[data-filter-scope]').forEach(function (box) {
    if (box.dataset.bound) return;
    var scope = box.getAttribute('data-filter-scope');
    var boxes = $$('[data-filter-scope="' + scope + '"]');
    boxes.forEach(function (b) { b.dataset.bound = '1'; });
    var store = 'ec-filter-' + scope;
    var state = {};
    try { state = JSON.parse(localStorage.getItem(store) || '{}'); } catch (e) {}

    function apply() {
      boxes.forEach(function (b) {
        $$('[data-filter-key]', b).forEach(function (cb) { cb.checked = state['k' + cb.getAttribute('data-filter-key')] !== false; });
        var pub = $('[data-filter-published]', b); if (pub) pub.checked = !!state.pub;
      });
      $$('[data-filter-target="' + scope + '"] [data-g]').forEach(function (el) {
        var hide = state['k' + el.getAttribute('data-g')] === false || (state.pub && el.getAttribute('data-pub') === '0');
        if (hide) el.setAttribute('data-hidden', '1'); else el.removeAttribute('data-hidden');
      });
      // leere Tagesblöcke ausblenden
      $$('[data-filter-target="' + scope + '"] .day-block').forEach(function (d) {
        var any = $$('[data-g]', d).some(function (x) { return !x.hasAttribute('data-hidden'); });
        if (any) d.removeAttribute('data-hidden'); else d.setAttribute('data-hidden', '1');
      });
      // Punkt an der Lasche (Handy), wenn etwas ausgeblendet ist
      boxes.forEach(function (b) {
        var dr = b.closest('[data-drawer]'), tab = dr && $('[data-drawer-open="' + dr.id + '"]');
        if (tab) tab.classList.toggle('on', !!state.pub || $$('[data-filter-key]', b).some(function (cb) { return !cb.checked; }));
      });
      try { localStorage.setItem(store, JSON.stringify(state)); } catch (e) {}
    }
    boxes.forEach(function (b) {
      b.addEventListener('change', function (e) {
        var t = e.target;
        if (t.hasAttribute('data-filter-key')) state['k' + t.getAttribute('data-filter-key')] = t.checked;
        else if (t.hasAttribute('data-filter-published')) state.pub = t.checked;
        else return;
        apply();
      });
      var all = $('[data-filter-all]', b), none = $('[data-filter-none]', b);
      if (all) all.addEventListener('click', function (e) { e.preventDefault(); var p = state.pub; state = { pub: p }; apply(); });
      if (none) none.addEventListener('click', function (e) {
        e.preventDefault();
        $$('[data-filter-key]', b).forEach(function (cb) { state['k' + cb.getAttribute('data-filter-key')] = false; });
        apply();
      });
    });
    apply();
  });

  // «Mehr» in der unteren Leiste (Handy/Tablet): Blatt mit den übrigen Menüpunkten; Tippen daneben, Esc oder Kreuz schliesst
  var more = $('#more-menu'), moreBtn = $('#more-btn');
  if (more && moreBtn) {
    moreBtn.addEventListener('click', function () { more.showModal(); moreBtn.setAttribute('aria-expanded', 'true'); });
    more.addEventListener('close', function () { moreBtn.setAttribute('aria-expanded', 'false'); });
    more.addEventListener('click', function (e) { if (e.target === more || e.target.closest('[data-more-close]')) more.close(); });
    // Drehen auf PC-Breite oder Zurück im Browser: nicht offen stehen lassen
    window.matchMedia('(min-width: 1024px)').addEventListener('change', function () { more.close(); });
    window.addEventListener('pagehide', function () { more.close(); });
  }

  // Schublade rechts auf Handy/Tablet: Lasche öffnet, Auswahl/Wischen/Tippen daneben/Esc schliesst. Auf dem PC steht die Leiste fest.
  $$('[data-drawer]').forEach(function (dr) {
    var tab = $('[data-drawer-open="' + dr.id + '"]'), close = $('[data-drawer-close]', dr);
    if (!tab) return;
    var small = window.matchMedia('(max-width: 1023px)'), timer = null, touched = false, start = null;
    var shade = document.createElement('div');
    shade.className = 'drawer-back';
    dr.parentNode.insertBefore(shade, dr);

    function isOpen() { return dr.classList.contains('open'); }
    function set(open, focus) {
      clearTimeout(timer);
      if (open === isOpen()) return;
      dr.classList.toggle('open', open);
      shade.classList.toggle('open', open);
      document.body.classList.toggle('drawer-open', open);
      tab.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (focus !== false) (open ? close : tab).focus({ preventScroll: true });
    }
    tab.addEventListener('click', function () { set(true); });
    close.addEventListener('click', function () { set(false); });
    shade.addEventListener('click', function () { set(false); });
    document.addEventListener('keydown', function (e) {
      if (!isOpen()) return;
      touched = false;
      if (e.key === 'Escape') set(false);
      if (e.key !== 'Tab') return;
      // Tabulator bleibt in der offenen Schublade
      var f = $$('a[href], button, input, select, summary', dr).filter(function (x) { return x.offsetParent !== null; });
      var first = f[0], last = f[f.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    });

    // Nach dem Antippen kurz offen lassen, damit man mehrere wählen kann; jede weitere Berührung verlängert.
    // Mit der Tastatur und nach «Keine» (danach wählt man erst aus) bleibt sie offen.
    function later() { clearTimeout(timer); if (isOpen() && touched) timer = setTimeout(function () { set(false); }, 1200); }
    dr.addEventListener('pointerdown', function () { touched = true; clearTimeout(timer); });
    dr.addEventListener('scroll', function () { clearTimeout(timer); });
    dr.addEventListener('change', later);
    dr.addEventListener('click', function (e) { if (e.target.closest('[data-filter-all]')) later(); });

    // Nach rechts wischen schliesst
    dr.addEventListener('touchstart', function (e) { start = e.touches.length === 1 ? { x: e.touches[0].clientX, y: e.touches[0].clientY } : null; }, { passive: true });
    dr.addEventListener('touchend', function (e) {
      if (!start) return;
      var t = e.changedTouches[0];
      if (t.clientX - start.x > 60 && Math.abs(t.clientY - start.y) < 50) set(false);
      start = null;
    });

    // Seite wurde durch eine Auswahl in der Schublade neu geladen: nochmals kurz offen, damit man weitere wählen kann
    if (dr.hasAttribute('data-drawer-resume')) {
      set(true, false);
      dr.scrollTop = Number(dr.getAttribute('data-drawer-resume')) || 0;
      if (!dr.hasAttribute('data-drawer-stay')) setTimeout(function () { timer = setTimeout(function () { set(false, false); }, 2500); }, 100);   // erst nach dem Scrollen, sonst hält dieses die Schublade offen
    }

    small.addEventListener('change', function () { set(false, false); });
    window.addEventListener('pagehide', function () { set(false, false); });
  });

  // Live-Suche in der Terminliste
  var live = $('[data-live-search]');
  if (live) live.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter') return;
    var p = new URLSearchParams();
    p.set('m', live.getAttribute('data-m'));
    if (live.getAttribute('data-view')) p.set('view', 'month');
    if (live.value.trim()) p.set('q', live.value.trim());
    window.location.href = live.getAttribute('data-base') + '?' + p.toString();
  });
  if (live) live.addEventListener('input', function () {
    var q = live.value.trim().toLowerCase();
    $$('.day-list .ev[data-text]').forEach(function (li) {
      li.style.display = !q || li.getAttribute('data-text').indexOf(q) >= 0 ? '' : 'none';
    });
    $$('.day-list .day-block').forEach(function (d) {
      var any = $$('.ev', d).some(function (x) { return x.style.display !== 'none' && !x.hasAttribute('data-hidden'); });
      d.style.display = any ? '' : 'none';
    });
  });

  // Knöpfe mit Ziel-Adresse
  $$('button[data-href]').forEach(function (b) {
    b.addEventListener('click', function () { window.location.href = b.getAttribute('data-href'); });
  });

  // Terminfinder: weiteren Vorschlag hinzufügen
  $$('[data-add-option]').forEach(function (b) {
    b.addEventListener('click', function () {
      var box = $('#poll-opts'), row = box && box.lastElementChild;
      if (!row) return;
      var c = row.cloneNode(true);
      $$('input', c).forEach(function (inp) { if (inp.type === 'date') inp.value = ''; });
      box.appendChild(c);
    });
  });

  // Dienstplan: Einteilen mit Enter
  $$('.slot-add input').forEach(function (inp) {
    inp.addEventListener('change', function () { if (inp.value.trim()) inp.form.submit(); });
  });

  // (Statische Vorschau des Prototyps entfällt in der Laravel-Anwendung)
  if (false) {
    $$('form[method="post"]').forEach(function (f) {
      f.addEventListener('submit', function (e) {
        e.preventDefault();
        var box = $('.static-note', f);
        if (!box) {
          f.appendChild(box);
        }
      });
    });
  }

  // Hauptmenü: untergeordnete Menüpunkte auf- und zuklappen
  $$('[data-nav-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var open = b.getAttribute('aria-expanded') !== 'true';
      b.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.getElementById(b.getAttribute('aria-controls')).hidden = !open;
    });
  });

  // Rückfragen vor dem Löschen
  $$('[data-confirm]:not(form)').forEach(function (el) {
    el.addEventListener('click', function (e) { if (!window.confirm(el.getAttribute('data-confirm'))) e.preventDefault(); });
  });

  // Dasselbe für ganze Formulare: nachfragen, bevor es gesendet wird
  document.addEventListener('submit', function (e) {
    var text = e.target.getAttribute('data-confirm');
    if (text && !e.defaultPrevented && !window.confirm(text)) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);
  // Auswahl sendet das Formular sofort («value»: nur, wenn etwas gewählt ist)
  document.addEventListener('change', function (e) {
    var mode = e.target.getAttribute && e.target.getAttribute('data-autosubmit');
    if (mode === null || mode === undefined || (mode === 'value' && !e.target.value)) return;
    if (e.target.form.requestSubmit) e.target.form.requestSubmit(); else e.target.form.submit();
  });
  document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('[data-print]')) window.print(); });
  // Fehlende Profilbilder weglassen (darunter stehen die Initialen)
  function dropBroken(img) { if (img.tagName === 'IMG' && img.hasAttribute('data-drop-broken')) img.remove(); }
  document.addEventListener('error', function (e) { dropBroken(e.target); }, true);
  $$('img[data-drop-broken]').forEach(function (img) { if (img.getAttribute('src') && img.complete && !img.naturalWidth) dropBroken(img); });
  // Eingebettete Seiten: Ladeanzeige weg, sobald der Rahmen geladen ist
  $$('iframe.plugin-frame').forEach(function (f) {
    var done = function () { f.parentElement.classList.remove('is-loading'); };
    f.addEventListener('load', done); window.addEventListener('load', done);
  });

  // Auswahlwerte nur bei Feldtyp «Auswahlliste»
  $$('[data-toggle-options]').forEach(function (sel) {
    var form = sel.form, box = form && $('[data-options]', form);
    function t() { if (box) box.hidden = sel.value !== 'select'; }
    sel.addEventListener('change', t); t();
  });

  // Personenauswahl: Name tippen, Treffer wählen (setzt das versteckte Feld; data-submit sendet das Formular sofort)
  $$('[data-person-picker]').forEach(function (box) {
    var input = $('input[type="search"]', box), hidden = $('input[type="hidden"]', box), list = $('.picker-list', box), timer = null;
    function close() { list.hidden = true; list.innerHTML = ''; }
    function changed() { hidden.dispatchEvent(new Event('change', { bubbles: true })); }
    input.addEventListener('input', function () {
      hidden.value = ''; changed();
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < 2) { close(); return; }
      timer = setTimeout(function () {
        fetch(box.getAttribute('data-url') + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (rows) {
            list.innerHTML = '';
            rows.forEach(function (p) {
              var li = document.createElement('li'), b = document.createElement('button');
              b.type = 'button'; b.innerHTML = p.avatar || ''; b.appendChild(document.createTextNode(p.name + (p.hint ? ' · ' + p.hint : '')));
              b.addEventListener('click', function () {
                hidden.value = p.id; input.value = p.name; close(); changed();
                if (box.hasAttribute('data-submit') && input.form) input.form.requestSubmit();
              });
              li.appendChild(b); list.appendChild(li);
            });
            list.hidden = rows.length === 0;
          });
      }, 200);
    });
    document.addEventListener('click', function (e) { if (!box.contains(e.target)) close(); });
  });

  // Lange Listen zum Ankreuzen: Suchfeld blendet aus, was nicht passt; Angekreuztes bleibt sichtbar
  $$('[data-check-filter]').forEach(function (box) {
    var input = $('input[type="search"]', box);
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase();
      $$('label', box).forEach(function (l) { l.hidden = !$('input', l).checked && l.textContent.toLowerCase().indexOf(q) < 0; });
    });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  });

  // Monats-/Wochen-/Planansicht: Höhe bis zum unteren Bildschirmrand, zu viele Einträge werden zu «+N weitere»
  (function () {
    var boxes = $$('.cal-fit, .fit-scroll');
    if (!boxes.length) return;
    function height() {
      boxes.forEach(function (b) {
        if (window.innerWidth < 1024 && b.classList.contains('week')) { b.style.height = ''; return; }
        b.style.height = '';
        var h = window.innerHeight - b.getBoundingClientRect().top - 28;
        b.style.height = Math.max(h, b.classList.contains('cal') ? 440 : 300) + 'px';
      });
    }
    function fitBox(box, sel, moreHref) {
      var old = $('.cal-more', box); if (old) old.remove();
      var items = $$(sel, box);
      items.forEach(function (i) { i.classList.remove('fit-hide'); });
      if (box.classList.contains('open')) return;
      var visible = items.filter(function (i) { return !i.hasAttribute('data-hidden'); });
      if (box.scrollHeight <= box.clientHeight + 1) return;
      var more = document.createElement(moreHref ? 'a' : 'button');
      more.className = 'cal-more'; if (moreHref) more.href = moreHref; else more.type = 'button';
      box.appendChild(more);
      var n = visible.length;
      while (n > 1 && box.scrollHeight > box.clientHeight + 1) { visible[--n].classList.add('fit-hide'); more.textContent = '+' + (visible.length - n) + ' weitere'; }
      if (n === visible.length) more.remove();
      else if (!moreHref) more.addEventListener('click', function () { box.classList.add('open'); more.remove(); items.forEach(function (i) { i.classList.remove('fit-hide'); }); });
    }
    function fit() {
      height();
      $$('.cal-fit .cal-cell').forEach(function (c) { fitBox(c, '.cal-ev, .res-ev', c.getAttribute('data-more')); });
      $$('.cal-fit .week-items').forEach(function (c) { fitBox(c, '.week-item', null); });
    }
    var t; window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(fit, 80); });
    new MutationObserver(function () { clearTimeout(t); t = setTimeout(fit, 30); }).observe(document.body, { attributes: true, attributeFilter: ['data-hidden'], subtree: true });
    fit(); setTimeout(fit, 300);
  })();

  // Tooltips: Elemente mit data-tip zeigen beim Darüberfahren einen Hinweis (mehrzeilig, nur Text)
  (function () {
    var tip = document.createElement('div'); tip.className = 'ec-tip'; tip.hidden = true; document.body.appendChild(tip);
    function place(e) {
      var x = e.clientX + 14, y = e.clientY + 16, w = tip.offsetWidth, h = tip.offsetHeight;
      if (x + w > window.innerWidth - 8) x = window.innerWidth - w - 8;
      if (y + h > window.innerHeight - 8) y = e.clientY - h - 12;
      tip.style.left = Math.max(8, x) + 'px'; tip.style.top = Math.max(8, y) + 'px';
    }
    document.addEventListener('mouseover', function (e) {
      var el = e.target.closest ? e.target.closest('[data-tip]') : null;
      if (!el) { tip.hidden = true; return; }
      tip.textContent = el.getAttribute('data-tip'); tip.hidden = false; place(e);
    });
    document.addEventListener('mousemove', function (e) { if (!tip.hidden) place(e); });
    document.addEventListener('mouseout', function (e) { if (!e.relatedTarget || !(e.relatedTarget.closest && e.relatedTarget.closest('[data-tip]'))) tip.hidden = true; });
  })();
})();

/* Drei-Punkte-Menüs und «In Zwischenablage kopiert.» */
(function () {
    function fallback(text) {
        var t = document.createElement('textarea');
        t.value = text; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
        document.body.appendChild(t); t.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        t.remove();
        return ok ? Promise.resolve() : Promise.reject(new Error('copy'));
    }
    function write(text) {
        if (navigator.clipboard && window.isSecureContext) { return navigator.clipboard.writeText(text).catch(function () { return fallback(text); }); }
        return fallback(text);
    }
    var timer = null;
    function toast(message) {
        var t = document.getElementById('toast');
        if (!t) { t = document.createElement('div'); t.id = 'toast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
        t.textContent = message; t.classList.add('show');
        clearTimeout(timer); timer = setTimeout(function () { t.classList.remove('show'); }, 2000);
    }
    function closeMenus(except) {
        document.querySelectorAll('details.row-menu[open]').forEach(function (d) { if (d !== except) { d.removeAttribute('open'); } });
    }
    function copied() { toast('In Zwischenablage kopiert.'); }
    function failed() { toast('Kopieren nicht möglich.'); }

    document.addEventListener('click', function (e) {
        closeMenus(e.target.closest('details.row-menu'));
        var one = e.target.closest('[data-copy]');
        if (one) { closeMenus(); write(one.getAttribute('data-copy')).then(copied, failed); return; }
        var many = e.target.closest('[data-copy-url]');
        if (!many) { return; }
        var load = fetch(many.getAttribute('data-copy-url'), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) { throw new Error(); } return r.json(); })
            .then(function (r) { if (!r.count) { throw new Error('leer'); } return r.text; });
        var done = function (p) { p.then(copied, function (err) { toast(err && err.message === 'leer' ? 'Keine E-Mail-Adressen vorhanden.' : 'Kopieren nicht möglich.'); }); };
        var menu = many.closest('details'); if (menu) { menu.removeAttribute('open'); }
        // Safari/iOS erlaubt das Kopieren nach dem Laden nur, wenn die Zwischenablage sofort beim Klick angefragt wird
        if (window.ClipboardItem && navigator.clipboard && navigator.clipboard.write && window.isSecureContext) {
            var item = new ClipboardItem({ 'text/plain': load.then(function (text) { return new Blob([text], { type: 'text/plain' }); }) });
            done(navigator.clipboard.write([item]).catch(function () { return load.then(write); }));
        } else {
            done(load.then(write));
        }
    });

    // Die Tabelle schneidet überstehende Inhalte ab: Menü fest am Bildschirm ausrichten
    document.addEventListener('toggle', function (e) {
        var d = e.target;
        if (!d.classList || !d.classList.contains('row-menu') || !d.open) { return; }
        closeMenus(d);
        var b = d.querySelector('summary').getBoundingClientRect(), p = d.querySelector('.row-panel');
        p.style.left = Math.max(8, b.right - p.offsetWidth) + 'px';
        p.style.top = (b.bottom + p.offsetHeight + 8 > window.innerHeight ? b.top - p.offsetHeight - 4 : b.bottom + 4) + 'px';
    }, true);
    window.addEventListener('scroll', function () { closeMenus(); }, true);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeMenus(); } });
})();

// Hilfe: blaues (i) neben dem Seitentitel und bei Abschnitten öffnet das passende Hilfethema im Fenster
(function () {
  'use strict';
  var dialog = document.getElementById('help-dialog');
  if (!dialog) return;
  var body = document.getElementById('help-dialog-body'), title = dialog.querySelector('#help-dialog-title span'), all = document.getElementById('help-dialog-all');
  var base = dialog.getAttribute('data-url'), cache = {};

  // (i) beim Seitentitel: Thema der Seite (aus der Route), vor dem Untertitel (<small>)
  var main = document.getElementById('main'), page = main && main.getAttribute('data-help-page');
  var h1 = main && main.querySelector('h1');
  if (page && h1 && !h1.querySelector('[data-help]') && !document.querySelector('.help-page')) {
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'help-i'; b.setAttribute('data-help', page);
    b.setAttribute('aria-haspopup', 'dialog'); b.title = 'Hilfe zu dieser Seite'; b.setAttribute('aria-label', 'Hilfe zu dieser Seite');
    b.innerHTML = '<svg class="ic" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill-rule="evenodd" fill="currentColor" d="M12 2a10 10 0 1 1 0 20 10 10 0 0 1 0-20zm-1.2 8.6V17h2.4v-6.4zm0-3.8v2.3h2.4V6.8z"/></svg>';
    var small = h1.querySelector(':scope > small');
    if (small) h1.insertBefore(b, small); else h1.appendChild(b);
  }

  function show(topic) {
    all.href = base + '?t=' + encodeURIComponent(topic) + '#' + topic;
    var fill = function (html) {
      body.innerHTML = html;
      var t = body.querySelector('[data-help-title]');
      title.textContent = t ? t.getAttribute('data-help-title') : 'Hilfe';
      var q = body.querySelectorAll('.help-q');
      if (q.length === 1) q[0].open = true;   // eine einzige Frage gleich offen
    };
    if (cache[topic]) fill(cache[topic]);
    else {
      title.textContent = 'Hilfe'; body.innerHTML = '<p class="muted">Hilfe wird geladen …</p>';
      fetch(base + '/' + encodeURIComponent(topic), { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
        .then(function (r) { if (!r.ok) throw new Error(); return r.text(); })
        .then(function (html) { cache[topic] = html; fill(html); })
        .catch(function () { body.innerHTML = '<p class="muted">Die Hilfe konnte nicht geladen werden. Bitte versuch es nochmals.</p>'; });
    }
    if (!dialog.open) dialog.showModal();
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-help]');
    if (b) { e.preventDefault(); e.stopPropagation(); show(b.getAttribute('data-help')); return; }
    if (e.target === dialog) dialog.close();   // Klick neben das Fenster schliesst es
  });
})();

/* Reservation erfassen: belegte Räume und Geräte zur gewählten Zeit sperren und die Auswahl zusammenfassen (reservations/_pick). */
(function () {
  var pick = document.querySelector('[data-res-pick]');
  if (!pick || !pick.closest('form')) return;
  var form = pick.closest('form'), sum = pick.querySelector('[data-res-sum]');
  var boxes = Array.prototype.slice.call(pick.querySelectorAll('input[name="resources[]"]'));
  var turn = 0, timer = null;

  function label(b) {
    var l = b.closest('label'), n = l.querySelector('.room-name');
    if (n) return n.textContent.trim();
    var copy = l.cloneNode(true), st = copy.querySelector('[data-res-state]');
    if (st) st.remove();
    return copy.textContent.trim();
  }
  function line(text, cls) {
    var s = document.createElement('span');
    if (cls) s.className = cls;
    s.textContent = text;
    sum.appendChild(s);
  }
  function summary() {
    var on = boxes.filter(function (b) { return b.checked; });
    var clash = on.filter(function (b) { return b.closest('label').classList.contains('is-busy'); });
    sum.textContent = '';
    sum.hidden = !on.length;
    if (on.length) line('Ausgewählt: ' + on.map(label).join(', '));
    var rules = [], seen = {};
    on.forEach(function (b) {
      JSON.parse(b.getAttribute('data-rules') || '[]').forEach(function (r) { if (!seen[r.url]) { seen[r.url] = true; rules.push(r); } });
    });
    if (rules.length) {
      line('Bitte beachte die Raumordnung: ', 'rules');
      rules.forEach(function (r, i) {
        var a = document.createElement('a');
        a.href = r.url; a.target = '_blank'; a.textContent = r.name;
        if (i) sum.lastChild.appendChild(document.createTextNode(', '));
        sum.lastChild.appendChild(a);
      });
    }
    if (clash.length) line('Zu dieser Zeit schon belegt: ' + clash.map(label).join(', ') + '. Bitte abwählen oder eine andere Zeit nehmen.', 'clash');
  }
  function parts(b) { return (b.getAttribute('data-parts') || '').split(' ').filter(Boolean); }
  /* Enthält eine gewählte Buchungseinheit denselben Raum, ist die andere nicht mehr wählbar. */
  function shared(b) {
    var own = parts(b);
    return boxes.filter(function (o) { return o !== b && o.checked && parts(o).some(function (p) { return own.indexOf(p) !== -1; }); })[0];
  }
  function lock() {
    boxes.forEach(function (b) {
      var l = b.closest('label'), other = b.checked ? null : shared(b), st = l.querySelector('[data-res-state]');
      l.classList.toggle('is-shared', !!other);
      b.disabled = !b.checked && (!!other || l.classList.contains('is-busy'));   // Gewähltes bleibt anklickbar, damit man es abwählen kann
      st.textContent = other ? 'Raum schon in «' + label(other) + '»' : (st.getAttribute('data-busy') || '');
    });
    summary();
  }
  function apply(busy) {
    boxes.forEach(function (b) {
      var l = b.closest('label'), x = busy[b.value], st = l.querySelector('[data-res-state]');
      var full = !!(x && x.confirmed);
      l.classList.toggle('is-busy', full);
      l.classList.toggle('is-asked', !!x && !full);
      st.setAttribute('data-busy', x ? (full ? 'belegt ' : 'angefragt ') + x.times.join(', ') : '');
    });
    lock();
  }
  function check() {
    var q = ['date', 'start', 'end'].map(function (n) { var f = form.elements[n]; return f ? f.value.slice(0, n === 'date' ? 10 : 5) : ''; });
    var mine = ++turn;
    if (!q[0] || !q[1] || !q[2] || q[2] <= q[1]) { apply({}); return; }
    fetch(pick.getAttribute('data-res-pick') + '?date=' + encodeURIComponent(q[0]) + '&start=' + encodeURIComponent(q[1]) + '&end=' + encodeURIComponent(q[2]), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
      .then(function (d) { if (mine === turn) apply(d.busy || {}); })
      .catch(function () { if (mine === turn) apply({}); });   // ohne Auskunft bleibt alles wählbar, das Speichern prüft nochmals
  }
  form.addEventListener('input', function (e) {
    if (['date', 'start', 'end'].indexOf(e.target.name) === -1) return;
    clearTimeout(timer); timer = setTimeout(check, 250);
  });
  pick.addEventListener('change', lock);
  check();
})();

/* Raumseite: Fotos schon im Browser verkleinern, damit auch Handyfotos unter der Upload-Grenze des Servers bleiben. PDFs bleiben unverändert. */
(function () {
  Array.prototype.forEach.call(document.querySelectorAll('form[data-shrink-photos]'), function (form) {
    var input = form.querySelector('input[type="file"]'), ready = false;
    function shrink(file) {
      return new Promise(function (resolve) {
        if (file.type.indexOf('image/') !== 0) { resolve(file); return; }
        var img = new Image(), url = URL.createObjectURL(file);
        img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };   // der Server meldet, was nicht stimmt
        img.onload = function () {
          var f = Math.min(1, 1800 / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement('canvas');
          c.width = Math.round(img.naturalWidth * f); c.height = Math.round(img.naturalHeight * f);
          var g = c.getContext('2d');
          g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
          URL.revokeObjectURL(url);
          c.toBlob(function (b) { resolve(b ? new File([b], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', .86);
        };
        img.src = url;
      });
    }
    form.addEventListener('submit', function (e) {
      if (ready || !window.DataTransfer) return;
      e.preventDefault();
      form.querySelector('button').disabled = true;
      Promise.all(Array.prototype.map.call(input.files, shrink)).then(function (files) {
        var t = new DataTransfer();
        files.forEach(function (f) { t.items.add(f); });
        input.files = t.files; ready = true;
        form.submit();
      });
    });
  });
})();
