{{-- Befüllte Zusatzfelder eines Datensatzes als Zeilen (wie CustomFieldValues). Props: entity, record, sensitive --}}
@props(['entity', 'record', 'sensitive' => false])

@php $values = \App\Support\CustomFields\CustomFields::displayValues($entity, $record, $sensitive); @endphp

@if ($values->isNotEmpty())
    <div class="rows" style="border-top:1px solid var(--border);margin-top:6px;padding-top:6px">
        @foreach ($values as $x)
            <div>
                <span>{{ $x->field->label }}@if ($x->field->sensitivity === 'sensitive') <span class="lock" title="{{ __('customFields.sensitive') }}">🔒</span>@endif</span>
                <span style="white-space:pre-wrap">@if ($x->field->type === 'url')<a href="{{ $x->text }}" target="_blank" rel="noopener noreferrer">{{ $x->text }}</a>@elseif ($x->field->type === 'email')<a href="mailto:{{ $x->text }}">{{ $x->text }}</a>@else{{ $x->text }}@endif</span>
            </div>
        @endforeach
    </div>
@endif
