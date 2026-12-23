<?php

namespace App\Support\Plugins;

use App\Support\Settings;
use App\Support\Todos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Offizielle Plugins: alle Repositories der GitHub-Organisation (Standard easychurch-ch) mit dem Topic
 * «easychurch-plugin» oder mit einem Namen «easychurch-…» und einer gültigen plugin.json. Je Repository werden das neueste Release und dessen plugin.json gelesen (ID, Name, Beschreibung).
 * Private Repositories sind dabei, wenn ein Token hinterlegt ist, der sie lesen darf (GitHubToken).
 * Das Ergebnis liegt in core_settings (core.plugin_catalog), damit die Seite ohne Netzzugriff antworten kann.
 * Danach erhalten installierte Plugins mit derselben ID die neueste Version (core_plugins.latest_*) – auch solche,
 * die aus einer ZIP-Datei stammen. So zeigen Ampel und Liste ein Update an, und es lässt sich direkt aus der offiziellen
 * Quelle einspielen. Konfiguration: EASYCHURCH_PLUGIN_CATALOG (Konto «besitzer», leer = aus).
 */
class PluginCatalog
{
    public const TOPIC = 'easychurch-plugin';

    public const KEY = 'plugin_catalog';

    /** Höchstens so lange gilt der Stand, danach lädt die Seite ihn neu (die tägliche Prüfung hält ihn sonst frisch). */
    public const MAX_AGE_HOURS = 24;

    public static function owner(): string
    {
        return trim((string) config('easychurch.plugin_catalog'));
    }

    /** Adresse der Übersicht auf GitHub. */
    public static function url(): ?string
    {
        return self::owner() === '' ? null : 'https://github.com/orgs/'.rawurlencode(self::owner()).'/repositories?q=topic%3A'.self::TOPIC;
    }

    /** @return array{checked_at: ?string, error: ?string, token_error: ?string, private_repos: int, items: list<array<string, mixed>>} */
    public static function state(): array
    {
        $s = (array) Settings::get(Settings::CORE, self::KEY, []) + ['checked_at' => null, 'error' => null, 'token_error' => null, 'private_repos' => 0, 'items' => []];
        $s['items'] = array_values(array_filter((array) $s['items'], 'is_array'));

        return $s;
    }

    /** @return list<array<string, ?string>> */
    public static function items(): array
    {
        return self::state()['items'];
    }

    /** Eintrag zur Plugin-ID oder null. @return array<string, ?string>|null */
    public static function find(string $id): ?array
    {
        foreach (self::items() as $item) {
            if (($item['id'] ?? null) === $id) {
                return $item;
            }
        }

        return null;
    }

    /** Repository der offiziellen Quelle für ein installiertes Plugin oder null. */
    public static function repoFor(string $id): ?string
    {
        return self::find($id)['repo'] ?? null;
    }

    public static function stale(): bool
    {
        $at = self::state()['checked_at'];

        return self::owner() !== '' && (! $at || now()->diffInHours(Carbon::parse($at), true) >= self::MAX_AGE_HOURS);
    }

    /** Liste auf GitHub neu lesen, speichern und auf die installierten Plugins übertragen. @return array<string, mixed> */
    public static function refresh(): array
    {
        $owner = self::owner();
        if ($owner === '') {
            return self::store(['items' => [], 'error' => null, 'token_error' => null, 'private_repos' => 0]);
        }
        if (! preg_match('#^[A-Za-z0-9_.-]+$#', $owner)) {
            return self::store(['error' => 'Ungültiges Konto für offizielle Plugins: '.$owner]);
        }
        try {
            // 1. Ohne Token: alle öffentlichen Plugins. So stehen sie auch dann in der Liste, wenn der Token nicht stimmt.
            $public = PluginPackage::api('/orgs/'.$owner.'/repos?type=public&per_page=100', false)
                ?? PluginPackage::api('/users/'.$owner.'/repos?type=owner&per_page=100', false)
                ?? throw new PluginException("Das Konto «{$owner}» gibt es auf GitHub nicht.");
            $items = self::plugins($public);
        } catch (PluginException $e) {
            return self::store(['error' => mb_substr($e->getMessage(), 0, 250)]);   // alter Stand bleibt sichtbar
        }
        // 2. Mit Token: die privaten dazu
        [$private, $tokenError] = self::privateRepos($owner);
        $items = [...$items, ...self::plugins($private)];
        $state = self::store(['items' => $items, 'error' => null, 'token_error' => $tokenError, 'private_repos' => count($private)]);
        self::sync($items);

        return $state;
    }

    /**
     * Private Repositories des Kontos, die der hinterlegte Token sieht, und was damit nicht stimmt.
     *
     * @return array{0: list<array<string, mixed>>, 1: ?string}
     */
    private static function privateRepos(string $owner): array
    {
        if (! GitHubToken::get()) {
            return [[], null];
        }
        $found = [];
        // Zwei Wege, weil nicht jede Art von Token die Repositories der Organisation auf beiden zeigt
        foreach (["/orgs/{$owner}/repos?type=private&per_page=100", '/user/repos?visibility=private&per_page=100'] as $path) {
            try {
                $repos = PluginPackage::api($path);
            } catch (PluginException $e) {
                $error ??= $e->getMessage();

                continue;
            }
            if (PluginPackage::$tokenRejected) {
                $error ??= 'GitHub lehnt den hinterlegten Token ab (abgelaufen, widerrufen oder von der Organisation gesperrt).';

                continue;
            }
            foreach ($repos ?? [] as $r) {
                if (is_array($r) && ($r['private'] ?? false) && strcasecmp(explode('/', (string) ($r['full_name'] ?? ''))[0], $owner) === 0) {
                    $found[strtolower($r['full_name'])] = $r;
                }
            }
        }
        if ($found) {
            return [array_values($found), null];
        }

        // Der Token der Update-Prüfung ist nicht für Plugins gedacht: dann nichts melden
        return [[], GitHubToken::source() === 'update' ? null : mb_substr(($error ?? "GitHub nimmt den Token an, zeigt damit aber kein privates Repository von «{$owner}». "
            ."Beim Token muss «Resource owner» auf «{$owner}» stehen, und unter «Repository access» müssen die Plugins ausgewählt sein.").' Private Plugins fehlen darum in der Liste.', 0, 500)];
    }

    /**
     * Die Plugins unter den Repositories, nach Name sortiert.
     *
     * @param  array<int|string, mixed>  $repos
     * @return list<array<string, mixed>>
     */
    private static function plugins(array $repos): array
    {
        $items = [];
        foreach ($repos as $r) {
            if (! is_array($r) || ($r['archived'] ?? false) || ($r['fork'] ?? false)) {
                continue;
            }
            // Mit Topic immer (Fehler sichtbar); sonst Repositories «easychurch-…», sofern sie eine gültige plugin.json haben
            $topic = in_array(self::TOPIC, (array) ($r['topics'] ?? []), true);
            if (! $topic && ! str_starts_with(strtolower((string) ($r['name'] ?? '')), 'easychurch-')) {
                continue;
            }
            $item = self::item($r);
            if ($topic || $item['id'] || $item['unreadable']) {
                $items[] = array_diff_key($item, ['unreadable' => true]);
            }
        }
        usort($items, fn ($a, $b) => strcasecmp((string) $a['name'], (string) $b['name']));

        return $items;
    }

    /** Darf der Token den Inhalt eines privaten Repositorys lesen? Ohne Recht «Contents» meldet GitHub 403 oder 404. */
    private static function readable(string $repo): bool
    {
        try {
            return PluginPackage::api("/repos/{$repo}/contents") !== null;
        } catch (PluginException) {
            return false;
        }
    }

    /** Ein Repository: neuestes Release und dessen plugin.json. @param array<string, mixed> $r @return array<string, mixed> */
    private static function item(array $r): array
    {
        $repo = (string) $r['full_name'];
        $item = [
            'repo' => $repo, 'url' => $r['html_url'] ?? "https://github.com/{$repo}", 'id' => null,
            'name' => (string) $r['name'], 'description' => $r['description'] ?? null, 'version' => null, 'released_at' => null, 'error' => null,
            'private' => (bool) ($r['private'] ?? false), 'unreadable' => false,
        ];
        try {
            $rel = PluginPackage::api("/repos/{$repo}/releases/latest");
            $ref = $rel ? (string) ($rel['tag_name'] ?? '') : '';
            $item['version'] = $ref !== '' ? ltrim($ref, 'vV') : null;
            $item['released_at'] = $rel['published_at'] ?? null;
            $file = PluginPackage::api("/repos/{$repo}/contents/plugin.json".($ref !== '' ? '?ref='.rawurlencode($ref) : ''));
            $m = $file && isset($file['content']) ? json_decode((string) base64_decode((string) $file['content']), true) : null;
            if (is_array($m) && is_string($m['id'] ?? null) && preg_match(Manifest::ID_PATTERN, $m['id'])) {
                $item['id'] = $m['id'];
                $item['name'] = is_string($m['name'] ?? null) && $m['name'] !== '' ? $m['name'] : $item['name'];
                $item['description'] = is_string($m['description'] ?? null) && $m['description'] !== '' ? $m['description'] : $item['description'];
                $item['version'] ??= is_string($m['version'] ?? null) ? $m['version'] : null;
            } else {
                $item['error'] = 'Keine gültige plugin.json im Repository.';
            }
            if (! $rel) {
                $item['error'] ??= 'Noch kein Release veröffentlicht.';
            }
        } catch (Throwable $e) {
            $item['error'] = mb_substr($e->getMessage(), 0, 200);
        }
        if ($item['private'] && ! $item['id'] && ! self::readable($repo)) {
            $item['unreadable'] = true;
            $item['error'] = 'Der Token darf den Inhalt nicht lesen (Recht «Contents: Read-only»), oder das Repository ist leer.';
        }

        return $item;
    }

    /** Installierte Plugins aus der offiziellen Quelle: neueste Version eintragen (Ampel, Liste, Update-Knopf). @param list<array<string, ?string>> $items */
    private static function sync(array $items): void
    {
        if (! Plugins::ready()) {
            return;
        }
        foreach ($items as $item) {
            $p = $item['id'] && $item['version'] ? Plugins::find($item['id']) : null;
            // Plugins aus einem anderen Repository (eigene Abwandlung) prüft checkLatest() an ihrer eigenen Quelle
            if (! $p || ($p->source_type === 'git' && strcasecmp((string) $p->source_repo, (string) $item['repo']) !== 0)) {
                continue;
            }
            DB::table('core_plugins')->where('id', $p->id)->update(['latest_version' => $item['version'], 'latest_error' => null, 'latest_checked_at' => now()]);
        }
        Plugins::flush();
        Todos::flush();
    }

    /** Ohne Protokolleintrag speichern (läuft täglich). @param array<string, mixed> $data @return array<string, mixed> */
    private static function store(array $data): array
    {
        $state = array_merge(self::state(), $data, ['checked_at' => now()->toIso8601String()]);
        DB::table('core_settings')->updateOrInsert(
            ['namespace' => Settings::CORE, 'key' => self::KEY],
            ['value' => json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now(), 'created_at' => now()],
        );
        Settings::flush();

        return $state;
    }
}
