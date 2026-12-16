<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-Mail-Versand (SMTP) aus der Administration. Ist hier ein Server eingetragen, gilt er vor den MAIL_-Werten der .env.
 * Das Passwort liegt verschlüsselt in core_settings (Namensraum «mail») und wird nie angezeigt.
 */
class MailSettings
{
    public const NS = 'mail';

    /** @return array{host: string, port: int, encryption: string, username: string, from_address: string, from_name: string, has_password: bool, test_mode: bool, test_address: string} */
    public static function form(): array
    {
        return [
            'host' => (string) Settings::get(self::NS, 'host', ''),
            'port' => (int) Settings::get(self::NS, 'port', 587),
            'encryption' => (string) Settings::get(self::NS, 'encryption', 'tls'),
            'username' => (string) Settings::get(self::NS, 'username', ''),
            'from_address' => (string) Settings::get(self::NS, 'from_address', ''),
            'from_name' => (string) Settings::get(self::NS, 'from_name', ''),
            'has_password' => self::password() !== null,
            'test_mode' => MailTestMode::active(),
            'test_address' => MailTestMode::address(),
        ];
    }

    /** Ist ein Versand eingerichtet? Der Treiber «log» schreibt Mails nur in die Protokolldatei. */
    public static function configured(): bool
    {
        return config('mail.default') !== 'log';
    }

    /** Eingetragenen Server für diesen Aufruf übernehmen (beim Start der Anwendung). Ohne Eintrag bleibt die .env gültig. */
    public static function apply(): void
    {
        $f = self::form();
        if ($f['host'] === '') {
            return;
        }
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.scheme' => $f['encryption'] === 'ssl' ? 'smtps' : 'smtp',   // smtp: STARTTLS, wenn der Server es anbietet
            'mail.mailers.smtp.host' => $f['host'],
            'mail.mailers.smtp.port' => $f['port'],
            'mail.mailers.smtp.username' => $f['username'] ?: null,
            'mail.mailers.smtp.password' => self::password(),
            'mail.from.address' => $f['from_address'],
            'mail.from.name' => $f['from_name'] ?: Settings::congregationName(),
        ]);
        Mail::purge('smtp');
    }

    /** @param array{host: ?string, port?: mixed, encryption?: ?string, username?: ?string, password?: ?string, from_address?: ?string, from_name?: ?string, test_mode?: mixed, test_address?: ?string} $d */
    public static function save(array $d): void
    {
        foreach (['host', 'encryption', 'username', 'from_address', 'from_name'] as $k) {
            Settings::set(self::NS, $k, trim((string) ($d[$k] ?? '')));
        }
        Settings::set(self::NS, 'port', (int) ($d['port'] ?? 587));
        Settings::set(self::NS, 'test_mode', (bool) ($d['test_mode'] ?? false));
        Settings::set(self::NS, 'test_address', trim((string) ($d['test_address'] ?? '')));
        // Leeres Feld = gespeichertes Passwort behalten; ohne Server oder Benutzer wird es entfernt.
        if (trim((string) ($d['host'] ?? '')) === '' || trim((string) ($d['username'] ?? '')) === '') {
            Settings::set(self::NS, 'password', '', sensitive: true);
        } elseif (($d['password'] ?? '') !== '' && $d['password'] !== null) {
            Settings::set(self::NS, 'password', Crypt::encryptString($d['password']), sensitive: true);
        }
    }

    private static function password(): ?string
    {
        $v = (string) Settings::get(self::NS, 'password', '');
        if ($v === '') {
            return null;
        }
        try {
            return Crypt::decryptString($v);
        } catch (Throwable) {
            return null;   // App-Schlüssel gewechselt: neu eingeben
        }
    }
}
