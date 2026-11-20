<?php

/*
 * Einstellungen der Instanz aus easychurch.cnf (Abschnitte [site] und [deploy]).
 * Der Name, den Benutzer sehen, kommt aus [site] name – nie den Codenamen „easychurch“ im UI einbauen.
 */

$site = easychurch_cnf('easychurch.cnf', 'site');
$deploy = easychurch_cnf('easychurch.cnf', 'deploy');

return [
    // Version der Software (im Container von der CI gesetzt, lokal „-dev“)
    'version' => env('APP_VERSION', '0.1.0-dev'),

    'site_name' => env('EASYCHURCH_SITE_NAME', $site['name'] ?? 'easychurch'),

    // Eingebauter Administrator: wird beim Setup angelegt, Passwort nur gehasht gespeichert.
    'admin_user' => env('EASYCHURCH_ADMIN_USER', $site['admin_user'] ?? 'admin'),
    'admin_password' => env('EASYCHURCH_ADMIN_PASSWORD', $site['admin_password'] ?? null),

    // Beim Deployment Fachdaten leeren und aus kOOL neu migrieren (Konfiguration und Konten bleiben).
    'reset_on_deploy' => filter_var(env('EASYCHURCH_RESET_ON_DEPLOY', $deploy['reset_on_deploy'] ?? '0'), FILTER_VALIDATE_BOOL),
];
