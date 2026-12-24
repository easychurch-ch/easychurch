<?php

namespace App\Support\Security;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Ruft die eigene Adresse (APP_URL) auf wie ein Browser ohne Anmeldung: Sind geheime Dateien abrufbar? Zertifikat, Umleitung, HSTS.
 * Erreicht der Server sich selbst nicht (z. B. Router ohne «NAT-Loopback»), ist das Ergebnis «nicht prüfbar».
 */
class WebChecks
{
    /** Datei => Text, an dem man sie erkennt */
    private const SECRET = ['.env' => 'APP_KEY=', '.kooldb.cnf' => 'password', 'composer.json' => 'laravel/framework'];

    /** @return list<array> */
    public static function run(): array
    {
        $url = rtrim((string) config('app.url'), '/');
        $home = self::get($url.'/login');
        if (! $home) {
            $cert = str_starts_with($url, 'https://') ? [self::certificate($url)] : [];

            return array_merge($cert, array_map(fn ($c) => Finding::make($c[0], $c[1], 'unknown', "Der Server erreicht seine eigene Adresse {$url} nicht", $c[2]), [
                ['web.files', 'Geheime Dateien gesperrt', "Im Browser {$url}/.env aufrufen: Es muss «Verboten» oder «Nicht gefunden» erscheinen."],
                ['web.redirect', 'HTTP leitet auf HTTPS um', 'Die Adresse im Browser mit http:// aufrufen: Sie muss auf https:// wechseln.'],
                ['web.hsts', 'Browser bleibt bei HTTPS (HSTS)', 'In der .env bei EASYCHURCH_HSTS oder in den Einstellungen des Webservers nachsehen.'],
            ]));
        }
        $out = [self::files($url)];
        if (str_starts_with($url, 'https://')) {
            $hsts = $home->header('Strict-Transport-Security') !== '';
            $out[] = self::certificate($url);
            $out[] = self::redirect($url);
            $out[] = Finding::make('web.hsts', 'Browser bleibt bei HTTPS (HSTS)', $hsts ? 'ok' : 'warn', $hsts ? 'eingeschaltet' : 'nicht eingeschaltet', 'In der .env «EASYCHURCH_HSTS=15552000» setzen, sobald alles über HTTPS läuft. Gilt für alle Ports dieses Namens, bei gleicher Adresse also auch für DSM.');
        }

        return $out;
    }

    private static function get(string $url): ?Response
    {
        try {
            return Http::timeout(6)->connectTimeout(4)->withoutRedirecting()->get($url);
        } catch (Throwable) {
            return null;
        }
    }

    private static function files(string $url): array
    {
        $open = [];
        $unsure = false;
        $probe = 'storage/app/pruefung-'.Str::lower(Str::random(16)).'.txt';
        $token = Str::random(32);
        $written = @file_put_contents(base_path($probe), $token) !== false;   // liegt neben den Backups: Ist sie abrufbar, sind es die Backups auch
        try {
            foreach (self::SECRET + ($written ? [$probe => $token] : []) as $file => $mark) {
                $r = self::get($url.'/'.$file);
                $unsure = $unsure || ! $r;
                if ($r && $r->ok() && str_contains($r->body(), $mark)) {
                    $open[] = $file === $probe ? 'storage/ mit den Backups' : $file;
                }
            }
        } finally {
            if ($written) {
                @unlink(base_path($probe));
            }
        }
        if ($open) {
            return Finding::make('web.files', 'Geheime Dateien gesperrt', 'fail', 'Ohne Anmeldung abrufbar: '.implode(', ', $open),
                'Sofort handeln: Apache statt Nginx verwenden oder den Webordner auf «public» stellen. Danach alle Passwörter aus der .env wechseln.');
        }

        return Finding::make('web.files', 'Geheime Dateien gesperrt', $unsure || ! $written ? 'unknown' : 'ok', $unsure || ! $written ? 'nicht alle Dateien liessen sich prüfen' : '.env, Backups und Programmcode sind nicht abrufbar',
            "Im Browser {$url}/.env aufrufen: Es muss «Verboten» oder «Nicht gefunden» erscheinen.");
    }

    private static function redirect(string $url): array
    {
        $label = 'HTTP leitet auf HTTPS um';
        if (parse_url($url, PHP_URL_PORT)) {
            return Finding::make('web.redirect', $label, 'unknown', 'easychurch läuft auf einem eigenen Port', 'Die Adresse im Browser mit http:// aufrufen.');
        }
        $r = self::get('http://'.substr($url, 8).'/login');
        if (! $r) {
            return Finding::make('web.redirect', $label, 'info', 'Über http:// antwortet nichts', 'Das ist sicher. Wer die Adresse ohne https:// eintippt, sieht aber eventuell eine Fehlermeldung.');
        }
        $ok = $r->redirect() && str_starts_with($r->header('Location'), 'https://');

        return Finding::make('web.redirect', $label, $ok ? 'ok' : 'fail', $ok ? 'ja' : 'Die Seite antwortet auch unverschlüsselt', 'Im Webserver HTTP auf HTTPS umleiten.');
    }

    private static function certificate(string $url): array
    {
        $label = 'Zertifikat';
        $p = parse_url($url);
        $connect = function (bool $verify) use ($p) {
            $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => $verify, 'verify_peer_name' => $verify, 'peer_name' => $p['host'], 'SNI_enabled' => true]]);
            $s = @stream_socket_client('ssl://'.$p['host'].':'.($p['port'] ?? 443), $no, $err, 5, STREAM_CLIENT_CONNECT, $ctx);
            if (! $s) {
                return null;
            }
            $cert = stream_context_get_params($s)['options']['ssl']['peer_certificate'] ?? null;
            fclose($s);

            return $cert ? openssl_x509_parse($cert) : null;
        };
        $valid = $connect(true);
        $cert = $valid ?: $connect(false);
        if (! $cert) {
            return Finding::make('web.certificate', $label, 'unknown', 'Der Server erreicht seine eigene Adresse nicht', 'Im Browser auf das Schloss neben der Adresse klicken.');
        }
        $days = (int) floor(($cert['validTo_time_t'] - time()) / 86400);
        $until = date('d.m.Y', $cert['validTo_time_t']);
        if ($days < 0) {
            return Finding::make('web.certificate', $label, 'fail', "abgelaufen am {$until}", 'Zertifikat erneuern.');
        }
        if (! $valid) {
            return Finding::make('web.certificate', $label, 'fail', 'Browser vertrauen diesem Zertifikat nicht (falscher Name oder selbst erstellt)', 'Ein Zertifikat für genau diese Adresse einrichten, zum Beispiel von Let’s Encrypt.');
        }

        return Finding::make('web.certificate', $label, $days < 14 ? 'warn' : 'ok', "gültig bis {$until}", 'Die automatische Erneuerung scheint nicht zu laufen. Zertifikat erneuern.');
    }
}
