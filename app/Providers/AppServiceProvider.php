<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Reverse Proxy: nur von diesen Adressen werden die wirkliche IP-Adresse des Besuchers und «https» übernommen (nie Server- oder Pfadangaben)
        TrustProxies::at(config('easychurch.trusted_proxies'));
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        // Einmalwert der Content-Security-Policy an jedes <script> der Vorlagen (siehe App\Http\Middleware\SecurityHeaders)
        Blade::prepareStringsForCompilationUsing(fn (string $view) => preg_replace('/<script(?=[\s>])(?![^>]*\bnonce=)/', '<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"', $view));

        // Mailserver aus der Administration. Nicht in Tests: sie dürfen nie echte Mails verschicken.
        if (! $this->app->runningUnitTests()) {
            \App\Support\MailSettings::apply();
        }

        // E-Mail-Testmodus: leitet um und legt .eml-Dateien ab
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, [\App\Support\MailTestMode::class, 'handle']);

        // Rechte der installierten Plugins (plugin.<id>.<recht>) zu den festen Rechten; Begrenzung der Plugin-API pro Plugin
        \App\Support\Plugins\Plugins::registerPermissions();
        \Illuminate\Support\Facades\RateLimiter::for('plugin-api', fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by('plugin:'.($r->attributes->get('plugin')?->id ?? $r->ip())));
        \Illuminate\Support\Facades\RateLimiter::for('plugin-mail', fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perHour(100)->by('plugin-mail:'.($r->attributes->get('plugin')?->id ?? $r->ip())));

        // Rechte-Schlüssel aus config/permissions.php als Gates: @can('people.read'), middleware('can:people.write')
        Gate::before(function (User $user, string $ability) {
            return array_key_exists($ability, config('permissions')) ? Permissions::can($user, $ability) : null;
        });
    }
}
