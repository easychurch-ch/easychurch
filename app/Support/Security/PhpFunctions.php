<?php

namespace App\Support\Security;

/**
 * Welche PHP-Funktionen easychurch braucht und welche man im Webserver ausschalten kann (disable_functions).
 * Grundlage: Suche in easychurch, Installer, Updater, allen Bibliotheken und den offiziellen Plugins; die ganze Testreihe läuft mit der
 * gesperrten Liste durch. Kommt eine Bibliothek oder ein Plugin dazu, hier nachführen.
 */
class PhpFunctions
{
    /** Zwingende Erweiterungen, wie im Installer. */
    public const EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'ctype', 'tokenizer', 'json', 'fileinfo', 'dom', 'curl', 'zip', 'iconv'];

    /** Dürfen im Webserver nicht gesperrt sein: Funktion => wofür. Manche Anleitungen im Internet sperren einige davon. */
    public const REQUIRED = [
        'curl_init' => 'Installer, Updater, Update-Prüfung, SSO',
        'curl_exec' => 'Installer, Updater, Update-Prüfung, SSO',
        'curl_multi_exec' => 'mehrere Abfragen gleichzeitig (Synology-Dienste)',
        'stream_socket_client' => 'E-Mail-Versand (SMTP), Drucker der Kontaktkarten',
        'parse_ini_file' => 'Installer, Updater, ältere Konfigurationsdateien',
        'putenv' => 'Installer, Updater, Laravel',
        'set_time_limit' => 'lange Schritte wie Import, Migration, Backup',
        'ini_set' => 'Installer, Updater, Laravel',
        'chmod' => 'Installer, Plugins (Schlüsseldatei schützen)',
        'disk_free_space' => 'Installer (freier Speicherplatz)',
    ];

    /** Nur für einzelne Zwecke nötig; stehen darum nicht in der Sperrliste: Funktion => wofür. */
    public const OPTIONAL = [
        'fsockopen' => 'Plugin Beamer (Steuerung der Projektoren)',
        'mail' => 'nur Kontaktkarten ohne easychurch; easychurch selbst verschickt über SMTP',
        'opcache_invalidate' => 'Updater und Plugins, damit neuer Code sofort gilt',
        'highlight_file' => 'nur die Fehlerseite bei APP_DEBUG=true',
    ];

    /** Braucht nur die geplante Aufgabe (Kommandozeile), nie der Webserver. */
    public const SCHEDULER = ['proc_open' => 'geplante Aufgabe: nächtliches Backup, Update-Prüfung, Sammelmails'];

    /** Können im Webserver gesperrt werden. */
    public const BLOCK = ['exec', 'shell_exec', 'system', 'passthru', 'popen', 'proc_open', 'pcntl_exec', 'pcntl_fork', 'dl', 'show_source', 'phpinfo',
        'symlink', 'link', 'chown', 'chgrp', 'pfsockopen', 'stream_socket_server', 'posix_kill', 'posix_setuid', 'posix_mkfifo'];

    /** Damit lassen sich Befehle auf dem Server ausführen: die wichtigsten der Liste. */
    public const COMMANDS = ['exec', 'shell_exec', 'system', 'passthru', 'popen', 'proc_open', 'pcntl_exec'];

    /** Zeile für das PHP-Profil bzw. die php.ini. */
    public static function line(): string
    {
        return implode(',', self::BLOCK);
    }

    /** @return list<string> Funktionen der Sperrliste, die hier noch laufen */
    public static function stillOpen(): array
    {
        return array_values(array_filter(self::BLOCK, 'function_exists'));
    }

    /** @return list<string> nötige Funktionen, die hier fehlen */
    public static function missing(): array
    {
        return array_values(array_filter(array_keys(self::REQUIRED), fn ($f) => ! function_exists($f)));
    }
}
