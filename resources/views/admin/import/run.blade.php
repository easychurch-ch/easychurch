@extends('layouts.app')

@section('title', __('admin.import.title'))

@php $s = $run->stats; $preview = $run->status === 'preview'; @endphp

@section('content')
    <a class="back" href="{{ route('admin.import') }}">← {{ __('admin.import.back') }}</a>
    <div class="page-head">
        <div>
            <h1>{{ $preview ? __('admin.import.previewTitle') : __('admin.import.resultTitle') }}: {{ $run->profile_name }}</h1>
            <p class="muted">{{ \Illuminate\Support\Carbon::parse($run->started_at)->format('d.m.Y H:i') }} · {{ $run->user_name }} ·
                <span class="status {{ ['done' => 'ok', 'failed' => 'err'][$run->status] ?? 'run' }}">{{ __("admin.import.status.{$run->status}") }}</span>
                · {{ collect($run->files)->pluck('name')->implode(', ') }}</p>
        </div>
    </div>

    @if ($run->status === 'failed')
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">{{ $run->error }}</div>
    @endif
    @if ($preview)
        <div class="alert alert-info" style="margin-bottom:16px">{{ __('admin.import.previewIntro') }}</div>
    @endif

    @if (! empty($s['formats']))
        <p><strong>{{ __('admin.import.total', ['created' => $s['created'], 'updated' => $s['updated'], 'errors' => $s['errors']]) }}</strong></p>
        <div class="stack">
            @foreach ($s['formats'] as $f)
                <section class="card pad">
                    <h2>{{ $f['key'] }} <span class="small muted">→ {{ isset($targets[$f['target']]) ? __($targets[$f['target']]->label()) : $f['target'] }} · {{ $f['file'] ?? '–' }}</span></h2>
                    @if ($f['problem'])
                        <p class="error-text">{{ $f['problem'] }}</p>
                    @else
                        <div class="inline" style="gap:18px">
                            <span>{{ __('admin.import.rows') }}: <strong>{{ $f['rows'] }}</strong></span>
                            <span>{{ __('admin.import.created') }}: <strong>{{ $f['created'] }}</strong></span>
                            <span>{{ __('admin.import.updated') }}: <strong>{{ $f['updated'] }}</strong></span>
                            <span>{{ __('admin.import.unchanged') }}: <strong>{{ $f['unchanged'] }}</strong></span>
                            <span>{{ __('admin.import.skipped') }}: <strong @if ($f['skipped']) style="color:var(--danger)" @endif>{{ $f['skipped'] }}</strong></span>
                        </div>
                        @if ($f['errors'])
                            <details style="margin-top:10px" @if (count($f['errors']) <= 10) open @endif>
                                <summary class="error-text" style="cursor:pointer">{{ __('admin.import.errorsTitle') }} ({{ count($f['errors']) }}{{ $f['skipped'] > count($f['errors']) ? '+' : '' }})</summary>
                                <table class="data small">
                                    @foreach ($f['errors'] as $e)<tr><td style="width:5rem">{{ __('admin.import.row') }} {{ $e['row'] }}</td><td>{{ $e['message'] }}</td></tr>@endforeach
                                </table>
                                @if ($f['skipped'] > count($f['errors']))<p class="small muted">{{ __('admin.import.moreErrors') }}</p>@endif
                            </details>
                        @endif
                        @if ($f['sample'])
                            <details style="margin-top:10px">
                                <summary class="small muted" style="cursor:pointer">{{ __('admin.import.sample') }}</summary>
                                <div class="lv-table-wrap"><table class="data small lv-table">
                                    <thead><tr>@foreach (array_keys($f['sample'][0]) as $k)<th>{{ $k }}</th>@endforeach</tr></thead>
                                    <tbody>@foreach ($f['sample'] as $row)<tr>@foreach ($row as $v)<td>{{ is_bool($v) ? ($v ? 'ja' : 'nein') : $v }}</td>@endforeach</tr>@endforeach</tbody>
                                </table></div>
                            </details>
                        @endif
                    @endif
                </section>
            @endforeach
        </div>
    @endif

    <div class="actions">
        @if ($preview)
            <form method="post" action="{{ route('admin.import.execute', $run->id) }}" class="js-busy">
                @csrf <button class="btn btn-primary" type="submit">{{ __('admin.import.execute') }}</button>
                <div class="busy" role="status"><span class="spinner"></span> Import läuft …</div>
            </form>
        @endif
        @if (in_array($run->status, ['preview', 'failed'], true))
            <form method="post" action="{{ route('admin.import.discard', $run->id) }}">@csrf <button class="btn" type="submit">{{ __('admin.import.discard') }}</button></form>
        @endif
        @if ($run->status === 'done' && $run->profile_id)
            <form method="post" action="{{ route('admin.import.undo', $run->id) }}" onsubmit="return confirm(@js(__('admin.import.undoQuestion')))">
                @csrf <button class="btn btn-danger" type="submit">{{ __('admin.import.undo') }}</button>
            </form>
        @endif
    </div>

    <script>
        document.querySelectorAll('form.js-busy').forEach((f) => f.addEventListener('submit', () => { f.classList.add('is-busy'); setTimeout(() => document.querySelectorAll('.actions button').forEach((b) => b.disabled = true), 0); }));
    </script>
@endsection
