@extends('layouts.app')

@section('title', __('admin.import.profile'))

@section('content')
    <a class="back" href="{{ route('admin.import') }}">← {{ __('admin.import.back') }}</a>
    <h1 style="margin-bottom:16px">{{ $profile ? $profile->name : __('admin.import.newProfile') }}</h1>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="post" action="{{ route('admin.import.profiles.save') }}" class="card pad">
        @csrf
        @if ($profile)<input type="hidden" name="id" value="{{ $profile->id }}">@endif
        <label class="field">{{ __('admin.import.name') }}
            <input type="text" name="name" value="{{ old('name', $profile->name ?? '') }}" required maxlength="120">
        </label>
        <label class="field">{{ __('admin.import.definition') }}
            <textarea name="definition" rows="24" spellcheck="false" style="font-family:ui-monospace,Consolas,monospace;font-size:12.5px">{{ old('definition', $json) }}</textarea>
            <span class="hint">{{ __('admin.import.definitionHint') }} Format wie in myChurchPortal (formatVersion 1) – Profile lassen sich übernehmen.</span>
        </label>
        <div class="actions">
            <button class="btn btn-primary" type="submit">{{ __('admin.import.save') }}</button>
            <a class="btn" href="{{ route('admin.import') }}">{{ __('people.cancel') }}</a>
        </div>
    </form>
@endsection
