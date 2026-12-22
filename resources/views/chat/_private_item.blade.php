{{-- Ein privater Chat in der Liste links --}}
<a class="chat-channel chat-private{{ $t->unread ? ' unread' : '' }}{{ ! empty($private) && $private->id === $t->id ? ' active' : '' }}" href="{{ route('chat.private.show', $t->id) }}">
    @if ($t->partner)
        <span class="chat-partner">{{ \App\Support\Avatar::html($t->partner, $t->title, 24) }}<span>{{ $t->title }}<small title="Letzte Nachricht">{{ $t->last }}</small></span></span>
    @else
        <span>{{ $t->title }}<small>{{ $t->subject === '' ? (count($t->with) + 1).' Personen' : 'mit '.(implode(', ', $t->with) ?: 'niemandem') }}</small><small title="Letzte Nachricht">{{ $t->last }}</small></span>
    @endif
    @if ($t->unread)<span class="dot" title="Neue Nachrichten"></span>@endif
</a>
