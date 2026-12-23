<?php

namespace App\Support\Plugins;

use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * GitHub-Token für private Plugin-Repositories. Reihenfolge: EASYCHURCH_PLUGIN_TOKEN in der .env, dann der unter Plugins eingetragene
 * (verschlüsselt in core_settings, nie wieder angezeigt, im Protokoll ***), zuletzt der Token der Update-Prüfung.
 */
final class GitHubToken
{
    public const KEY = 'plugin_github_token';

    public static function get(): ?string
    {
        return self::env() ?? self::stored() ?? (trim((string) config('easychurch.update_token')) ?: null);
    }

    /** Woher der geltende Token kommt: «env», «settings», «update» oder null (keiner). */
    public static function source(): ?string
    {
        return match (true) {
            self::env() !== null => 'env',
            self::stored() !== null => 'settings',
            self::get() !== null => 'update',
            default => null,
        };
    }

    /** Zeitpunkt, an dem der Token unter Plugins gespeichert wurde. */
    public static function savedAt(): ?string
    {
        return ((array) Settings::get(Settings::CORE, self::KEY, []))['saved_at'] ?? null;
    }

    /** Bei GitHub prüfen und verschlüsselt speichern. Ein abgelehnter Token wird nicht gespeichert. */
    public static function save(string $token): void
    {
        $token = trim($token);
        if (! preg_match('/^[A-Za-z0-9_]{20,255}$/', $token)) {
            throw new PluginException('Das ist kein gültiger GitHub-Token. Er beginnt mit «github_pat_» oder «ghp_».');
        }
        try {
            $status = Http::timeout(15)->withToken($token)->withHeaders(['Accept' => 'application/vnd.github+json', 'User-Agent' => 'easychurch-plugins'])
                ->get(PluginPackage::apiBase().'/rate_limit')->status();   // braucht kein Recht, meldet aber einen falschen Token mit 401
        } catch (Throwable) {
            throw new PluginException('GitHub ist nicht erreichbar. Der Token wurde nicht gespeichert.');
        }
        if ($status !== 200) {
            throw new PluginException($status === 401 ? 'GitHub lehnt diesen Token ab (falsch kopiert, abgelaufen oder widerrufen). Er wurde nicht gespeichert.'
                : "GitHub antwortete mit Status {$status}. Der Token wurde nicht gespeichert.");
        }
        Settings::set(Settings::CORE, self::KEY, ['value' => Crypt::encryptString($token), 'saved_at' => now()->toIso8601String()], sensitive: true);
    }

    public static function clear(): void
    {
        Settings::set(Settings::CORE, self::KEY, null, sensitive: true);
    }

    /** Seite auf GitHub, auf der ein passender Token (nur lesen) vorausgefüllt ist. */
    public static function createUrl(): string
    {
        return 'https://github.com/settings/personal-access-tokens/new?'.http_build_query(array_filter([
            'name' => 'easychurch Plugins', 'target_name' => PluginCatalog::owner(), 'contents' => 'read', 'expires_in' => 366,
        ]));
    }

    private static function env(): ?string
    {
        return trim((string) config('easychurch.plugin_token')) ?: null;
    }

    private static function stored(): ?string
    {
        $v = ((array) Settings::get(Settings::CORE, self::KEY, []))['value'] ?? null;
        try {
            return $v ? Crypt::decryptString($v) : null;
        } catch (Throwable) {
            return null;   // App-Schlüssel gewechselt: neu eingeben
        }
    }
}
