{{-- Kontexthilfe: blaues (i) bei einem Abschnitt, öffnet das Hilfethema im Fenster. Texte in lang/de/help.php. --}}
@props(['topic'])
@php $t = \App\Support\Help::topic($topic); @endphp
@if ($t)
    <button type="button" class="help-i" data-help="{{ $topic }}" title="Hilfe zu diesem Abschnitt" aria-label="Hilfe zu diesem Abschnitt" aria-haspopup="dialog">{!! \App\Support\Icon::svg('info', 18) !!}</button>
@endif
