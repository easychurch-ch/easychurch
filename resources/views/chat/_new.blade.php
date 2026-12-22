{{-- Neuer privater Chat: eine oder mehrere Personen wählen, Thema freiwillig, erste Nachricht --}}
<header class="chat-head">
    <h2 class="chat-title"><span class="chat-hash">{!! \App\Support\Icon::svg('mail', 16) !!}</span> Neuer Chat <x-help topic="chat-private" /></h2>
</header>
<form class="chat-new" id="chat-new" method="post" action="{{ route('chat.private.store') }}">
    @csrf
    <div>
        <label for="chat-to">An</label>
        <div class="picker" id="chat-to-box" data-url="{{ route('chat.private.contacts') }}" data-max="{{ \App\Support\PrivateChat::MAX_RECIPIENTS }}">
            <div class="chat-to">
                <span class="chips" id="chat-picked"></span>
                <input type="text" id="chat-to" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="chat-to-list" placeholder="Name eingeben" autofocus>
            </div>
            <ul class="picker-list" id="chat-to-list" role="listbox" hidden></ul>
        </div>
        <p class="muted small">Du kannst eine oder mehrere Personen wählen. Nur ihr seht den Chat.</p>
    </div>
    <div>
        <label for="chat-subject">Thema <span class="muted">(freiwillig)</span></label>
        <input type="text" name="subject" id="chat-subject" maxlength="150" value="{{ old('subject') }}" placeholder="zum Beispiel Sommerlager 2027">
    </div>
    <div>
        <label for="chat-first">Nachricht</label>
        <span class="chat-input"><textarea name="body" id="chat-first" rows="5" maxlength="4000" required data-mention="{{ route('chat.private.contacts') }}" placeholder="Mit @ holst du weitere Personen dazu, mit # verlinkst du Gruppen und Räume.">{{ old('body') }}</textarea></span>
    </div>
    <div class="chat-new-foot">
        <button class="btn btn-dark" id="chat-start">Senden</button>
        <a class="btn btn-light" href="{{ route('chat.index') }}">Abbrechen</a>
    </div>
</form>
@include('chat._mentions')
<script>
    (function () {
        var box = document.getElementById('chat-to-box'), input = document.getElementById('chat-to'), list = document.getElementById('chat-to-list'), chips = document.getElementById('chat-picked'), form = document.getElementById('chat-new');
        var max = +box.dataset.max, picked = [], items = [], idx = 0, timer = null, run = 0;

        function close() { run++; clearTimeout(timer); list.hidden = true; list.textContent = ''; items = []; input.setAttribute('aria-expanded', 'false'); }
        function chosen(id) { return picked.some(function (p) { return p.id === id; }); }
        function drawChips() {
            chips.textContent = '';
            picked.forEach(function (p) {
                var c = document.createElement('span'), h = document.createElement('input'), x = document.createElement('button');
                c.className = 'chip has-av'; c.innerHTML = p.avatar; c.appendChild(document.createTextNode(p.name));   // avatar vom Server erzeugt (App\Support\Avatar)
                h.type = 'hidden'; h.name = 'recipients[]'; h.value = p.id; c.appendChild(h);
                x.type = 'button'; x.className = 'chip-x'; x.textContent = '×'; x.setAttribute('aria-label', p.name + ' entfernen');
                x.addEventListener('click', function () { picked = picked.filter(function (o) { return o !== p; }); drawChips(); input.focus(); });
                c.appendChild(x); chips.appendChild(c);
            });
            input.placeholder = picked.length ? 'Weitere Person' : 'Name eingeben';
            input.disabled = picked.length >= max;
            input.setCustomValidity(picked.length ? '' : 'Wähle mindestens eine Person aus der Liste.');
        }
        function pick(p) { if (!chosen(p.id)) { picked.push(p); } input.value = ''; close(); drawChips(); input.focus(); }
        function draw() {
            list.textContent = '';
            items.forEach(function (p, i) {
                var li = document.createElement('li'), b = document.createElement('button');
                li.setAttribute('role', 'presentation');
                b.type = 'button'; b.tabIndex = -1; b.id = 'chat-to-' + p.id; b.setAttribute('role', 'option'); b.setAttribute('aria-selected', i === idx ? 'true' : 'false');
                b.className = i === idx ? 'active' : ''; b.innerHTML = p.avatar; b.appendChild(document.createTextNode(p.name));
                b.addEventListener('mousedown', function (e) { e.preventDefault(); });
                b.addEventListener('click', function () { pick(p); });
                li.appendChild(b); list.appendChild(li);
            });
            if (!items.length) { var li = document.createElement('li'); li.className = 'muted small picker-none'; li.textContent = 'Niemand gefunden.'; list.appendChild(li); }
            list.hidden = false; input.setAttribute('aria-expanded', 'true');
            if (items.length) { input.setAttribute('aria-activedescendant', 'chat-to-' + items[idx].id); } else { input.removeAttribute('aria-activedescendant'); }
        }
        input.addEventListener('input', function () {
            var q = input.value.trim();
            clearTimeout(timer);
            if (!q) { close(); return; }
            timer = setTimeout(function () {
                var mine = ++run;
                fetch(box.dataset.url + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
                    .then(function (rows) { if (mine === run) { items = rows.filter(function (p) { return !chosen(p.id); }); idx = 0; draw(); } }).catch(close);
            }, 180);
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); if (items.length) { pick(items[idx]); } }
            else if (e.key === 'ArrowDown' && items.length) { e.preventDefault(); idx = (idx + 1) % items.length; draw(); }
            else if (e.key === 'ArrowUp' && items.length) { e.preventDefault(); idx = (idx + items.length - 1) % items.length; draw(); }
            else if (e.key === 'Escape') { close(); }
            else if (e.key === 'Backspace' && !input.value && picked.length) { picked.pop(); drawChips(); }
        });
        input.addEventListener('blur', function () { setTimeout(function () { if (document.activeElement !== input) { close(); } }, 150); });
        document.getElementById('chat-first').addEventListener('mention', function (e) { if (!chosen(e.detail.id) && picked.length < max) { picked.push(e.detail); drawChips(); } });   // @ im Text: Person kommt dazu
        form.addEventListener('submit', function () { document.getElementById('chat-start').disabled = true; });
        picked = @json($picked);
        drawChips();
    })();
</script>
