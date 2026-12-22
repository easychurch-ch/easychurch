<div class="chat-list" id="chat-list" aria-live="polite"></div>

@php
    // Gleiche Unterhaltung für Kanäle und private Unterhaltungen (dann mit eigenen Adressen, ohne @-Erwähnungen)
    $chatPost ??= route('chat.post', $channel->slug);
    $chatPoll ??= route('chat.messages', $channel->slug);
    $chatPlaceholder ??= 'Nachricht an #'.$channel->name.' (@ erwähnt eine Person, Enter sendet, Umschalt+Enter macht eine neue Zeile)';
    $chatMentions ??= true;
@endphp
<form class="chat-compose" id="chat-compose" method="post" action="{{ $chatPost }}">
    @csrf
    <div class="chat-input">
        <textarea name="body" id="chat-body" rows="2" maxlength="4000" required @if ($chatMentions) data-mention @endif placeholder="{{ $chatPlaceholder }}"></textarea>
    </div>
    <button class="btn btn-dark" id="chat-send">Senden</button>
</form>

@if ($chatMentions)
    @include('chat._mentions')
@endif
<script>
    (function () {
        var list = document.getElementById('chat-list'), form = document.getElementById('chat-compose'), body = document.getElementById('chat-body'), send = document.getElementById('chat-send');
        var csrf = form.querySelector('input[name=_token]').value;
        var urlMessages = @json($chatPoll), urlDelete = @json(url('/chat/messages'));
        var last = '';

        function addText(el, text, names) {
            if (!names || !names.length) { el.appendChild(document.createTextNode(text)); return; }
            var esc = names.slice().sort(function (a, b) { return b.length - a.length; }).map(function (n) { return '@' + n.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); });
            text.split(new RegExp('(' + esc.join('|') + ')')).forEach(function (part, i) {
                if (i % 2) { var s = document.createElement('span'); s.className = 'chat-mention'; s.textContent = part; el.appendChild(s); }
                else if (part) { el.appendChild(document.createTextNode(part)); }
            });
        }

        function render(messages, stick) {
            var sig = messages.map(function (m) { return m.id; }).join(',');
            if (sig === last) { return; }
            last = sig;
            var atEnd = stick || list.scrollTop + list.clientHeight >= list.scrollHeight - 40;
            list.textContent = '';
            if (!messages.length) {
                var empty = document.createElement('p'); empty.className = 'muted pad'; empty.textContent = 'Noch keine Beiträge. Schreib den ersten.'; list.appendChild(empty);
            }
            var day = '';
            messages.forEach(function (m) {
                if (m.day !== day) {
                    day = m.day;
                    var d = document.createElement('div'); d.className = 'chat-day'; d.textContent = day; list.appendChild(d);
                }
                var row = document.createElement('div'); row.className = 'chat-msg' + (m.mine ? ' mine' : '');
                var head = document.createElement('div'); head.className = 'chat-meta';
                var who = document.createElement('b'); who.textContent = m.name;
                var time = document.createElement('span'); time.className = 'muted small'; time.textContent = ' ' + m.time;
                head.appendChild(who); head.appendChild(time);
                if (m.can_delete) {
                    var del = document.createElement('button'); del.type = 'button'; del.className = 'chat-del'; del.title = 'Beitrag löschen'; del.textContent = '×';
                    del.addEventListener('click', function () {
                        if (!confirm('Diesen Beitrag löschen?')) { return; }
                        request('DELETE', urlDelete + '/' + m.id).then(function (r) { render(r.messages, false); });
                    });
                    head.appendChild(del);
                }
                var text = document.createElement('div'); text.className = 'chat-text'; addText(text, m.body, m.mentions);
                var pic = document.createElement('div'); pic.className = 'chat-pic'; pic.innerHTML = m.avatar;   // vom Server erzeugt (App\Support\Avatar)
                var main = document.createElement('div'); main.className = 'chat-body';
                main.appendChild(head); main.appendChild(text); row.appendChild(pic); row.appendChild(main); list.appendChild(row);
            });
            if (atEnd) { list.scrollTop = list.scrollHeight; }
        }

        function request(method, url, data) {
            var opt = { method: method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' };
            if (data) { opt.body = data; }
            return fetch(url, opt).then(function (r) {
                if (!r.ok) { throw new Error('Fehler ' + r.status); }
                return r.json();
            });
        }

        function poll() {
            if (document.hidden) { return; }
            request('GET', urlMessages).then(function (r) { render(r.messages, false); }).catch(function () {});
        }

        function submit() {
            if (!body.value.trim()) { return; }
            send.disabled = true;
            request('POST', form.action, new FormData(form)).then(function (r) { body.value = ''; if (window.chatMentionsReset) { window.chatMentionsReset(form); } render(r.messages, true); })
                .catch(function () { alert('Der Beitrag konnte nicht gesendet werden.'); })
                .then(function () { send.disabled = false; body.focus(); });
        }

        form.addEventListener('submit', function (e) { e.preventDefault(); submit(); });
        body.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); submit(); } });
        render(@json($messages), true);
        setInterval(poll, 5000);
        document.addEventListener('visibilitychange', poll);
    })();
</script>
