@extends('layouts.app')


@section('rightbar-label', 'Gruppen')
@section('rightbar-active', empty($list->state->filter['groups']) && ! $picks->staff ? '' : '1')
@section('rightbar-top')
    @include('people._staffbar', ['picks' => $picks, 'staffCounts' => $staffCounts])
@endsection
@section('rightbar')
    @include('people._groupbar', ['state' => $list->state, 'tree' => $tree, 'teams' => $teams, 'small' => $small, 'picks' => $picks])
@endsection
@section('title', __('people.title'))

@section('content')
    @php
        // Aus einer Gruppe heraus gefiltert: Pfad der Gruppe im Titel, jedes Element wechselt den Filter
        $gids = \App\Modules\People\GroupPicks::ids($list->state->filter['groups'] ?? '');
        $gid = count($gids) === 1 ? $gids[0] : '';
        // Mehrere Gruppen: Namen im Titel, höchstens drei ausgeschrieben
        $several = count($gids) > 1 ? array_intersect_key($groupNames, array_flip($gids)) : [];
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
    @endphp
    <div class="page-head">
        <div class="title-row">
            <h1>{{ __('people.title') }}
                @if ($path)
                    <span class="title-path">aus {{ $kind }}
                        @foreach ($path as [$pid, $pname])
                            @unless ($loop->first)<span aria-hidden="true">\</span>@endunless
                            <a href="{{ $picks->only($pid) }}" @if ($loop->last) aria-current="true" @endif>{{ $pname }}</a>
                        @endforeach
                    </span>
                @elseif ($several)
                    <span class="title-path">aus {{ count($several) }} {{ $picks->tab === 'small' ? 'Kleingruppen' : ($picks->tab === 'teams' ? 'Teams' : 'Gruppen') }}:
                        @foreach (array_slice($several, 0, 3, true) as $pid => $pname)<a href="{{ $picks->only($pid) }}" title="Nur diese Gruppe anzeigen">{{ $pname }}</a>{{ $loop->last ? '' : ', ' }}@endforeach
                        @if (count($several) > 3) und {{ count($several) - 3 }} weitere @endif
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
