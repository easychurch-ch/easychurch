<?php

namespace App\Support;

use App\Support\Plugins\Plugins;
use Cron\CronExpression;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Geplante Aufgaben: alles, was easychurch periodisch im Hintergrund erledigt (Administration → System → Geplante Aufgaben).
 * Der Anstoss kommt von aussen, über die geheime Adresse (/api/cron/…) oder mit «php artisan schedule:run»; beides ruft tick() auf.
 * Fällig ist eine Aufgabe, sobald ihr Zeitpunkt vorbei ist: Kommt der Anstoss seltener oder später, wird sie nachgeholt.
 * Kommen zwei Anstösse gleichzeitig, führt nur einer die Aufgabe aus (claim). Neue Aufgabe: in TASKS eine Zeile ergänzen.
 */
class ScheduledTasks
{
    /** Schlüssel => Befehl, Zeitplan (Cron), Zeitplan in Worten, Titel, was sie macht, höchstens so viele Minuten. Häufige zuerst. */
    public const TASKS = [
        'messages' => ['easychurch:notify-messages', '* * * * *', 'jede Minute', 'E-Mails zu neuen Nachrichten',
            'Schickt eine Sammelmail an alle mit ungelesenen privaten Nachrichten. Wie lange easychurch dafür sammelt (normal 1 Stunde), stellt jede Person im Profil ein.', 15],
        'backup' => ['easychurch:backup nightly', '30 2 * * *', 'täglich um 02:30', 'Backup der Datenbank',
            'Sichert die Datenbank auf dem Server und behält die letzten 14 nächtlichen Backups.', 60],
        'audit' => ['audit:prune', '0 3 * * *', 'täglich um 03:00', 'Protokoll aufräumen',
            'Löscht Einträge im Protokoll, die älter sind als die eingestellte Aufbewahrung.', 30],
        'update' => ['easychurch:update-check', '0 4 * * *', 'täglich um 04:00', 'Neue Version suchen',
            'Sieht auf GitHub nach, ob es eine neuere Version von easychurch gibt. Installiert wird nichts.', 15],
        'plugins' => ['easychurch:plugin-check', '10 4 * * *', 'täglich um 04:10', 'Neue Plugin-Versionen suchen',
            'Liest die offiziellen Plugins und sieht nach, ob es für die installierten eine neuere Version gibt.', 30],
        'synology' => ['easychurch:synology-users', '20 4 * * *', 'täglich um 04:20', 'Synology-Benutzer einlesen',
            'Liest die Benutzer der Synology mit ihrem letzten Login ein. Ohne DSM-Konto passiert nichts.', 120],
        'libraries' => ['easychurch:library-check', '30 4 * * *', 'täglich um 04:30', 'Sicherheitslücken suchen',
            'Vergleicht die Bibliotheken von easychurch und den Plugins mit den bekannten Sicherheitslücken.', 15],
    ];

    public const SOURCES = ['url' => 'Adresse (URL)', 'cli' => 'Befehl auf dem Server', 'manual' => 'von Hand'];

    /** Kommt der Anstoss seltener als alle … Minuten, gilt er als zu selten; bleibt er so lange aus, als ausgefallen. */
    public const RARE_MINUTES = 15;

    public const LOST_MINUTES = 60;

    /** Tabellen da? Direkt nach einem Update fehlt vielleicht noch die Datenbank-Anpassung. */
    public static function ready(): bool
    {
        try {
            return Schema::hasTable('core_scheduled_tasks') && Schema::hasTable('core_schedule_triggers');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Ein Anstoss von aussen: Zeitpunkt festhalten und alles Fällige ausführen.
     *
     * @return array<string, bool> ausgeführte Aufgaben => erfolgreich
     */
    public static function tick(string $source): array
    {
        if (! self::ready()) {
            return [];
        }
        self::recordTrigger($source);
        foreach (self::TASKS as $key => $t) {
            DB::table('core_scheduled_tasks')->insertOrIgnore(['key' => $key, 'next_at' => self::next($t[1])]);
        }
        $done = [];
        foreach (array_keys(self::TASKS) as $key) {
            if (self::claim($key, $source)) {
                $done[$key] = self::execute($key);
            }
        }

        return $done;
    }

    /** «Jetzt ausführen». Der Zeitplan bleibt. @return bool|null erfolgreich, oder null: läuft gerade */
    public static function runNow(string $key): ?bool
    {
        DB::table('core_scheduled_tasks')->insertOrIgnore(['key' => $key, 'next_at' => self::next(self::TASKS[$key][1])]);

        return self::claim($key, 'manual') ? self::execute($key) : null;
    }

    /** Aufgabe für diesen Lauf reservieren, in einem einzigen UPDATE: So führt sie auch bei gleichzeitigen Anstössen nur einer aus. */
    private static function claim(string $key, string $source): bool
    {
        [, $cron, , , , $minutes] = self::TASKS[$key];
        $q = DB::table('core_scheduled_tasks')->where('key', $key)->where(fn ($w) => $w->whereNull('locked_until')->orWhere('locked_until', '<=', now()));
        $set = ['started_at' => now(), 'finished_at' => null, 'locked_until' => now()->addMinutes($minutes), 'status' => 'running', 'source' => $source, 'message' => null];
        if ($source !== 'manual') {
            $q->where('next_at', '<=', now());
            $set['next_at'] = self::next($cron);
        }

        return $q->update($set) === 1;
    }

    private static function execute(string $key): bool
    {
        [$command, , , , , $minutes] = self::TASKS[$key];
        if (PHP_SAPI !== 'cli') {
            @set_time_limit($minutes * 60);
            ignore_user_abort(true);
        }
        try {
            $ok = Artisan::call($command) === 0;
            $message = Str::limit(implode(' · ', array_filter(array_map('trim', explode("\n", Artisan::output())))), 490);
        } catch (Throwable $e) {
            report($e);
            $ok = false;
            $message = 'Unerwarteter Fehler. Einzelheiten stehen auf dem Server in storage/logs.';   // Meldungen können Daten enthalten
        }
        DB::table('core_scheduled_tasks')->where('key', $key)->update(['finished_at' => now(), 'locked_until' => null, 'status' => $ok ? 'ok' : 'failed', 'message' => $message ?: null]
            + ($ok ? ['last_ok_at' => now()] : []));

        return $ok;
    }

    private static function next(string $cron): Carbon
    {
        return Carbon::instance((new CronExpression($cron))->getNextRunDate(now(), 0, false, config('app.timezone')));
    }

    private static function recordTrigger(string $source): void
    {
        $last = DB::table('core_schedule_triggers')->where('source', $source)->value('last_at');
        if ($last === null) {
            DB::table('core_schedule_triggers')->insertOrIgnore(['source' => $source, 'last_at' => now()]);
        } elseif (Carbon::parse($last)->lte(now()->subSeconds(30))) {   // zweimal kurz nacheinander (Test im Browser) sagt nichts über den Abstand
            DB::table('core_schedule_triggers')->where('source', $source)->update(['previous_at' => $last, 'last_at' => now()]);
        }
    }

    /**
     * Kommt der Anstoss? never = noch nie, lost = ausgeblieben, rare = zu selten, ok.
     *
     * @return array{state: string, last: ?Carbon, minutes: ?int, sources: list<array{source: string, last: Carbon, minutes: ?int}>}
     */
    public static function trigger(): array
    {
        $sources = self::ready() ? DB::table('core_schedule_triggers')->orderByDesc('last_at')->get()->map(function ($r) {
            $last = Carbon::parse($r->last_at);

            return ['source' => $r->source, 'last' => $last, 'minutes' => $r->previous_at ? max(1, (int) round(Carbon::parse($r->previous_at)->diffInSeconds($last) / 60)) : null];
        })->all() : [];
        $live = array_filter($sources, fn ($s) => $s['last']->gt(now()->subMinutes(self::LOST_MINUTES)));
        $minutes = array_filter(array_column($live, 'minutes'));
        $best = $minutes ? min($minutes) : null;

        return ['state' => ! $sources ? 'never' : (! $live ? 'lost' : ($best > self::RARE_MINUTES ? 'rare' : 'ok')), 'last' => $sources[0]['last'] ?? null, 'minutes' => $best, 'sources' => $sources];
    }

    /** @return list<array<string, mixed>> alle Aufgaben mit letztem Lauf; state: ok, failed, running, aborted, waiting */
    public static function all(): array
    {
        $rows = self::ready() ? DB::table('core_scheduled_tasks')->get()->keyBy('key') : collect();
        $at = fn (?string $v) => $v ? Carbon::parse($v) : null;
        $out = [];
        foreach (self::TASKS as $key => [$command, $cron, $rhythm, $title, $text]) {
            $r = $rows->get($key);
            $state = $r->status ?? 'waiting';
            if ($state === 'running' && Carbon::parse($r->locked_until)->isPast()) {
                $state = 'aborted';
            }
            $out[] = ['key' => $key, 'command' => $command, 'rhythm' => $rhythm, 'title' => $title, 'text' => $text, 'state' => $state, 'source' => $r->source ?? null, 'message' => $r->message ?? null,
                'started' => $at($r->started_at ?? null), 'finished' => $at($r->finished_at ?? null), 'last_ok' => $at($r->last_ok_at ?? null), 'next' => $at($r->next_at ?? null) ?? self::next($cron)];
        }

        return $out;
    }

    /** Für die Ampel: zuletzt fehlgeschlagene oder abgebrochene Aufgaben. */
    public static function failures(): int
    {
        return count(array_filter(self::all(), fn ($t) => in_array($t['state'], ['failed', 'aborted'], true)));
    }

    /** Geheime Adresse für den Anstoss von aussen. Wer sie kennt, kann nur Fälliges auslösen und sieht keine Daten. */
    public static function url(): string
    {
        return route('api.cron', ['token' => self::token() ?? self::newToken()]);
    }

    public static function validToken(string $token): bool
    {
        $known = self::token();

        return $known !== null && hash_equals($known, $token);
    }

    public static function newToken(): string
    {
        $token = Str::random(40);
        Settings::set(Settings::CORE, 'cron_token', Crypt::encryptString($token), null, true);

        return $token;
    }

    private static function token(): ?string
    {
        $v = Settings::get(Settings::CORE, 'cron_token');
        try {
            return is_string($v) && $v !== '' ? Crypt::decryptString($v) : null;
        } catch (DecryptException) {
            return null;   // APP_KEY geändert
        }
    }

    /** Plugins mit eigenem Lauf (cron….php im Plugin-Ordner): easychurch stösst sie nicht an und kann sie nicht überwachen. @return list<array{name: string, file: string}> */
    public static function pluginJobs(): array
    {
        $out = [];
        foreach (Plugins::active() as $p) {
            foreach (glob(Plugins::dir($p->id).'/cron*.php') ?: [] as $file) {
                $out[] = ['name' => $p->name, 'file' => $file];
            }
        }

        return $out;
    }
}
