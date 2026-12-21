{{-- Rundgang durch das Portal (App\Support\Tour, public/js/tour.js): beim ersten Login von selbst, sonst mit ?tour=1 --}}
<dialog class="tour" id="tour" aria-labelledby="tour-title" aria-describedby="tour-body" data-url="{{ route('tour.seen') }}" data-csrf="{{ csrf_token() }}" data-save="{{ \App\Support\Impersonation::active() ? '0' : '1' }}"
    data-go="{{ __('tour.go') }}" data-next="{{ __('tour.next') }}" data-done="{{ __('tour.done') }}" data-progress="{{ __('tour.progress') }}">
    <svg class="tour-shade" aria-hidden="true"><path fill-rule="evenodd"/></svg>
    <div class="tour-card" id="tour-card">
        <div class="tour-bar" aria-hidden="true"><span></span></div>
        <div aria-live="polite">
            <p class="tour-progress"></p>
            <h2 id="tour-title"></h2>
            <div id="tour-body"><p class="tour-text"></p><ul class="tour-items"></ul></div>
        </div>
        <div class="tour-foot">
            <button type="button" class="tour-skip" data-tour="skip">{{ __('tour.skip') }}</button>
            <button type="button" class="btn btn-light" data-tour="back">{{ __('tour.back') }}</button>
            <button type="button" class="btn btn-primary" data-tour="next" autofocus>{{ __('tour.next') }}</button>
        </div>
    </div>
    <script type="application/json" id="tour-steps">{!! json_encode(\App\Support\Tour::steps($user), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
</dialog>
<script src="{{ asset('js/tour.js') }}?v={{ filemtime(public_path('js/tour.js')) }}" defer></script>
