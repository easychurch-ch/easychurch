<?php

/*
 * Einstellungen der Instanz. Sie stehen in der .env (ein Ort für alle Zugangsdaten):
 *
 *   DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD   eigene Datenbank (config/database.php)
 *   EASYCHURCH_ADMIN_USER, EASYCHURCH_ADMIN_PASSWORD          eingebauter Administrator
 *   EASYCHURCH_SITE_NAME                                       Standardname (der Name der Gemeinde steht sonst unter Administration → Einstellungen)
 *   EASYCHURCH_UPDATE_REPO, EASYCHURCH_UPDATE_TOKEN            Update-Prüfung
 *   EASYCHURCH_RESET_ON_DEPLOY                                 nur Testumgebung
 *
 * Veraltet, aber weiter gelesen (Rückfallebene für ältere Installationen): easychurch.cnf mit [database] [site] [deploy] [update].
 * Ein Wert in der .env (oder echten Umgebung) hat immer Vorrang. Der Updater übernimmt die cnf bei Gelegenheit in die .env.
 * Der Name, den Benutzer sehen, kommt aus der Einstellung «Name der Gemeinde» – nie den Codenamen „easychurch“ im UI einbauen.
 */

$site = easychurch_cnf('easychurch.cnf', 'site');
$deploy = easychurch_cnf('easychurch.cnf', 'deploy');
$update = easychurch_cnf('easychurch.cnf', 'update');

return [
    // E-Mail-Testmodus: Ordner für die .eml-Dateien
    'mail_test_dir' => env('EASYCHURCH_MAIL_DIR', '/temp/easychurch/mail'),

    // Version der Software: Datei VERSION im Projektordner (wird mit jedem Release gesetzt, die Release-Action prüft sie gegen den Tag)
    'version' => env('APP_VERSION', is_file(dirname(__DIR__).'/VERSION') ? trim((string) file_get_contents(dirname(__DIR__).'/VERSION')) : '0.0.0-dev'),

    // Ordner, in den «Jetzt aktualisieren» den Updater legt (Standard: Projektordner; in Tests änderbar)
    'updater_dir' => null,

    // Reverse Proxy: IP-Adressen oder Netze (kommagetrennt), deren Angaben zu Besucher-Adresse und https gelten. Standard: derselbe Server
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1'))))),

    // Strict-Transport-Security in Sekunden (0 = aus). Gilt für alle Ports des Servernamens, darum bewusst einzuschalten
    'hsts' => (int) env('EASYCHURCH_HSTS', 0),

    // Pfad der .env (die App leert darin das Klartext-Passwort des Administrators nach dem ersten Login; in Tests änderbar)
    'env_file' => base_path('.env'),

    'site_name' => env('EASYCHURCH_SITE_NAME', $site['name'] ?? 'easychurch'),

    // Eingebauter Administrator: wird beim Setup angelegt, Passwort nur gehasht gespeichert.
    'admin_user' => env('EASYCHURCH_ADMIN_USER', $site['admin_user'] ?? 'root'),
    'admin_password' => env('EASYCHURCH_ADMIN_PASSWORD', $site['admin_password'] ?? null),

    // Beim Deployment Fachdaten leeren und aus kOOL neu migrieren (Konfiguration und Konten bleiben).
    'reset_on_deploy' => filter_var(env('EASYCHURCH_RESET_ON_DEPLOY', $deploy['reset_on_deploy'] ?? '0'), FILTER_VALIDATE_BOOL),

    // Update-Prüfung: GitHub-Repository «besitzer/name», für private Repos zusätzlich ein Token mit Leserecht auf Releases
    // Ohne Eintrag gilt das Standard-Repository (wie im Updater), damit die Prüfung auch auf Installationen ohne diese .env-Zeile funktioniert
    'update_repo' => (env('EASYCHURCH_UPDATE_REPO') ?: ($update['repo'] ?? '')) ?: 'easychurch-ch/easychurch',
    'update_token' => env('EASYCHURCH_UPDATE_TOKEN', $update['token'] ?? ''),

    // Plugins: Ordner (unter dem Webserver erreichbar, Standard <easychurch>/plugins → /easychurch/plugins/<id>/),
    // Adresse dieses Ordners. Token für private Plugin-Repositories: EASYCHURCH_PLUGIN_TOKEN, sonst der Token der Update-Prüfung
    'plugin_dir' => env('EASYCHURCH_PLUGIN_DIR') ?: base_path('plugins'),
    'plugin_url' => env('EASYCHURCH_PLUGIN_URL') ?: null,
    'github_api' => env('EASYCHURCH_GITHUB_API') ?: 'https://api.github.com',
    // Offizielle Plugins: Repositories dieses GitHub-Kontos mit dem Topic «easychurch-plugin», private nur mit Token (leer = keine Liste)
    'plugin_catalog' => env('EASYCHURCH_PLUGIN_CATALOG', 'easychurch-ch'),
    'plugin_token' => env('EASYCHURCH_PLUGIN_TOKEN') ?: env('EASYCHURCH_UPDATE_TOKEN', $update['token'] ?? ''),
];
