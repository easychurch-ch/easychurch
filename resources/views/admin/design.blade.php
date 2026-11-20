@extends('layouts.app')

@section('title', __('admin.design.title'))

@section('content')
    <h1>{{ __('admin.design.title') }}</h1>
    <p class="muted" style="margin-bottom:18px">Drei Markenfarben für die ganze Instanz: Seitenleiste, Kopfbereich, Kacheln und Knöpfe werden daraus gemischt.</p>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="grid">
        <section class="card pad">
            <h2>{{ __('admin.design.schemas') }}</h2>
            @foreach (\App\Support\Design::PRESETS as $key => $p)
                <form method="post" action="{{ route('admin.design.save') }}" class="inline" style="margin-bottom:8px">
                    @csrf @method('put')
                    <input type="hidden" name="preset" value="{{ $key }}">
                    @php $active = $p['dark'] === $design['dark'] && $p['mid'] === $design['mid'] && $p['light'] === $design['light']; @endphp
                    <button class="btn" type="submit" style="width:100%;justify-content:flex-start;{{ $active ? 'border-color:var(--brand-mid);border-width:2px' : '' }}">
                        @foreach (['dark', 'mid', 'light'] as $c)<span style="width:18px;height:18px;border-radius:50%;background:{{ $p[$c] }};display:inline-block"></span>@endforeach
                        {{ $p['label'] }} @if ($active)<span class="small muted">({{ __('admin.design.active') }})</span>@endif
                    </button>
                </form>
            @endforeach
        </section>

        <section class="card pad">
            <h2>{{ __('admin.design.customTitle') }}</h2>
            <form method="post" action="{{ route('admin.design.save') }}">
                @csrf @method('put')
                <div class="form-grid">
                    <label class="field">Dunkel (Seitenleiste, Text)<input type="color" name="dark" value="{{ $design['dark'] }}" style="width:100%;height:38px"></label>
                    <label class="field">Mittel (aktive Einträge, Links)<input type="color" name="mid" value="{{ $design['mid'] }}" style="width:100%;height:38px"></label>
                    <label class="field">Hell (Akzente)<input type="color" name="light" value="{{ $design['light'] }}" style="width:100%;height:38px"></label>
                    <label class="field">{{ __('admin.design.font') }}
                        <select name="font">
                            @foreach (\App\Support\Design::FONTS as $k => $f)
                                <option value="{{ $k }}" @selected($design['font'] === $k)>{{ $f['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <button class="btn btn-primary" type="submit">{{ __('admin.design.save') }}</button>
            </form>
        </section>

        <section class="card pad" style="padding:0;overflow:hidden">
            <div class="hero" style="border-radius:0">
                <div class="kicker">{{ __('admin.design.preview') }}</div>
                <h1>{{ site_name() }}</h1>
                <p>So wirken Kopfbereich und Kacheln.</p>
            </div>
            <div class="tiles" style="padding:14px;margin:0">
                <div class="tile tone-1" style="min-height:90px"><h2>Personen</h2></div>
                <div class="tile tone-2" style="min-height:90px"><h2>Haushalte</h2></div>
            </div>
        </section>
    </div>
@endsection
