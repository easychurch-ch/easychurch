<?php

/*
 * Einstellungen der Instanz aus easychurch.cnf (Abschnitte [site] und [deploy]).
 * Der Name, den Benutzer sehen, kommt aus [site] name – nie den Codenamen „easychurch“ im UI einbauen.
 */

$site = easychurch_cnf('easychurch.cnf', 'site');
$deploy = easychurch_cnf('easychurch.cnf', 'deploy');
$update = easychurch_cnf('easychurch.cnf', 'update');

return [
    // Version der Software: Datei VERSION im Projektordner (wird mit jedem Release gesetzt, die Release-Action prüft sie gegen den Tag)
    'version' => env('APP_VERSION', is_file(dirname(__DIR__).'/VERSION') ? trim((string) file_get_contents(dirname(__DIR__).'/VERSION')) : '0.0.0-dev'),

    'site_name' => env('EASYCHURCH_SITE_NAME', $site['name'] ?? 'easychurch'),

    // Eingebauter Administrator: wird beim Setup angelegt, Passwort nur gehasht gespeichert.
    'admin_user' => env('EASYCHURCH_ADMIN_USER', $site['admin_user'] ?? 'root'),
    'admin_password' => env('EASYCHURCH_ADMIN_PASSWORD', $site['admin_password'] ?? null),

    // Beim Deployment Fachdaten leeren und aus kOOL neu migrieren (Konfiguration und Konten bleiben).
    'reset_on_deploy' => filter_var(env('EASYCHURCH_RESET_ON_DEPLOY', $deploy['reset_on_deploy'] ?? '0'), FILTER_VALIDATE_BOOL),

    // Update-Prüfung: GitHub-Repository «besitzer/name», für private Repos zusätzlich ein Token mit Leserecht auf Releases ([update] in easychurch.cnf)
    'update_repo' => env('EASYCHURCH_UPDATE_REPO', $update['repo'] ?? ''),
    'update_token' => env('EASYCHURCH_UPDATE_TOKEN', $update['token'] ?? ''),
];
