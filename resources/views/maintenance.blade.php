<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('maintenance.title') }} · {{ site_name() }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <style>{!! \App\Support\Design::css() !!}</style>
</head>
<body>
<div class="login">
    <div class="card pad">
        <h1>{{ __('maintenance.title') }}</h1>
        <p>{{ $text ?: __('maintenance.text') }}</p>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="btn-link" type="submit">{{ __('nav.logout') }}</button></form>
    </div>
</div>
</body>
</html>
