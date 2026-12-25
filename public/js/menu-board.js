/* Darstellung → Menü: Menüpunkte und Abschnitte per Ziehen zusammenstellen (Maus, Finger, Tastatur).
   Der Aufbau steht in den versteckten Feldern layout[] in der Reihenfolge der Seite; hier werden nur Zeilen verschoben und «>» (untergeordnet) gesetzt. */
(function () {
  'use strict';
  var form = document.getElementById('menu-form');
  var board = document.getElementById('mb-board');
  if (!form || !board) return;
  var $$ = function (sel, el) { return Array.prototype.slice.call((el || document).querySelectorAll(sel)); };
  var INDENT = 24;

  /* Fenster */
  $$('dialog', form).forEach(function (dlg) {
    var isNew = dlg.classList.contains('menu-new');
    var fields = $$('input:not([type=hidden]), textarea, select', dlg);
    var open = function () {
      // Pflichtfelder nur bei offenem Fenster, sonst liesse sich die Seite nicht speichern
      $$('[data-required]', dlg).forEach(function (f) { f.required = true; });
      dlg.showModal();
      if (fields[0]) fields[0].focus();
    };
    $$('[data-menu-new="' + dlg.id + '"], [data-dlg="' + dlg.id + '"]').forEach(function (b) { b.addEventListener('click', open); });
    dlg.querySelector('[data-dlg-close]').addEventListener('click', function () { dlg.close(); });
    // «Neu …» abgebrochen: Angaben verwerfen, damit sie beim Speichern der Seite nicht mitgehen
    if (isNew) dlg.addEventListener('close', function () {
      fields.forEach(function (f) {
        f.required = false;
        if (f.tagName === 'SELECT') f.value = /\[icon\]$/.test(f.name) ? 'grid' : /\[level\]$/.test(f.name) ? 'staff' : '';
        else f.value = '';
      });
    });
    if (dlg.hasAttribute('data-open')) open();   // Eingabefehler: Fenster mit den Angaben wieder zeigen
  });
  if (board.classList.contains('mb-readonly')) return;

  /* Ungespeicherte Änderungen */
  var dirty = false;
  var hint = document.getElementById('mb-dirty');
  function changed() { dirty = true; hint.hidden = false; }
  form.addEventListener('input', function (e) { if (!e.target.closest('.menu-new')) changed(); });
  form.addEventListener('submit', function (e) { if (!e.defaultPrevented) dirty = false; });
  window.addEventListener('beforeunload', function (e) { if (dirty) e.preventDefault(); });

  /* Zeilen: untergeordnete stehen eingerückt direkt unter ihrem Hauptpunkt */
  function rows(list) { return $$('.mb-row', list); }
  function isNested(row) { return row.classList.contains('nested'); }
  function setNested(row, on) {
    row.classList.toggle('nested', on);
    row.querySelector('input[name="layout[]"]').value = (on ? '>' : '') + row.dataset.key;
  }
  /** Zeile mit den ihr untergeordneten */
  function block(row) {
    var out = [row];
    if (!isNested(row)) for (var n = row.nextElementSibling; n && isNested(n); n = n.nextElementSibling) out.push(n);
    return out;
  }
  /** Kann eine Zeile hinter prev untergeordnet sein? */
  function canNest(prev) { return !!prev && !prev.classList.contains('pinned'); }
  function refresh() {
    rows(board).forEach(function (row) {
      var b = row.querySelector('[data-indent]');
      if (!b) return;
      var on = isNested(row);
      b.disabled = !on && (block(row).length > 1 || !canNest(row.previousElementSibling));
      b.title = on ? 'Ausrücken: wieder ein eigener Hauptpunkt' : 'Einrücken: dem Punkt darüber unterordnen';
    });
  }
  /** Aus- und einrücken; beim Ausrücken bleiben die folgenden Geschwister beim bisherigen Hauptpunkt */
  function indent(row, on) {
    if (on === isNested(row) || (on && (block(row).length > 1 || !canNest(row.previousElementSibling)))) return;
    if (!on) {
      var last = row;
      while (last.nextElementSibling && isNested(last.nextElementSibling)) last = last.nextElementSibling;
      if (last !== row) last.after(row);
    }
    setNested(row, on);
    changed(); refresh();
  }
  board.addEventListener('click', function (e) {
    var b = e.target.closest('[data-indent]');
    if (b) { var row = b.closest('.mb-row'); indent(row, !isNested(row)); b.focus(); }
  });

  /* Ziehen */
  var drag = null;
  var line = document.createElement('li');
  line.className = 'mb-line';

  function start(e, el, kind) {
    drag = { el: el, kind: kind, x: e.clientX, y: e.clientY, id: e.pointerId, active: false, px: e.clientX, py: e.clientY };
    if (kind === 'row') { drag.items = block(el); drag.nested = isNested(el); }
  }
  function begin() {
    drag.active = true;
    document.body.classList.add('mb-dragging');
    var r = drag.el.getBoundingClientRect();
    drag.dx = drag.x - r.left; drag.dy = drag.y - r.top;
    var ghost = document.createElement('div');
    ghost.className = 'mb-ghost';
    ghost.style.width = r.width + 'px';
    (drag.items || [drag.el]).forEach(function (n) { ghost.appendChild(n.cloneNode(true)); });
    $$('input', ghost).forEach(function (i) { i.removeAttribute('name'); });
    document.body.appendChild(ghost);
    drag.ghost = ghost;
    (drag.items || [drag.el]).forEach(function (n) { n.classList.add('mb-from'); });
    drag.timer = setInterval(scroll, 16);
  }
  function scroll() {
    var edge = 60, h = window.innerHeight;
    var d = drag.py < edge ? -10 : drag.py > h - edge ? 10 : 0;
    if (d) { window.scrollBy(0, d); update(); }
  }
  function update() {
    drag.ghost.style.transform = 'translate(' + (drag.px - drag.dx) + 'px,' + (drag.py - drag.dy) + 'px)';
    if (drag.kind === 'section') overSection(); else overRow();
  }
  function sectionAt() {
    var under = document.elementFromPoint(drag.px, drag.py);
    return under && under.closest('#mb-board .mb-sec');
  }
  function overSection() {
    var sec = sectionAt();
    $$('.mb-before, .mb-after', board).forEach(function (s) { s.classList.remove('mb-before', 'mb-after'); });
    drag.target = null;
    if (!sec || sec === drag.el) return;
    var r = sec.getBoundingClientRect();
    var after = sec.hasAttribute('data-pinned') || drag.px > r.left + r.width / 2;
    drag.target = { sec: sec, after: after };
    sec.classList.add(after ? 'mb-after' : 'mb-before');
  }
  function overRow() {
    var sec = sectionAt();
    line.remove();   // ohne die Einfügemarke messen, sonst verschiebt sie die Zeilen unter dem Zeiger
    drag.list = null;
    if (!sec) return;
    var list = sec.querySelector('.mb-list');
    var rest = rows(list).filter(function (r) { return drag.items.indexOf(r) < 0; });
    var next = rest.find(function (r) { var b = r.getBoundingClientRect(); return !r.classList.contains('pinned') && drag.py < b.top + b.height / 2; }) || null;
    var many = drag.items.length > 1;
    // Ein Punkt mit untergeordneten kann nicht mitten in eine andere Gruppe
    while (many && next && isNested(next)) next = rest[rest.indexOf(next) + 1] || null;
    var prev = next ? rest[rest.indexOf(next) - 1] : rest[rest.length - 1];
    var dx = drag.px - drag.x;
    var nested = drag.nested ? dx > -INDENT : dx > INDENT;
    // In einem anderen Abschnitt zählt nicht der Weg, sondern wie weit rechts die Zeile dort steht
    if (list !== drag.el.parentNode) nested = drag.px - drag.dx - list.getBoundingClientRect().left > INDENT;
    if (many || !canNest(prev)) nested = false;
    else if (next && isNested(next)) nested = true;
    drag.list = list; drag.next = next; drag.to = nested;
    line.classList.toggle('nested', nested);
    line.dataset.hint = nested ? 'unter «' + parentName(prev) + '»' : '';
    list.insertBefore(line, next);
  }
  function parentName(row) {
    while (row && isNested(row)) row = row.previousElementSibling;
    return row ? row.querySelector('.mb-name').textContent : '';
  }
  function stop(drop) {
    if (!drag) return;
    var d = drag;
    drag = null;
    if (!d.active) return;
    clearInterval(d.timer);
    d.ghost.remove(); line.remove();
    document.body.classList.remove('mb-dragging');
    $$('.mb-from, .mb-before, .mb-after', board).forEach(function (n) { n.classList.remove('mb-from', 'mb-before', 'mb-after'); });
    if (!drop) return;
    if (d.kind === 'section' && d.target) {
      d.target.sec[d.target.after ? 'after' : 'before'](d.el);
      changed();
    } else if (d.kind === 'row' && d.list) {
      d.items.forEach(function (n) { d.list.insertBefore(n, d.next); });
      setNested(d.el, d.to);
      changed();
    }
    refresh();
  }
  board.addEventListener('pointerdown', function (e) {
    if (e.button !== 0 || drag) return;
    var grip = e.target.closest('[data-grip]');
    var row = e.target.closest('.mb-row:not(.pinned)');
    if (grip && grip.dataset.grip === 'section') start(e, grip.closest('.mb-sec'), 'section');
    // Mit der Maus an der ganzen Zeile, mit dem Finger nur am Griff (sonst liesse sich die Seite nicht scrollen)
    else if (row && (grip || (e.pointerType === 'mouse' && !e.target.closest('button')))) start(e, row, 'row');
    else return;
    if (e.pointerType === 'mouse' && !grip) e.preventDefault();   // keinen Text markieren
  });
  document.addEventListener('pointermove', function (e) {
    if (!drag || e.pointerId !== drag.id) return;
    drag.px = e.clientX; drag.py = e.clientY;
    if (!drag.active) {
      if (Math.abs(drag.px - drag.x) + Math.abs(drag.py - drag.y) < 5) return;
      begin();
    }
    e.preventDefault();
    update();
  });
  document.addEventListener('pointerup', function (e) { if (drag && e.pointerId === drag.id) stop(true); });
  document.addEventListener('pointercancel', function (e) { if (drag && e.pointerId === drag.id) stop(false); });

  /* Tastatur: Pfeiltasten auf dem Griff */
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && drag && drag.active) { stop(false); return; }
    var grip = e.target.closest && e.target.closest('[data-grip]');
    if (!grip || ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].indexOf(e.key) < 0) return;
    e.preventDefault();
    if (grip.dataset.grip === 'section') {
      var sec = grip.closest('.mb-sec');
      var back = e.key === 'ArrowUp' || e.key === 'ArrowLeft';
      var other = back ? sec.previousElementSibling : sec.nextElementSibling;
      if (other && !other.hasAttribute('data-pinned')) { other[back ? 'before' : 'after'](sec); changed(); }
    } else {
      var row = grip.closest('.mb-row');
      if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') indent(row, e.key === 'ArrowRight');
      else step(row, e.key === 'ArrowUp');
    }
    grip.focus();
    grip.scrollIntoView({ block: 'nearest' });
  });
  /** Eine Position nach oben oder unten, am Rand in den Abschnitt daneben */
  function step(row, up) {
    var items = block(row);
    var list = row.parentNode;
    var next;   // die Zeile, vor der eingefügt wird
    if (up) {
      var prev = row.previousElementSibling;
      if (prev && !prev.classList.contains('pinned')) {
        while (!isNested(row) && isNested(prev)) prev = prev.previousElementSibling;
        if (isNested(row) && !isNested(prev)) { indent(row, false); prev.before(row); changed(); refresh(); return; }
        next = prev;
      } else {
        var before = list.closest('.mb-sec').previousElementSibling;
        if (!before) return;
        list = before.querySelector('.mb-list'); next = null;
        setNested(row, false);
      }
    } else {
      var after = items[items.length - 1].nextElementSibling;
      if (after && !(isNested(row) && !isNested(after))) {
        next = block(after).pop().nextElementSibling;
      } else if (after) {   // letzter untergeordneter: wird Hauptpunkt an gleicher Stelle
        setNested(row, false); changed(); refresh(); return;
      } else {
        var below = list.closest('.mb-sec').nextElementSibling;
        if (!below) return;
        list = below.querySelector('.mb-list');
        next = list.querySelector('.mb-row:not(.pinned)');
        setNested(row, false);
      }
    }
    items.forEach(function (n) { list.insertBefore(n, next); });
    changed(); refresh();
  }
  refresh();
})();
