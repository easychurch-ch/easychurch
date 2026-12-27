<?php

namespace App\Support\Plugins;

use App\Support\ScheduledTasks;
use Cron\CronExpression;

/**
 * Manifest eines Plugins (plugin.json im Wurzelordner des Plugins). Beschreibung aller Felder: docs/plugins.md.
 * parse() prüft streng und liefert eine bereinigte Fassung; Fehler kommen als Liste deutscher Sätze zurück.
 */
final class Manifest
{
    public const FILE = 'plugin.json';

    /** Versionen der Plugin-API, die dieses easychurch anbietet. */
    public const API_VERSIONS = ['1'];

    /** Daten-Berechtigungen (Scopes) der Plugin-API v1 mit Beschreibung für die Freigabe. */
    public const SCOPES = [
        'user:self' => 'Angemeldete Person: ID, Name, E-Mail, Stufe und ihre Rechte im Plugin (Start-Ticket)',
        'users:read' => 'Liste aller Konten: ID, Name, E-Mail, Stufe, aktiv (keine Personendaten)',
        'access:read' => 'Schliesssystem: alle Schliessgruppen, die Namen der berechtigten Personen und die Schlüssel, die sie haben (Personendaten, nur für Plugins zum Schliesssystem)',
        'keys:assign' => 'Schliesssystem: einer Person einen Schlüssel zuweisen, der dort schon besteht (nur im Auftrag von jemandem, der Schlüssel ausgeben darf)',
        'mail:send' => 'E-Mails über den Versand von easychurch schicken (der Testmodus gilt)',
    ];

    public const FIELD_TYPES = ['text', 'textarea', 'url', 'email', 'number', 'bool', 'select', 'secret'];

    public const HOOKS = ['install', 'update', 'uninstall'];

    public const ID_PATTERN = '/^[a-z][a-z0-9-]{1,39}$/';

    /** Namen, die als Plugin-ID nicht erlaubt sind (Routen, Ordner). */
    private const RESERVED = ['admin', 'api', 'apps', 'plugins', 'easychurch', 'core', 'login', 'public', 'storage'];

    /**
     * @return array{0: ?array<string, mixed>, 1: list<string>} bereinigtes Manifest (oder null) und Fehler
     */
    public static function parse(string $json): array
    {
        $raw = json_decode($json, true);
        if (! is_array($raw) || array_is_list($raw)) {
            return [null, ['plugin.json ist kein gültiges JSON-Objekt.']];
        }
        $e = [];
        $str = fn (string $k, int $max, bool $required = true) => self::str($raw, $k, $max, $required, $e);

        $id = $str('id', 40);
        if ($id !== null && (! preg_match(self::ID_PATTERN, $id) || in_array($id, self::RESERVED, true))) {
            $e[] = "Die ID «{$id}» ist nicht erlaubt (Kleinbuchstaben, Ziffern und Bindestrich, 2–40 Zeichen, beginnt mit einem Buchstaben).";
        }
        $name = $str('name', 80);
        $version = $str('version', 40);
        if ($version !== null && ! preg_match('/^\d+\.\d+\.\d+([-+][0-9A-Za-z.-]+)?$/', $version)) {
            $e[] = "Die Version «{$version}» hat nicht die Form 1.2.3.";
        }
        $description = $str('description', 500, false) ?? '';
        $api = isset($raw['api']) ? (string) $raw['api'] : '1';
        if (! in_array($api, self::API_VERSIONS, true)) {
            $e[] = "Das Plugin verlangt die Plugin-API {$api}; dieses easychurch bietet ".implode(', ', self::API_VERSIONS).'.';
        }
        $entry = $str('entry', 200, false) ?? 'index.php';
        if (! self::relativePath($entry)) {
            $e[] = 'Der Einstiegspunkt (entry) muss ein Pfad innerhalb des Plugins sein.';
        }

        $scopes = $raw['scopes'] ?? [];
        if (! is_array($scopes) || ! array_is_list($scopes)) {
            $e[] = 'scopes muss eine Liste sein.';
            $scopes = [];
        }
        foreach ($scopes as $s) {
            if (! is_string($s) || ! isset(self::SCOPES[$s])) {
                $e[] = 'Unbekannter Scope «'.(is_string($s) ? $s : json_encode($s)).'». Möglich: '.implode(', ', array_keys(self::SCOPES)).'.';
            }
        }
        $scopes = array_values(array_unique(array_filter($scopes, fn ($s) => is_string($s) && isset(self::SCOPES[$s]))));

        $permissions = [];
        $rawPerms = $raw['permissions'] ?? ['view' => ($name ?? 'Plugin').' nutzen'];
        if (! is_array($rawPerms) || array_is_list($rawPerms)) {
            $e[] = 'permissions muss ein Objekt sein, z. B. {"view": "… nutzen", "admin": "… einrichten"}.';
            $rawPerms = [];
        }
        foreach ($rawPerms as $k => $label) {
            if (! preg_match('/^[a-z][a-z0-9_-]{0,30}$/', (string) $k)) {
                $e[] = "Ungültiger Rechte-Name «{$k}».";

                continue;
            }
            if (! is_string($label) || trim($label) === '' || mb_strlen($label) > 120) {
                $e[] = "Recht «{$k}»: Beschreibung fehlt oder ist zu lang.";

                continue;
            }
            $permissions[(string) $k] = trim($label);
        }
        if (! isset($permissions['view'])) {
            $e[] = 'Das Recht «view» fehlt (wer das Plugin sieht).';
        }

        $menu = is_array($raw['menu'] ?? null) ? $raw['menu'] : [];
        $menu = [
            'label' => mb_substr(trim((string) ($menu['label'] ?? $name ?? '')), 0, 40),
            'icon' => preg_match('/^[a-z-]{1,20}$/', (string) ($menu['icon'] ?? '')) ? $menu['icon'] : 'grid',
            'permission' => isset($permissions[(string) ($menu['permission'] ?? 'view')]) ? (string) ($menu['permission'] ?? 'view') : 'view',
            'tile' => mb_substr(trim((string) ($menu['tile'] ?? $description)), 0, 160),
        ];

        $config = [];
        $rawConfig = $raw['config'] ?? [];
        if (! is_array($rawConfig) || ! array_is_list($rawConfig)) {
            $e[] = 'config muss eine Liste von Feldern sein.';
            $rawConfig = [];
        }
        foreach ($rawConfig as $i => $f) {
            $n = $i + 1;
            if (! is_array($f) || ! preg_match('/^[a-z][a-z0-9_]{0,40}$/', (string) ($f['key'] ?? ''))) {
                $e[] = "Konfig-Feld {$n}: key fehlt oder ist ungültig.";

                continue;
            }
            $type = (string) ($f['type'] ?? 'text');
            if (! in_array($type, self::FIELD_TYPES, true)) {
                $e[] = "Konfig-Feld «{$f['key']}»: Typ «{$type}» unbekannt.";

                continue;
            }
            if (isset($config[$f['key']])) {
                $e[] = "Konfig-Feld «{$f['key']}» kommt doppelt vor.";

                continue;
            }
            $options = array_values(array_map('strval', array_filter((array) ($f['options'] ?? []), 'is_scalar')));
            if ($type === 'select' && ! $options) {
                $e[] = "Konfig-Feld «{$f['key']}»: Auswahl ohne options.";
            }
            $config[$f['key']] = [
                'key' => $f['key'], 'type' => $type,
                'label' => mb_substr(trim((string) ($f['label'] ?? $f['key'])), 0, 120),
                'help' => mb_substr(trim((string) ($f['help'] ?? '')), 0, 300),
                'required' => (bool) ($f['required'] ?? false),
                'default' => $type === 'secret' ? null : ($f['default'] ?? null),
                'options' => $options,
            ];
        }

        $preserve = [];
        foreach ((array) ($raw['preserve'] ?? []) as $path) {
            if (! is_string($path) || ! self::relativePath($path) || str_contains($path, '?') || trim($path, '/') === '' || trim($path, '/') === '.') {
                $e[] = 'preserve: «'.(is_string($path) ? $path : json_encode($path)).'» ist kein Pfad innerhalb des Plugins.';

                continue;
            }
            $preserve[] = trim($path, '/');
        }

        $hooks = [];
        foreach ((array) ($raw['hooks'] ?? []) as $k => $path) {
            if (! in_array($k, self::HOOKS, true)) {
                $e[] = "Unbekannter Hook «{$k}». Möglich: ".implode(', ', self::HOOKS).'.';

                continue;
            }
            if (! is_string($path) || ! self::relativePath($path)) {
                $e[] = "Hook «{$k}»: Pfad muss innerhalb des Plugins liegen.";

                continue;
            }
            $hooks[$k] = $path;
        }

        $tasks = [];
        $rawTasks = $raw['tasks'] ?? [];
        if (! is_array($rawTasks) || ! array_is_list($rawTasks)) {
            $e[] = 'tasks muss eine Liste sein.';
            $rawTasks = [];
        }
        foreach ($rawTasks as $i => $t) {
            $n = $i + 1;
            if (! is_array($t) || ! preg_match('/^[a-z][a-z0-9_-]{0,40}$/', (string) ($t['key'] ?? '')) || isset($tasks[$t['key']])) {
                $e[] = "Geplante Aufgabe {$n}: key fehlt, ist ungültig oder kommt doppelt vor.";

                continue;
            }
            if (! is_string($t['title'] ?? null) || trim($t['title']) === '' || ! is_string($t['path'] ?? null) || ! self::relativePath($t['path'])) {
                $e[] = "Geplante Aufgabe «{$t['key']}»: title fehlt, oder path liegt nicht innerhalb des Plugins.";

                continue;
            }
            $cron = is_string($t['schedule'] ?? null) ? trim($t['schedule']) : '';
            if (count(explode(' ', $cron)) !== 5 || ! CronExpression::isValidExpression($cron)) {
                $e[] = "Geplante Aufgabe «{$t['key']}»: schedule ist kein gültiger Zeitplan, z. B. «30 7 * * *».";

                continue;
            }
            $tasks[$t['key']] = [
                'key' => $t['key'], 'title' => mb_substr(trim($t['title']), 0, 80), 'description' => is_string($t['description'] ?? null) ? mb_substr(trim($t['description']), 0, 300) : '',
                'schedule' => $cron, 'path' => $t['path'], 'minutes' => is_int($t['minutes'] ?? null) ? min(ScheduledTasks::PLUGIN_MAX_MINUTES, max(1, $t['minutes'])) : 5,
                'on_time_only' => ($t['on_time_only'] ?? false) === true,
            ];
        }

        if ($e) {
            return [null, $e];
        }

        return [[
            'id' => $id, 'name' => $name, 'version' => $version, 'description' => $description, 'api' => $api, 'entry' => $entry,
            'scopes' => $scopes, 'permissions' => $permissions, 'menu' => $menu, 'config' => array_values($config), 'hooks' => $hooks, 'tasks' => array_values($tasks), 'preserve' => array_values(array_unique($preserve)),
        ], []];
    }

    /** Relativer Pfad ohne «..», ohne Schema und ohne führenden Schrägstrich (Query erlaubt). */
    public static function relativePath(string $p): bool
    {
        $path = explode('?', $p, 2)[0];

        return $p !== '' && strlen($p) <= 200 && ! str_starts_with($path, '/') && ! str_contains($path, '\\') && ! str_contains($path, '://')
            && ! in_array('..', explode('/', $path), true) && preg_match('#^[A-Za-z0-9._/-]*$#', $path) === 1;
    }

    private static function str(array $raw, string $k, int $max, bool $required, array &$e): ?string
    {
        $v = $raw[$k] ?? null;
        if ($v === null || (is_string($v) && trim($v) === '')) {
            if ($required) {
                $e[] = "Das Feld «{$k}» fehlt.";
            }

            return null;
        }
        if (! is_string($v) && ! is_int($v) && ! is_float($v)) {
            $e[] = "Das Feld «{$k}» muss Text sein.";

            return null;
        }
        $v = trim((string) $v);
        if (mb_strlen($v) > $max) {
            $e[] = "Das Feld «{$k}» ist länger als {$max} Zeichen.";

            return null;
        }

        return $v;
    }
}
