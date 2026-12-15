{{-- Rolle, Team und Basisrolle einer Gruppe als Text. Erwartet $s = [is_role, is_team, grants_level]. --}}
Rolle: <b>{{ ! empty($s['is_role']) ? 'ja' : 'nein' }}</b>@if (! empty($s['is_role']) && ! empty($s['grants_level'])) (Basisrolle «{{ __('tier.level.'.$s['grants_level']) }}»)@endif · Team: <b>{{ ! empty($s['is_team']) ? 'ja' : 'nein' }}</b>
