// Tutorial durch das Portal: dunkelt die Seite ab, lässt das erklärte Element frei und zeigt daneben eine Karte mit dem Text.
(function () {
  var dialog = document.getElementById('tour');
  if (!dialog || !dialog.showModal) return;
  var card = document.getElementById('tour-card'), path = dialog.querySelector('.tour-shade path');
  var el = function (s) { return dialog.querySelector(s); };
  var next = el('[data-tour="next"]'), back = el('[data-tour="back"]'), skip = el('[data-tour="skip"]');
  var GAP = 14, PAD = 6;

  function targets(step) {
    var out = [];
    step.target.forEach(function (sel) {
      var t = document.querySelector(sel);
      if (t && t.getClientRects().length) out.push(t);
    });
    return out;
  }
  // Schritte ohne sichtbares Ziel weglassen (z. B. Seitenleiste auf dem Handy, keine News vorhanden)
  var all = JSON.parse(document.getElementById('tour-steps').textContent);
  var steps = [], at = 0, saved = false;
  var usable = function () { return all.filter(function (s) { return !s.target.length || targets(s).length; }); };

  // Ausschnitte: sichtbarer Teil der Ziele, mit etwas Rand
  function holes(step) {
    var w = window.innerWidth, h = window.innerHeight;
    return targets(step).map(function (t) {
      var r = t.getBoundingClientRect();
      var x = Math.max(4, r.left - PAD), y = Math.max(4, r.top - PAD);
      return { x: x, y: y, r: Math.min(w - 4, r.right + PAD), b: Math.min(h - 4, r.bottom + PAD) };
    }).filter(function (o) { return o.r > o.x && o.b > o.y; });
  }

  function overlap(a, b) {
    return Math.max(0, Math.min(a.r, b.r) - Math.max(a.x, b.x)) * Math.max(0, Math.min(a.b, b.b) - Math.max(a.y, b.y));
  }

  function place() {
    var w = window.innerWidth, h = window.innerHeight, hs = holes(steps[at]);
    path.setAttribute('d', 'M0 0H' + w + 'V' + h + 'H0Z' + hs.map(function (o) {
      var q = Math.min(12, (o.r - o.x) / 2, (o.b - o.y) / 2);
      return 'M' + (o.x + q) + ' ' + o.y + 'H' + (o.r - q) + 'Q' + o.r + ' ' + o.y + ' ' + o.r + ' ' + (o.y + q) + 'V' + (o.b - q) + 'Q' + o.r + ' ' + o.b + ' ' + (o.r - q) + ' ' + o.b
        + 'H' + (o.x + q) + 'Q' + o.x + ' ' + o.b + ' ' + o.x + ' ' + (o.b - q) + 'V' + (o.y + q) + 'Q' + o.x + ' ' + o.y + ' ' + (o.x + q) + ' ' + o.y + 'Z';
    }).join(''));

    var cw = card.offsetWidth, ch = card.offsetHeight, x = (w - cw) / 2, y = (h - ch) / 2;
    if (hs.length) {
      // Neben dem ersten Ziel: rechts, links, darunter, darüber; sonst dort, wo am wenigsten verdeckt wird
      var o = hs[0], best = Infinity;
      [[o.r + GAP, o.y], [o.x - GAP - cw, o.y], [(o.x + o.r - cw) / 2, o.b + GAP], [(o.x + o.r - cw) / 2, o.y - GAP - ch], [(w - cw) / 2, h - ch - 12], [(w - cw) / 2, 12]].forEach(function (p) {
        var px = Math.min(Math.max(12, p[0]), w - cw - 12), py = Math.min(Math.max(12, p[1]), h - ch - 12);
        var c = { x: px, y: py, r: px + cw, b: py + ch };
        var cost = hs.reduce(function (s, q) { return s + overlap(c, q); }, 0);
        if (cost < best) { best = cost; x = px; y = py; }
      });
    }
    card.style.left = Math.round(x) + 'px';
    card.style.top = Math.round(y) + 'px';
  }

  function show(i) {
    at = i;
    var s = steps[i], last = i === steps.length - 1;
    el('.tour-progress').textContent = dialog.getAttribute('data-progress').replace(':n', i + 1).replace(':total', steps.length);
    el('.tour-bar span').style.width = ((i + 1) / steps.length * 100) + '%';
    document.getElementById('tour-title').textContent = s.title;
    el('.tour-text').textContent = s.text;
    var ul = el('.tour-items');
    ul.textContent = '';
    ul.hidden = !s.items.length;
    s.items.forEach(function (it) {
      var li = document.createElement('li'), b = document.createElement('b');
      b.textContent = it[0];
      li.appendChild(b);
      li.appendChild(document.createTextNode(': ' + it[1]));
      ul.appendChild(li);
    });
    back.hidden = i === 0;
    skip.hidden = last;
    next.textContent = dialog.getAttribute(last ? 'data-done' : (i === 0 ? 'data-go' : 'data-next'));
    var t = targets(s)[0];
    if (!t) {
      window.scrollTo(0, 0);
    } else if (t.closest('.app-grid')) {
      // Kachel ins Bild holen; auf schmalen Bildschirmen nach oben, damit die Karte darunter Platz hat
      var r = t.getBoundingClientRect(), narrow = window.innerWidth < 768;
      if (narrow || r.height > window.innerHeight || r.top < 70 || r.bottom > window.innerHeight - 20) {
        window.scrollBy(0, narrow || r.height > window.innerHeight - 90 ? r.top - 70 : r.top - (window.innerHeight - r.height) / 2);
      }
    }
    place();
    next.focus({ preventScroll: true });
  }

  function open() {
    steps = usable();
    dialog.showModal();
    show(0);
  }

  // Beendet oder übersprungen: pro Konto merken (nicht mit angenommener Identität)
  dialog.addEventListener('close', function () {
    window.scrollTo(0, 0);
    if (window.location.search.indexOf('tour=') !== -1) history.replaceState(null, '', window.location.pathname);
    if (saved || dialog.getAttribute('data-save') !== '1') return;
    saved = true;
    fetch(dialog.getAttribute('data-url'), { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': dialog.getAttribute('data-csrf'), 'Accept': 'application/json' } }).catch(function () {});
  });
  next.addEventListener('click', function () { if (at < steps.length - 1) show(at + 1); else dialog.close(); });
  back.addEventListener('click', function () { if (at > 0) show(at - 1); });
  skip.addEventListener('click', function () { dialog.close(); });
  dialog.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowRight' && at < steps.length - 1) { e.preventDefault(); show(at + 1); }
    if (e.key === 'ArrowLeft' && at > 0) { e.preventDefault(); show(at - 1); }
  });
  window.addEventListener('resize', function () {
    if (!dialog.open) return;
    // Beim Drehen des Handys können andere Elemente sichtbar sein: Schritte neu bestimmen, beim gleichen Schritt bleiben
    var cur = steps[at];
    steps = usable();
    show(Math.max(0, steps.indexOf(cur) !== -1 ? steps.indexOf(cur) : Math.min(at, steps.length - 1)));
  });
  window.addEventListener('scroll', function () { if (dialog.open) place(); }, { passive: true });
  if (document.readyState === 'complete') open(); else window.addEventListener('load', open);
})();
