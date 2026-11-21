<?php

/*
 * easychurch – Konfiguration aus INI-Dateien im Projektordner.
 *
 *   easychurch.cnf  [database] [site] [deploy]  – eigene Datenbank, Name der Instanz, Deployment
 *   .kooldb.cnf     [client]                    – kOOL-Datenbank (nur lesen) für die Migration
 *
 * Die Dateien liegen nie im Repository (.gitignore) und nie im Webroot (public/).
 * Umgebungsvariablen haben Vorrang (z. B. im Container), die .cnf-Werte sind der Standard.
 */

if (! function_exists('easychurch_cnf')) {
    /**
     * Abschnitt einer .cnf-Datei als Array (leer, wenn Datei oder Abschnitt fehlen).
     *
     * @return array<string, string>
     */
    function easychurch_cnf(string $file, string $section): array
    {
        static $cache = [];
        $path = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.$file;
        if (! array_key_exists($path, $cache)) {
            // RAW: Passwörter dürfen Sonderzeichen wie % ! ; enthalten.
            $cache[$path] = is_file($path) ? (parse_ini_file($path, true, INI_SCANNER_RAW) ?: []) : [];
        }
        $values = $cache[$path][$section] ?? [];

        return array_map(fn ($v) => trim((string) $v, " \t\"'"), $values);
    }
}

if (! function_exists('site_name')) {
    /** Name der Instanz für das UI (Einstellung, sonst easychurch.cnf) – nie den Codenamen einbauen. */
    function site_name(): string
    {
        return \App\Support\Settings::congregationName();
    }
}

if (! function_exists('logo_info')) {
    /** Logo der Instanz: das hochgeladene (Systemadministration → Einstellungen) oder das Standard-Logo von easychurch. @return array{url: string, custom: bool} */
    function logo_info(): array
    {
        $f = (string) \App\Support\Settings::get(\App\Support\Settings::CORE, 'logo', '');
        if ($f !== '' && is_file(public_path('uploads/'.$f))) {
            return ['url' => asset('uploads/'.$f), 'custom' => true];
        }

        return ['url' => asset('img/easychurch-logo.webp'), 'custom' => false];
    }
}
