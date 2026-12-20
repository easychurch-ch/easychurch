{{-- Ein Hilfethema: Einleitung und Fragen zum Aufklappen. Im Fenster (Kontexthilfe) und auf der Hilfeseite. --}}
<div class="help-topic" data-help-title="{{ $t['title'] }}" data-help-key="{{ $t['key'] }}">
    @if ($t['intro'])<p class="help-intro">{!! $t['intro'] !!}</p>@endif
    @foreach ($t['faq'] as [$q, $a])
        <details class="help-q" @if (! empty($open)) open @endif>
            <summary>{{ $q }}</summary>
            <div class="help-a">{!! $a !!}</div>
        </details>
    @endforeach
</div>
