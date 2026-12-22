@php
    use App\Support\ChatText;
    $statusClass = ['acknowledged' => 'st-info', 'planned' => 'st-plan', 'done' => 'st-done', 'rejected' => 'st-no'];
@endphp
<div class="chat-body-pad">
    <details class="idea-new" @if ($errors->any()) open @endif>
        <summary class="btn btn-dark">+ Neue Idee</summary>
        <form method="post" action="{{ route('chat.items.store', $channel->slug) }}" class="chat-form">
            @csrf
            <label>Titel <input type="text" name="title" required maxlength="150" value="{{ old('title') }}" placeholder="Worum geht es in einem Satz?"></label>
            <label>Beschreibung (optional)
                <span class="chat-input"><textarea name="body" rows="3" maxlength="4000" data-mention placeholder="Was soll easychurch können? Mit @ erwähnst du eine Person, mit # verlinkst du Gruppen und Räume.">{{ old('body') }}</textarea></span>
            </label>
            <div><button class="btn btn-dark">Idee speichern</button></div>
        </form>
    </details>

    <div class="idea-sort small muted">Sortierung:
        <a href="{{ route('chat.show', $channel->slug) }}" @class(['active' => $sort === 'top'])>Beliebteste</a> ·
        <a href="{{ route('chat.show', $channel->slug) }}?sort=new" @class(['active' => $sort === 'new'])>Neueste</a>
    </div>

    @forelse ($ideas as $i)
        <article class="idea" id="i-{{ $i['id'] }}">
            <div class="idea-votes">
                <form method="post" action="{{ route('chat.items.vote', $i['id']) }}?sort={{ $sort }}">@csrf <input type="hidden" name="value" value="1"><button @class(['vote', 'on' => (int) $i['mine'] === 1]) title="Gefällt mir">👍 <span>{{ $i['up'] }}</span></button></form>
                <form method="post" action="{{ route('chat.items.vote', $i['id']) }}?sort={{ $sort }}">@csrf <input type="hidden" name="value" value="-1"><button @class(['vote', 'on' => (int) $i['mine'] === -1]) title="Gefällt mir nicht">👎 <span>{{ $i['down'] }}</span></button></form>
            </div>
            <div class="idea-main">
                <div class="idea-head">
                    <h3 class="idea-title">{{ $i['title'] }}</h3>
                    @if ($i['status'])
                        <span class="idea-status {{ $statusClass[$i['status']] ?? '' }}" @if ($i['status_note']) title="{{ $i['status_note'] }}" @endif>{{ $ideaStatus[$i['status']] }}@if ($i['status_note']) <span aria-hidden="true">ⓘ</span>@endif</span>
                    @endif
                </div>
                <div class="muted small">{{ \App\Support\Avatar::html($i['user_id'], $i['author'] ?: '?', 20, 'av-cell') }}{{ $i['author'] ?: 'Gelöschtes Konto' }} · {{ dt($i['created_at'])->format('d.m.Y') }}</div>
                @if ($i['body'])<div class="chat-text">{!! ChatText::html($i['body'], $i['mentions'], $i['links']) !!}</div>@endif

                <details class="idea-comments">
                    <summary class="small">Kommentare ({{ count($i['comments']) }})</summary>
                    @foreach ($i['comments'] as $c)
                        <div class="idea-comment" id="c-{{ $c['id'] }}">
                            {{ \App\Support\Avatar::html($c['user_id'], $c['author'] ?: '?', 20, 'av-cell') }}<span class="muted">{{ $c['author'] ?: 'Gelöschtes Konto' }} · {{ dt($c['created_at'])->format('d.m.Y H:i') }}</span>
                            @if ($c['can_delete'])
                                <form method="post" action="{{ route('chat.messages.destroy', $c['id']) }}" class="inline" onsubmit="return confirm('Diesen Kommentar löschen?')">@csrf @method('DELETE') <button class="chat-del" title="Kommentar löschen" style="opacity:1">×</button></form>
                            @endif
                            <div class="chat-text">{!! ChatText::html($c['body'], $c['mentions'], $c['links']) !!}</div>
                        </div>
                    @endforeach
                    <form method="post" action="{{ route('chat.items.comment', $i['id']) }}" class="idea-comment-form">
                        @csrf
                        <span class="chat-input"><textarea name="body" rows="2" maxlength="2000" required data-mention placeholder="Kommentar (optional)"></textarea></span>
                        <button class="btn">Kommentieren</button>
                    </form>
                </details>

                @if ($manage)
                    <details class="idea-admin">
                        <summary class="small">Status setzen</summary>
                        <form method="post" action="{{ route('chat.items.status', $i['id']) }}" class="idea-status-form">
                            @csrf @method('PUT')
                            <select name="status">
                                <option value="">– kein Status –</option>
                                @foreach ($ideaStatus as $k => $label)<option value="{{ $k }}" @selected($i['status'] === $k)>{{ $label }}</option>@endforeach
                            </select>
                            <input type="text" name="status_note" maxlength="255" value="{{ $i['status_note'] }}" placeholder="Kommentar (erscheint als Tooltip)">
                            <button class="btn btn-dark">Speichern</button>
                        </form>
                    </details>
                @endif
                @if ($i['can_delete'])
                    <form method="post" action="{{ route('chat.messages.destroy', $i['id']) }}" class="inline" onsubmit="return confirm('Diese Idee mit allen Kommentaren löschen?')">@csrf @method('DELETE') <button class="idea-del small">Löschen</button></form>
                @endif
            </div>
        </article>
    @empty
        <p class="muted">Noch keine Ideen. Mach den Anfang.</p>
    @endforelse
</div>
@include('chat._mentions')
