@extends('layouts.app')


@section('rightbar-label', 'Gruppen')
@section('rightbar-active', empty($list->state->filter['groups']) ? '' : '1')
@section('rightbar')
    @include('people._groupbar', ['state' => $list->state, 'tree' => $tree, 'teams' => $teams, 'small' => $small])
@endsection
@section('title', __('people.title'))

@section('content')
    @php
        // Aus einer Gruppe heraus gefiltert: Pfad der Gruppe im Titel, jedes Element wechselt den Filter
        $gid = $list->state->filter['groups'] ?? '';
        $path = [];
        $back = null;
        $kind = 'Gruppe';
        if (\Illuminate\Support\Str::isUuid($gid)) {
            $path = \App\Modules\People\GroupTree::path($gid);
            if ($path) {
                $back = route('people.groups.show', $gid);
            } elseif ($sg = collect($small)->firstWhere('id', $gid)) {
                $path = [[$sg['id'], $sg['name']]];
                $back = route('people.small.show', $gid);
                $kind = 'Kleingruppe';
            }
        }
        $toGroup = fn (string $id) => route('people.index', $list->state->toQuery(['f' => array_merge($list->state->filter, ['groups' => $id]), 'page' => null]));
    @endphp
    <div class="page-head">
        <div class="title-row">
            <h1>{{ __('people.title') }}
                @if ($path)
                    <span class="title-path">aus {{ $kind }}
                        @foreach ($path as [$pid, $pname])
                            @unless ($loop->first)<span aria-hidden="true">\</span>@endunless
                            <a href="{{ $toGroup($pid) }}" @if ($loop->last) aria-current="true" @endif>{{ $pname }}</a>
                        @endforeach
                    </span>
                @endif
            </h1>
            @if ($back)<x-row-menu :items="[['label' => 'Zurück zur '.$kind, 'href' => $back]]" name="Gruppe" />@endif
        </div>
        <div class="inline">
            @can('people.restore')
                <a class="btn" href="{{ route('people.trash') }}">{{ __('people.trash') }}</a>
            @endcan
            @can('people.write')
                <a class="btn btn-primary" href="{{ route('people.create') }}">+ {{ __('people.new') }}</a>
            @endcan
        </div>
    </div>


    @include('people.partials.nda-notice', ['locked' => false, 'ndaRequired' => \App\Support\Nda::required(auth()->user())])
    <x-list-view :list="$list" :result="$result" :action="route('people.index')" />
@endsection
