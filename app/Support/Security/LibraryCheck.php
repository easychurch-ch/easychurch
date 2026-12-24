<?php

namespace App\Support\Security;

use App\Support\Plugins\Plugins;
use App\Support\Todos;
use Composer\InstalledVersions;
use Composer\Semver\Semver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Vergleicht die installierten PHP-Bibliotheken (easychurch und Plugins) mit den bei Packagist gemeldeten Sicherheitslücken.
 * Packagist erfährt nur die Namen der Bibliotheken. Läuft täglich und bei «Jetzt prüfen», das Ergebnis liegt in core.security_libraries.
 */
class LibraryCheck
{
    private const URL = 'https://packagist.org/api/security-advisories/';

    /** Nach so vielen Tagen ohne geglückte Abfrage gilt das Ergebnis nicht mehr */
    private const MAX_AGE = 3;

    /** @return array<string, array<string, string>> Herkunft («easychurch» oder Name des Plugins) => [Paket => Version] */
    public static function installed(): array
    {
        $out = ['easychurch' => []];
        foreach (InstalledVersions::getAllRawData()[0]['versions'] ?? [] as $name => $p) {
            if (! ($p['dev_requirement'] ?? false) && isset($p['version'])) {   // ohne Entwicklungswerkzeuge und nur «ersetzte» Pakete
                $out['easychurch'][$name] = $p['version'];
            }
        }
        foreach (Plugins::all() as $plugin) {
            $json = json_decode((string) @file_get_contents(Plugins::dir($plugin->id).'/vendor/composer/installed.json'), true);
            $dev = $json['dev-package-names'] ?? [];
            foreach ($json['packages'] ?? [] as $p) {
                if (isset($p['name'], $p['version']) && ! in_array($p['name'], $dev, true)) {
                    $out[$plugin->name][$p['name']] = $p['version_normalized'] ?? $p['version'];
                }
            }
        }

        return $out;
    }

    /** Fragt Packagist ab. Gelingt das nicht, bleibt das letzte Ergebnis stehen. */
    public static function refresh(): bool
    {
        $installed = self::installed();
        try {
            $names = array_values(array_unique(array_merge(...array_values(array_map(array_keys(...), $installed)))));
            $res = Http::timeout(20)->acceptJson()->withHeaders(['User-Agent' => 'easychurch-library-check'])->asForm()->post(self::URL, ['packages' => $names]);
            $advisories = $res->json('advisories');
            if (! $res->ok() || ! is_array($advisories)) {
                throw new RuntimeException('Packagist antwortete mit Status '.$res->status());
            }
            $hits = self::match($installed, $advisories);
        } catch (Throwable $e) {
            SecurityCheck::store('security_libraries', ['error' => mb_substr($e->getMessage(), 0, 160)] + self::state());

            return false;
        }
        SecurityCheck::store('security_libraries', ['at' => now()->toDateTimeString(), 'hits' => $hits, 'error' => null]);
        Todos::flush();

        return true;
    }

    /** @return list<array{source: string, package: string, version: string, severity: ?string}> höchstens ein Eintrag je Bibliothek, mit der höchsten Stufe */
    public static function match(array $installed, array $advisories): array
    {
        $rank = ['low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];
        $hits = [];
        foreach ($installed as $source => $packages) {
            foreach ($packages as $package => $version) {
                foreach ($advisories[$package] ?? [] as $a) {
                    if (! Semver::satisfies($version, (string) $a['affectedVersions'])) {
                        continue;
                    }
                    $old = $hits["{$source}/{$package}"] ?? null;
                    $severity = $a['severity'] ?? null;
                    if (! $old || ($rank[$severity] ?? 2) > ($rank[$old['severity']] ?? 2)) {
                        $hits["{$source}/{$package}"] = ['source' => $source, 'package' => $package, 'version' => $version, 'severity' => $severity];
                    }
                }
            }
        }

        return array_values($hits);
    }

    /** @return array{at: ?string, hits: list<array>, error: ?string} */
    public static function state(): array
    {
        return (array) SecurityCheck::value('security_libraries', []) + ['at' => null, 'hits' => [], 'error' => null];
    }

    /** Funde, deren Bibliothek noch in derselben Version installiert ist: Nach einem Update verschwindet die Meldung sofort. @return list<array> */
    public static function hits(): array
    {
        $hits = self::state()['hits'];
        $installed = $hits ? self::installed() : [];

        return array_values(array_filter($hits, fn ($h) => ($installed[$h['source']][$h['package']] ?? null) === $h['version']));
    }

    public static function finding(): array
    {
        $label = 'Bibliotheken ohne bekannte Lücken';
        $s = self::state();
        if ($hits = self::hits()) {
            $severe = array_filter($hits, fn ($h) => $h['severity'] !== 'low');

            return Finding::make('app.libraries', $label, $severe ? 'fail' : 'warn',
                'Bekannte Lücke in: '.implode(', ', array_map(fn ($h) => $h['package'].' ('.$h['source'].')', $hits)),
                'Eine neue Version von easychurch oder vom Plugin behebt das. Unter «Übersicht» auf «Jetzt prüfen» klicken oder unter «Plugins» nachsehen und aktualisieren. Gibt es noch keine neue Version, den Support von easychurch fragen.');
        }
        if (! $s['at'] || Carbon::parse($s['at'])->lt(now()->subDays(self::MAX_AGE))) {
            return Finding::make('app.libraries', $label, 'unknown', $s['at'] ? 'In den letzten '.self::MAX_AGE.' Tagen ist keine Abfrage gelungen' : 'Noch keine Abfrage gelungen',
                'Auf «Jetzt prüfen» klicken. Täglich geschieht das über die geplante Aufgabe. Der Server muss packagist.org erreichen.');
        }

        return Finding::make('app.libraries', $label, 'ok', 'zuletzt abgefragt am '.Carbon::parse($s['at'])->format('d.m.Y H:i'));
    }
}
