<?php

namespace App\Support;

use App\Http\Controllers\Admin\AuthSettingsController;
use App\Models\User;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Synology-Dienste im Hauptmenü (Systemadministration → Anmeldung & SSO → «Synology-Dienste einbetten»).
 * Nur wenn die Anmeldung über SSO läuft: Die Adresse der Synology ergibt sich aus dem OIDC Issuer (…/webman/sso),
 * kann aber abweichend eingetragen werden. Angeboten werden nur Dienste, die auf der Synology antworten.
 */
class Synology
{
    /** Bekannte Dienste: Schlüssel => [Text, Pfad auf der Synology, Symbol] */
    public const SERVICES = [
        'file' => ['File Station', '/file', 'folder'],
        'audio' => ['Audio Station', '/audio', 'music'],
        'office' => ['Synology Office', '/office', 'doc'],
        'photo' => ['Synology Photos', '/photo', 'image'],
        'dsm' => ['DSM', '/', 'grid'],   // ganze Oberfläche der Synology mit allen Apps, für die die Person ein Recht hat
    ];

    /** Adresse der Synology (ohne / am Schluss) oder null. */
    public static function baseUrl(): ?string
    {
        $url = trim((string) AuthSettingsController::get('synology_url'));
        if ($url === '') {
            $issuer = (string) AuthSettingsController::get('oidc_issuer');
            $p = parse_url($issuer);
            if (empty($p['scheme']) || empty($p['host'])) {
                return null;
            }
            $url = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
        }

        return rtrim($url, '/');
    }

    /** Läuft die Anmeldung über SSO? Nur dann gibt es die Option. */
    public static function ssoActive(): bool
    {
        return AuthSettingsController::get('sso_provider') === 'oidc' && self::baseUrl() !== null;
    }

    /** Eingeschaltet und Adresse bekannt. */
    public const DEFAULT_MENU_LABEL = 'Dateiablage';

    /** Name der Trennlinie über den Synology-Diensten im Menü */
    public static function menuLabel(): string
    {
        $label = trim((string) AuthSettingsController::get('synology_menu_label'));

        return $label !== '' ? $label : self::DEFAULT_MENU_LABEL;
    }

    /**
     * Darf die Person die Dienste sehen? Nur wer sich schon einmal per SSO angemeldet hat (oidc_sub), sonst hat sie
     * auf der Synology kein Konto und die Menüpunkte bringen nichts. Besucher nie.
     */
    public static function availableFor(?User $user): bool
    {
        return $user && ! $user->isVisitor() && (string) $user->oidc_sub !== '' && self::enabled();
    }

    public static function enabled(): bool
    {
        return self::ssoActive() && (bool) AuthSettingsController::get('synology_embed', false);
    }

    /** Ausgewählte Dienste (Schlüssel). @return list<string> */
    public static function selected(): array
    {
        // Reihenfolge wie gespeichert (in der Administration per Ziehen festgelegt)
        return array_values(array_unique(array_intersect((array) AuthSettingsController::get('synology_services', []), array_keys(self::SERVICES))));
    }

    /** Name des Dienstes im Menü: eigener Name aus der Administration, sonst der Standardname. */
    public static function label(string $key): string
    {
        $own = trim((string) (((array) AuthSettingsController::get('synology_service_labels', []))[$key] ?? ''));

        return $own !== '' ? $own : self::SERVICES[$key][0];
    }

    public static function url(string $key): string
    {
        return self::baseUrl().self::SERVICES[$key][1];
    }

    /**
     * Welche Dienste antworten auf der Synology? Antwort 2xx/3xx = läuft, 404/Fehler = nicht installiert oder gestoppt.
     * Ergebnis 10 Minuten zwischengespeichert; $fresh = neu prüfen.
     *
     * @return array<string, bool>
     */
    public static function running(bool $fresh = false): array
    {
        $base = self::baseUrl();
        if (! $base) {
            return array_fill_keys(array_keys(self::SERVICES), false);
        }
        $key = 'synology.running.'.md5($base);
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, 600, function () use ($base) {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn ($k) => $pool->as($k)->timeout(4)->connectTimeout(3)->withoutRedirecting()->get($base.self::SERVICES[$k][1]),
                array_keys(self::SERVICES)
            ));
            $out = [];
            foreach (array_keys(self::SERVICES) as $k) {
                $r = $responses[$k] ?? null;
                $out[$k] = $r instanceof \Illuminate\Http\Client\Response && $r->status() >= 200 && $r->status() < 400;
            }

            return $out;
        });
    }

    /**
     * Menüpunkte für das Hauptmenü (nach einer Trennlinie). Nur für Personen mit SSO-Konto (siehe availableFor).
     *
     * @return list<array{key: string, label: string, icon: string, url: string, external: string, active: bool}>
     */
    public static function menu(?User $user): array
    {
        if (! self::availableFor($user)) {
            return [];
        }
        $current = request()->routeIs('synology.show') ? request()->route('service') : null;

        return array_map(fn ($k) => [
            'key' => 'synology-'.$k, 'label' => self::label($k), 'icon' => self::SERVICES[$k][2],
            'url' => route('synology.show', $k), 'external' => self::url($k), 'active' => $current === $k,
        ], self::selected());
    }
}
