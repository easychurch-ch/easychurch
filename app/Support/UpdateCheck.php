<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Prüft, ob auf GitHub eine neuere Version freigegeben (veröffentlichtes Release, kein Entwurf/Vorabversion) ist.
 * Das Ergebnis liegt in core_settings (core.update_check), damit die Ampel ohne Netzzugriff antworten kann.
 * Konfiguration: EASYCHURCH_UPDATE_REPO / EASYCHURCH_UPDATE_TOKEN in der .env.
 */
class UpdateCheck
{
    public static function repo(): string
    {
        return trim((string) config('easychurch.update_repo'));
    }

    public static function installed(): string
    {
        return (string) config('easychurch.version');
    }

    /** Version aus einem Tag: «v0.3.0» → «0.3.0». */
    public static function normalize(string $tag): string
    {
        return ltrim(trim($tag), 'vV');
    }

    /** @return array{checked_at: ?string, version: ?string, url: ?string, notes: ?string, zip: ?string, updater: ?string, error: ?string} */
    public static function state(): array
    {
        return (array) Settings::get(Settings::CORE, 'update_check', []) + ['checked_at' => null, 'version' => null, 'url' => null, 'notes' => null, 'zip' => null, 'updater' => null, 'error' => null];
    }

    /** Neuere Version als die installierte, sonst null. @return array{version: string, url: ?string, notes: ?string, zip: ?string, updater: ?string}|null */
    public static function available(): ?array
    {
        $s = self::state();
        if (! $s['version'] || ! version_compare(self::normalize($s['version']), self::normalize(self::installed()), '>')) {
            return null;
        }

        return ['version' => self::normalize($s['version']), 'url' => $s['url'], 'notes' => $s['notes'], 'zip' => $s['zip'], 'updater' => $s['updater']];
    }

    /** Fragt GitHub ab und speichert das Ergebnis. @return array<string, mixed> der gespeicherte Stand */
    public static function refresh(): array
    {
        $repo = self::repo();
        if (! preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
            return self::store(['error' => $repo === '' ? 'Kein Repository eingetragen (EASYCHURCH_UPDATE_REPO in der .env).' : 'Ungültiges Repository: '.$repo]);
        }
        try {
            $req = Http::timeout(10)->acceptJson()->withHeaders(['X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'easychurch-update-check']);
            if ($token = trim((string) config('easychurch.update_token'))) {
                $req = $req->withToken($token);
            }
            $res = $req->get("https://api.github.com/repos/{$repo}/releases/latest");
            if ($token && in_array($res->status(), [401, 403, 404], true)) {
                // Öffentliches Repository: ein abgelaufener oder fremder Token soll die Prüfung nicht verhindern
                $res = Http::timeout(10)->acceptJson()->withHeaders(['X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'easychurch-update-check'])
                    ->get("https://api.github.com/repos/{$repo}/releases/latest");
            }
        } catch (Throwable $e) {
            return self::store(['error' => 'GitHub nicht erreichbar: '.mb_substr($e->getMessage(), 0, 160)]);
        }
        if ($res->status() === 404) {
            return self::store(['error' => 'Noch kein Release gefunden (bei einem privaten Repository: fehlt der Token mit Leserecht?).']);
        }
        if (! $res->ok()) {
            return self::store(['error' => 'GitHub antwortete mit Status '.$res->status().'.']);
        }
        $j = $res->json();
        $zip = collect($j['assets'] ?? [])->first(fn ($a) => str_ends_with((string) ($a['name'] ?? ''), '.zip'));
        $updater = collect($j['assets'] ?? [])->first(fn ($a) => ($a['name'] ?? '') === 'easychurch-updater.php');

        return self::store([
            'version' => self::normalize((string) ($j['tag_name'] ?? '')) ?: null,
            'url' => $j['html_url'] ?? null,
            'notes' => isset($j['body']) ? mb_substr((string) $j['body'], 0, 4000) : null,
            'zip' => $zip['browser_download_url'] ?? null,
            'updater' => $updater['url'] ?? ($updater['browser_download_url'] ?? null),   // API-Adresse des Assets: funktioniert auch bei privaten Repositories (mit Token und Accept: application/octet-stream)
            'error' => null,
        ]);
    }

    /** Ohne Protokolleintrag speichern (läuft täglich). */
    private static function store(array $data): array
    {
        $state = array_merge(self::state(), ['version' => null, 'url' => null, 'notes' => null, 'zip' => null, 'updater' => null, 'error' => null], $data, ['checked_at' => now()->toIso8601String()]);
        DB::table('core_settings')->updateOrInsert(
            ['namespace' => Settings::CORE, 'key' => 'update_check'],
            ['value' => json_encode($state, JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => now()],
        );
        Settings::flush();
        Todos::flush();

        return $state;
    }
}
