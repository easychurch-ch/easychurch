<?php

namespace App\Support;

use App\Support\Plugins\PluginException;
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
 * Dazu kommen die Aufgaben der aktiven Plugins (Manifest «tasks»), Schlüssel «plugin.<id>.<aufgabe>»; easychurch ruft sie wie einen Hook auf.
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

    /** Aufgaben eines Plugins dürfen höchstens so lange dauern. */
    public const PLUGIN_MAX_MINUTES = 30;

    /** «Nur pünktlich»: Kommt der Anstoss mehr als … Minuten zu spät, fällt der Lauf aus (z. B. nachts Projektoren ausschalten). */
    public const ON_TIME_MINUTES = 30;

    /** @return array<string, array{command: ?string, cron: string, rhythm: string, title: string, text: string, minutes: int, on_time_only: bool, plugin: ?object, task: ?array<string, mixed>}> */
    public static function tasks(): array
    {
        $out = [];
        foreach (self::TASKS as $key => [$command, $cron, $rhythm, $title, $text, $minutes]) {
            $out[$key] = ['command' => $command, 'cron' => $cron, 'rhythm' => $rhythm, 'title' => $title, 'text' => $text, 'minutes' => $minutes, 'on_time_only' => false, 'plugin' => null, 'task' => null];
        }
        foreach (Plugins::active() as $p) {
            foreach ((array) ($p->manifest['tasks'] ?? []) as $t) {
                $out["plugin.{$p->id}.{$t['key']}"] = ['command' => null, 'cron' => $t['schedule'], 'rhythm' => self::rhythm($t['schedule']), 'title' => $t['title'], 'text' => $t['description'],
                    'minutes' => $t['minutes'], 'on_time_only' => $t['on_time_only'], 'plugin' => $p, 'task' => $t];
            }
        }

        return $out;
    }

    /** Zeitplan in Worten; Ungewohntes bleibt in Cron-Schreibweise. */
    public static function rhythm(string $cron): string
    {
        $time = fn (array $m) => sprintf('%02d:%02d', $m[2], $m[1]);
        $days = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];

        return match (1) {
            preg_match('/^\* \* \* \* \*$/', $cron) => 'jede Minute',
            preg_match('#^\*/(\d+) \* \* \* \*$#', $cron, $m) => "alle {$m[1]} Minuten",
            preg_match('/^(\d+) \* \* \* \*$/', $cron) => 'jede Stunde',
            preg_match('/^(\d+) (\d+) \* \* \*$/', $cron, $m) => 'täglich um '.$time($m),
            preg_match('/^(\d+) (\d+) \* \* ([0-7])$/', $cron, $m) => "jeden {$days[(int) $m[3]]} um ".$time($m),
            default => "Zeitplan {$cron}",
        };
    }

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
        $tasks = self::tasks();
        foreach ($tasks as $key => $t) {
            DB::table('core_scheduled_tasks')->insertOrIgnore(['key' => $key, 'next_at' => self::next($t['cron'])]);
            if ($t['on_time_only']) {
                DB::table('core_scheduled_tasks')->where('key', $key)->where('next_at', '<', now()->subMinutes(self::ON_TIME_MINUTES))->update(['next_at' => self::next($t['cron'])]);
            }
        }
        $done = [];
        foreach ($tasks as $key => $t) {
            if (self::claim($key, $t, $source)) {
                $done[$key] = self::execute($key, $t);
            }
        }

        return $done;
    }

    /** «Jetzt ausführen». Der Zeitplan bleibt. @return bool|null erfolgreich, oder null: läuft gerade */
    public static function runNow(string $key): ?bool
    {
        $t = self::tasks()[$key];
        DB::table('core_scheduled_tasks')->insertOrIgnore(['key' => $key, 'next_at' => self::next($t['cron'])]);

        return self::claim($key, $t, 'manual') ? self::execute($key, $t) : null;
    }

    /** Aufgabe für diesen Lauf reservieren, in einem einzigen UPDATE: So führt sie auch bei gleichzeitigen Anstössen nur einer aus. */
    private static function claim(string $key, array $t, string $source): bool
    {
        $q = DB::table('core_scheduled_tasks')->where('key', $key)->where(fn ($w) => $w->whereNull('locked_until')->orWhere('locked_until', '<=', now()));
        $set = ['started_at' => now(), 'finished_at' => null, 'locked_until' => now()->addMinutes($t['minutes']), 'status' => 'running', 'source' => $source, 'message' => null];
        if ($source !== 'manual') {
            $q->where('next_at', '<=', now());
            $set['next_at'] = self::next($t['cron']);
        }

        return $q->update($set) === 1;
    }

    private static function execute(string $key, array $t): bool
    {
        if (PHP_SAPI !== 'cli') {
            @set_time_limit($t['minutes'] * 60);
            ignore_user_abort(true);
        }
        try {
            if ($t['plugin']) {
                $output = Plugins::runTask($t['plugin'], $t['task']);
                $ok = true;
            } else {
                $ok = Artisan::call($t['command']) === 0;
                $output = Artisan::output();
            }
            $message = self::message($output);
        } catch (PluginException $e) {
            $ok = false;
            $message = self::message($e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $ok = false;
            $message = 'Unerwarteter Fehler. Einzelheiten stehen auf dem Server in storage/logs.';   // Meldungen können Daten enthalten
        }
        DB::table('core_scheduled_tasks')->where('key', $key)->update(['finished_at' => now(), 'locked_until' => null, 'status' => $ok ? 'ok' : 'failed', 'message' => $message ?: null]
            + ($ok ? ['last_ok_at' => now()] : []));

        return $ok;
    }

    private static function message(string $output): string
    {
        return Str::limit(implode(' · ', array_filter(array_map('trim', explode("\n", $output)))), 490);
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

    /** @return list<array<string, mixed>> alle Aufgaben mit letztem Lauf; state: ok, failed, running, aborted, waiting; light: Ampel der Karte (siehe light()) */
    public static function all(): array
    {
        $rows = self::ready() ? DB::table('core_scheduled_tasks')->get()->keyBy('key') : collect();
        $at = fn (?string $v) => $v ? Carbon::parse($v) : null;
        $trigger = self::trigger();
        $out = [];
        foreach (self::tasks() as $key => $t) {
            $r = $rows->get($key);
            $state = $r->status ?? 'waiting';
            if ($state === 'running' && Carbon::parse($r->locked_until)->isPast()) {
                $state = 'aborted';
            }
            $next = $at($r->next_at ?? null);
            $out[] = ['key' => $key, 'light' => self::light($state, $t['cron'], $next, $trigger), 'plugin' => $t['plugin']?->name, 'rhythm' => $t['rhythm'], 'title' => $t['title'], 'text' => $t['text'], 'on_time_only' => $t['on_time_only'], 'state' => $state, 'source' => $r->source ?? null, 'message' => $r->message ?? null,
                'started' => $at($r->started_at ?? null), 'finished' => $at($r->finished_at ?? null), 'last_ok' => $at($r->last_ok_at ?? null), 'next' => $next ?? self::next($t['cron'])];
        }

        return $out;
    }

    /**
     * Ampel einer Aufgabe. Rot: failed, aborted, stopped (kein Anstoss), overdue (Anstoss kommt, die Aufgabe läuft trotzdem nicht);
     * orange: rare (Anstoss seltener als der Zeitplan); grün: ok; ohne Farbe: running, waiting (eingeplant, erster Lauf steht bevor).
     *
     * @param  array{state: string, minutes: ?int}  $trigger
     */
    private static function light(string $state, string $cron, ?Carbon $next, array $trigger): string
    {
        return match (true) {
            in_array($state, ['running', 'failed', 'aborted'], true) => $state,
            in_array($trigger['state'], ['never', 'lost'], true) => 'stopped',
            $next !== null && $next->lt(now()->subMinutes(self::LOST_MINUTES)) => 'overdue',
            $trigger['state'] === 'rare' && self::interval($cron) < $trigger['minutes'] => 'rare',
            default => $state,
        };
    }

    /** Minuten zwischen zwei Läufen laut Zeitplan. */
    private static function interval(string $cron): int
    {
        [$a, $b] = (new CronExpression($cron))->getMultipleRunDates(2, now(), false, false, config('app.timezone'));

        return (int) (($b->getTimestamp() - $a->getTimestamp()) / 60);
    }

    /** Für die Ampel am Zahnrad: fehlgeschlagene, abgebrochene und überfällige Aufgaben. Fehlt der Anstoss, ist das ein eigener Eintrag. */
    public static function failures(): int
    {
        return count(array_filter(self::all(), fn ($t) => in_array($t['light'], ['failed', 'aborted', 'overdue'], true)));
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

    /** Plugins, die einen eigenen Lauf haben (cron….php), ihn aber nicht im Manifest anmelden: easychurch kann ihn nicht überwachen. @return list<array{name: string, file: string}> */
    public static function unmanaged(): array
    {
        $out = [];
        foreach (Plugins::active() as $p) {
            foreach (empty($p->manifest['tasks']) ? (glob(Plugins::dir($p->id).'/cron*.php') ?: []) : [] as $file) {
                $out[] = ['name' => $p->name, 'file' => $file];
            }
        }

        return $out;
    }

    /** Plugin entfernt: Zeitplan seiner Aufgaben vergessen. */
    public static function forgetPlugin(string $id): void
    {
        if (self::ready()) {
            DB::table('core_scheduled_tasks')->where('key', 'like', "plugin.{$id}.%")->delete();
        }
    }
}
