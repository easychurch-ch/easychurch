{{-- @-Erwähnungen: Tippt man @ und Buchstaben, erscheint eine Auswahl von Personen. Gilt für jedes Feld mit data-mention. Gruppen gibt es noch nicht. --}}
<script>
    (function () {
        if (window.chatMentionsInit) { return; }
        var url = @json(route('chat.mentions'));
        window.chatMentionsReset = function (form) { form.querySelectorAll('.mention-id').forEach(function (h) { h.remove(); }); };
        window.chatMentionsInit = function (ta) {
            var form = ta.form, box = document.createElement('div'), timer = null, items = [], idx = 0, start = -1;
            box.className = 'mention-box'; box.hidden = true;
            ta.parentNode.style.position = 'relative'; ta.parentNode.appendChild(box);
            function close() { box.hidden = true; items = []; }
            function draw() {
                box.textContent = '';
                items.forEach(function (u, i) {
                    var b = document.createElement('button'); b.type = 'button'; b.className = 'mention-item' + (i === idx ? ' active' : ''); b.innerHTML = u.avatar; b.appendChild(document.createTextNode(u.name));
                    b.addEventListener('mousedown', function (e) { e.preventDefault(); pick(u); });
                    box.appendChild(b);
                });
                box.hidden = items.length === 0;
            }
            function pick(u) {
                var v = ta.value, caret = ta.selectionStart;
                ta.value = v.slice(0, start) + '@' + u.name + ' ' + v.slice(caret);
                var pos = start + u.name.length + 2; ta.setSelectionRange(pos, pos);
                var h = document.createElement('input'); h.type = 'hidden'; h.name = 'mentions[]'; h.value = u.id; h.className = 'mention-id'; form.appendChild(h);
                close(); ta.focus();
            }
            ta.addEventListener('input', function () {
                var m = ta.value.slice(0, ta.selectionStart).match(/(^|\s)@([^@\n]{0,30})$/);
                if (!m) { close(); return; }
                start = ta.selectionStart - m[2].length - 1;
                clearTimeout(timer);
                timer = setTimeout(function () {
                    fetch(url + '?q=' + encodeURIComponent(m[2]), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); }).then(function (r) { items = r; idx = 0; draw(); }).catch(close);
                }, 150);
            });
            ta.addEventListener('keydown', function (e) {
                if (box.hidden) { return; }
                if (e.key === 'ArrowDown') { idx = (idx + 1) % items.length; draw(); e.preventDefault(); e.stopImmediatePropagation(); }
                else if (e.key === 'ArrowUp') { idx = (idx + items.length - 1) % items.length; draw(); e.preventDefault(); e.stopImmediatePropagation(); }
                else if (e.key === 'Enter' || e.key === 'Tab') { pick(items[idx]); e.preventDefault(); e.stopImmediatePropagation(); }
                else if (e.key === 'Escape') { close(); e.stopImmediatePropagation(); }
            }, true);
            ta.addEventListener('blur', function () { setTimeout(close, 150); });
        };
        document.querySelectorAll('textarea[data-mention]').forEach(window.chatMentionsInit);
    })();
</script>
