{{-- Angaben am Kästchen für public/js/app.js: data-parts = IDs der Räume (Einheiten mit gemeinsamem Raum schliessen sich aus), data-rules = Räume bzw. Material mit Raumordnung --}}
@php
    $objects = $r->rooms->isEmpty() ? collect([$r]) : $r->rooms;
    $links = $objects->filter(fn ($m) => in_array($m->id, $rules, true))->map(fn ($m) => ['name' => $m->name, 'url' => route('rooms.show', $m->id).'#rules'])->values();
@endphp
data-parts="{{ $r->rooms->pluck('id')->implode(' ') }}" @if ($links->isNotEmpty()) data-rules="{{ $links->toJson() }}" @endif