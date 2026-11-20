{{--
    Seitenleiste mit zwei Ebenen (wie myChurchPortal side-nav.tsx): Hauptmenü und Administration.
    Unter /admin ist die Administration offen; Zahnrad und Zurück-Pfeil wechseln die Ebene ohne Seitenwechsel
    (Schiebe-Effekt). Nach jeder Navigation gilt wieder die Adresse.
--}}
@php
    use App\Support\Navigation;
    $nav = Navigation::for(auth()->user());
    $hasAdmin = $nav['management'] || $nav['system'];
    $inAdmin = $hasAdmin && request()->is('admin', 'admin/*');
    $link = fn (array $i) => '<a href="'.e($i['url']).'"'.($i['active'] ? ' aria-current="page"' : '').'>'.Navigation::icon($i['icon']).' <span>'.e($i['label']).'</span></a>';
@endphp
<aside class="sidebar {{ $inAdmin ? 'in-admin' : '' }}" id="sidebar">
    <div class="sb-head">
        <div class="sb-title sb-title-main"><a class="brand" href="{{ route('home') }}">{{ site_name() }}</a></div>
        @if ($hasAdmin)
            <div class="sb-title sb-title-admin">
                <button type="button" class="sb-icon" data-sb-toggle="main" aria-label="{{ __('nav.back') }}" title="{{ __('nav.back') }}">{!! Navigation::icon('back') !!}</button>
                <span>{{ __('nav.admin') }}</span>
            </div>
        @endif
    </div>

    <div class="sb-viewport">
        <div class="sb-track">
            <nav class="sb-layer sb-layer-main" aria-label="{{ __('nav.mainMenu') }}" @if ($inAdmin) inert aria-hidden="true" @endif>
                @foreach ($nav['main'] as $i){!! $link($i) !!}@endforeach
            </nav>
            <nav class="sb-layer sb-layer-admin" aria-label="{{ __('nav.admin') }}" @unless ($inAdmin) inert aria-hidden="true" @endunless>
                @foreach (['management' => __('nav.management'), 'system' => __('nav.systemAdmin')] as $group => $title)
                    @if ($nav[$group])
                        <div class="sb-section" role="group" aria-label="{{ $title }}">
                            <div class="sb-section-title">{{ $title }}</div>
                            @foreach ($nav[$group] as $i){!! $link($i) !!}@endforeach
                        </div>
                    @endif
                @endforeach
            </nav>
        </div>
    </div>

    <div class="sb-foot">
        <span class="sb-version">{{ __('app.version', ['version' => config('easychurch.version')]) }}</span>
        @if ($hasAdmin)
            <button type="button" class="sb-icon sb-gear" data-sb-toggle="flip" aria-pressed="{{ $inAdmin ? 'true' : 'false' }}"
                    aria-label="{{ __('nav.toAdmin') }}" title="{{ __('nav.toAdmin') }}">{!! Navigation::icon('gear') !!}</button>
        @endif
    </div>
</aside>

@if ($hasAdmin)
    <script>
        // Ebene wechseln ohne Seitenwechsel; inert/aria-hidden halten die verdeckte Ebene aus Tastatur und Screenreader.
        (() => {
            const sb = document.getElementById('sidebar');
            const main = sb.querySelector('.sb-layer-main');
            const admin = sb.querySelector('.sb-layer-admin');
            const gear = sb.querySelector('.sb-gear');
            const show = (toAdmin) => {
                sb.classList.toggle('in-admin', toAdmin);
                main.inert = toAdmin; main.setAttribute('aria-hidden', String(toAdmin));
                admin.inert = !toAdmin; admin.setAttribute('aria-hidden', String(!toAdmin));
                gear.setAttribute('aria-pressed', String(toAdmin));
            };
            sb.querySelectorAll('[data-sb-toggle]').forEach((b) => b.addEventListener('click', () => {
                show(b.dataset.sbToggle === 'flip' ? !sb.classList.contains('in-admin') : false);
            }));
        })();
    </script>
@endif
