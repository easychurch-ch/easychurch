@php $defaultCat = $categories->firstWhere('is_default', true)?->id ?? $categories->first()?->id; @endphp
<div class="chat-body-pad">
    <div class="ticket-tools">
        <details class="idea-new" @if ($errors->any()) open @endif>
            <summary class="btn btn-dark">+ Neues Ticket</summary>
            <form method="post" action="{{ route('chat.items.store', $channel->slug) }}" class="chat-form">
                @csrf
                <label>Titel <input type="text" name="title" required maxlength="150" value="{{ old('title') }}" placeholder="Worum geht es in einem Satz?"></label>
                <label>Kategorie
                    <select name="category_id">@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('category_id', $defaultCat) === $c->id)>{{ $c->name }}</option>@endforeach</select>
                </label>
                <label>Beschreibung
                    <span class="chat-input"><textarea name="body" rows="4" maxlength="4000" required data-mention placeholder="Was ist passiert? Was hast du erwartet? Mit @ erwähnst du eine Person.">{{ old('body') }}</textarea></span>
                </label>
                <div><button class="btn btn-dark">Ticket eröffnen</button></div>
            </form>
        </details>
        <div class="ticket-view">
            <span class="btn btn-light active">Board</span>
            <a class="btn btn-light" href="{{ route('chat.tickets.list', $channel->slug) }}">Liste</a>
        </div>
    </div>
    <p class="muted small">Du siehst deine eigenen Tickets {{ count($moderated) ? "und die der Kategorien, die du moderierst. " : "" }}{{ $manage ? "Als Administrator siehst du alle." : "" }}</p>

    <div class="board" id="board" data-move="{{ url('/chat/items') }}">
        @foreach ($ticketStatus as $key => $label)
            <section class="board-col" data-status="{{ $key }}">
                <h3>{{ $label }} <span class="muted">{{ count($tickets[$key] ?? []) }}</span></h3>
                @foreach ($tickets[$key] ?? [] as $t)
                    <a class="board-card" href="{{ route('chat.items.show', $t->id) }}" data-id="{{ $t->id }}" @if (in_array($t->category_id, $moderated, true)) draggable="true" @endif>
                        <b>{{ $t->title }}</b>
                        <span class="small muted">{{ $t->category }} · {{ $t->author ?: 'Gelöschtes Konto' }} · {{ dt($t->created_at)->format('d.m.Y') }}@if ($t->comments) · {{ $t->comments }} 💬@endif</span>
                    </a>
                @endforeach
            </section>
        @endforeach
    </div>

    @if ($manage)
        <details class="ticket-cats">
            <summary>Kategorien und Moderatoren</summary>
            <p class="muted small">Die Gruppe oder das Team einer Kategorie bearbeitet deren Tickets (Status ändern, kommentieren). Ohne Gruppe bearbeitet nur der Administrator.</p>
            @foreach ($categories as $c)
                <form method="post" action="{{ route('chat.categories.update', $c->id) }}" class="cat-row">
                    @csrf @method('PUT')
                    <input type="text" name="name" value="{{ $c->name }}" required maxlength="80" aria-label="Name">
                    <select name="moderator_group_id" aria-label="Moderatoren">
                        <option value="">– nur Administrator –</option>
                        @foreach ($groups as $g)<option value="{{ $g->id }}" @selected($c->moderator_group_id === $g->id)>{{ $g->name }}</option>@endforeach
                    </select>
                    <button class="btn">Speichern</button>
                    @if (! $c->is_default)
                        <button class="btn" form="cat-del-{{ $c->id }}" onclick="return confirm('Kategorie löschen? Ihre Tickets wandern in die Standardkategorie.')">Löschen</button>
                    @else<span class="muted small">Standard</span>@endif
                </form>
                @if (! $c->is_default)<form id="cat-del-{{ $c->id }}" method="post" action="{{ route('chat.categories.destroy', $c->id) }}">@csrf @method('DELETE')</form>@endif
            @endforeach
            <form method="post" action="{{ route('chat.categories.store', $channel->slug) }}" class="cat-row">
                @csrf
                <input type="text" name="name" required maxlength="80" placeholder="Neue Kategorie" aria-label="Neue Kategorie">
                <select name="moderator_group_id" aria-label="Moderatoren">
                    <option value="">– nur Administrator –</option>
                    @foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach
                </select>
                <button class="btn btn-dark">Anlegen</button>
            </form>
        </details>
    @endif
</div>
@include('chat._mentions')
<script>
    (function () {
        var board = document.getElementById('board'), drag = null;
        var csrf = document.querySelector('#board').closest('main').querySelector('input[name=_token]');
        board.addEventListener('dragstart', function (e) { var c = e.target.closest('.board-card'); if (c) { drag = c; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', c.dataset.id); c.classList.add('dragging'); } });
        board.addEventListener('dragend', function () { if (drag) { drag.classList.remove('dragging'); } drag = null; board.querySelectorAll('.over').forEach(function (x) { x.classList.remove('over'); }); });
        board.querySelectorAll('.board-col').forEach(function (col) {
            col.addEventListener('dragover', function (e) { if (drag) { e.preventDefault(); col.classList.add('over'); } });
            col.addEventListener('dragleave', function () { col.classList.remove('over'); });
            col.addEventListener('drop', function (e) {
                e.preventDefault(); col.classList.remove('over');
                if (!drag || drag.parentNode === col) { return; }
                var card = drag, from = card.parentNode;
                col.appendChild(card);
                var fd = new FormData(); fd.append('status', col.dataset.status); fd.append('_method', 'PUT');
                fetch(board.dataset.move + '/' + card.dataset.id + '/move', { method: 'POST', body: fd, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf ? csrf.value : '' }, credentials: 'same-origin' })
                    .then(function (r) { if (!r.ok) { throw new Error(); } location.reload(); })
                    .catch(function () { from.appendChild(card); alert('Das Ticket konnte nicht verschoben werden.'); });
            });
        });
    })();
</script>
