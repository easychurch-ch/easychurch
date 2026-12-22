{{-- Auswahl beim Tippen: @ und Buchstaben schlagen Personen vor, # Teams, Gruppen, Räume und Material (nur Link, niemand wird benachrichtigt).
     Gilt für jedes Feld mit data-mention; der Wert ist eine eigene Adresse für die Personensuche (private Chats). --}}
<script>
    (function () {
        if (window.chatMentionsInit) { return; }
        var people = @json(route('chat.mentions')), refs = @json(\Illuminate\Support\Facades\Gate::allows('chat.use') ? route('chat.refs') : null);
        window.chatMentionsReset = function (form) { form.querySelectorAll('.mention-id').forEach(function (h) { h.remove(); }); };
        window.chatMentionsInit = function (ta) {
            var form = ta.form, box = document.createElement('div'), timer = null, items = [], idx = 0, start = -1, sign = '@', run = 0;
            box.className = 'mention-box'; box.hidden = true;
            ta.parentNode.style.position = 'relative'; ta.parentNode.appendChild(box);
            function close() { run++; clearTimeout(timer); box.hidden = true; items = []; }
            function draw() {
                box.textContent = '';
                items.forEach(function (u, i) {
                    var b = document.createElement('button'); b.type = 'button'; b.className = 'mention-item' + (i === idx ? ' active' : ''); b.innerHTML = u.avatar || ''; b.appendChild(document.createTextNode(u.name));
                    if (u.hint) { var h = document.createElement('small'); h.textContent = u.hint; b.appendChild(h); }
                    b.addEventListener('mousedown', function (e) { e.preventDefault(); pick(u); });
                    box.appendChild(b);
                });
                box.hidden = items.length === 0;
            }
            function pick(u) {
                var v = ta.value, caret = ta.selectionStart;
                ta.value = v.slice(0, start) + sign + u.name + ' ' + v.slice(caret);
                var pos = start + u.name.length + 2; ta.setSelectionRange(pos, pos);
                var h = document.createElement('input'); h.type = 'hidden'; h.name = sign === '@' ? 'mentions[]' : 'refs[]'; h.value = u.id; h.className = 'mention-id'; form.appendChild(h);
                if (sign === '@') { ta.dispatchEvent(new CustomEvent('mention', { detail: u })); }
                close(); ta.focus();
            }
            ta.addEventListener('input', function () {
                var m = ta.value.slice(0, ta.selectionStart).match(/(^|[\s(])([@#])([^@#\n]{0,40})$/);
                var url = m && (m[2] === '#' ? refs : ta.dataset.mention || people);
                close();
                if (!url) { return; }
                timer = setTimeout(function () {
                    var mine = ++run;
                    fetch(url + '?q=' + encodeURIComponent(m[3]), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                        .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
                        .then(function (r) { if (mine === run) { sign = m[2]; start = ta.selectionStart - m[3].length - 1; items = r; idx = 0; draw(); } }).catch(close);
                }, 150);
            });
            ta.addEventListener('keydown', function (e) {
                if (box.hidden) { return; }
                if (e.key === 'ArrowDown') { idx = (idx + 1) % items.length; draw(); e.preventDefault(); e.stopImmediatePropagation(); }
                else if (e.key === 'ArrowUp') { idx = (idx + items.length - 1) % items.length; draw(); e.preventDefault(); e.stopImmediatePropagation(); }
                else if (e.key === 'Enter' || e.key === 'Tab') { pick(items[idx]); e.preventDefault(); e.stopImmediatePropagation(); }
                else if (e.key === 'Escape') { close(); e.stopImmediatePropagation(); }
            }, true);
            ta.addEventListener('blur', function () { setTimeout(function () { if (document.activeElement !== ta) { close(); } }, 150); });
        };
        document.querySelectorAll('textarea[data-mention]').forEach(window.chatMentionsInit);
    })();
</script>
