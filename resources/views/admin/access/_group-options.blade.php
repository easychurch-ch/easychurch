<option value="">Bitte wählen …</option>
@foreach (['Teams' => $groups->where('is_team', true), 'Gruppen' => $groups->where('is_team', false)] as $label => $some)
    @if ($some->isNotEmpty())<optgroup label="{{ $label }}">@foreach ($some as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</optgroup>@endif
@endforeach
