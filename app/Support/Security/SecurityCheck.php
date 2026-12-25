<?php

namespace App\Support\Security;

use App\Support\Audit;
use App\Support\Settings;
use App\Support\SynologyUsers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sicherheitsprüfung (Administration → System → Sicherheitsprüfung): startet die automatischen Prüfungen und merkt sich das Ergebnis.
 * Die Ergebnisse beschreiben Schwachstellen dieser Installation: nur mit dem Recht admin.system zeigen, nie ins Protokoll schreiben.
 */
class SecurityCheck
{
    /** Nach so vielen Tagen ist eine Prüfung veraltet */
    public const MAX_AGE = 90;

    /** Bereiche der automatischen Prüfung */
    public const AREAS = ['php' => 'PHP', 'app' => 'easychurch', 'database' => 'Datenbank', 'web' => 'Webseite', 'synology' => 'Synology'];

    public static function value(string $key, mixed $default = null): mixed
    {
        return Settings::get(Settings::CORE, $key, $default);
    }

    /** Ohne Werte im Protokoll speichern. */
    public static function store(string $key, mixed $value): void
    {
        DB::table('core_settings')->updateOrInsert(['namespace' => Settings::CORE, 'key' => $key],
            ['value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'updated_by' => auth()->id(), 'updated_at' => now(), 'created_at' => now()]);
        Settings::flush();
    }

    /** Wo läuft easychurch? Gespeicherte Auswahl, sonst geraten. */
    public static function hosting(): string
    {
        $v = (string) self::value('security_hosting', '');

        return isset(SecurityChecklist::HOSTING[$v]) ? $v : (SynologyUsers::available() || @is_file('/etc/synoinfo.conf') || str_starts_with(base_path(), '/volume') ? 'synology' : 'provider');
    }

    /** Alle Prüfungen ausser dem Blick von aussen. Einziger fremder Dienst ist Packagist (Bibliotheken). */
    public static function run(): void
    {
        $hosting = self::hosting();
        LibraryCheck::refresh();
        self::store('security_check', ['at' => now()->toDateTimeString(), 'hosting' => $hosting, 'areas' => array_filter([
            'php' => ServerChecks::php($hosting),
            'app' => ServerChecks::app(),
            'database' => ServerChecks::database(),
            'web' => WebChecks::run(),
            'synology' => $hosting === 'synology' ? SynologyChecks::run() : null,
        ])]);
        Audit::log('security_check', null, 'checked');
    }

    /** Blick von aussen über fremde Dienste. */
    public static function runExternal(): void
    {
        self::store('security_external', ['at' => now()->toDateTimeString(), 'host' => PortChecks::host(), 'findings' => PortChecks::run(self::hosting())]);
        Audit::log('security_check', 'extern', 'checked');
    }

    /** @return array{at: ?string, areas: array<string, list<array>>} */
    public static function state(): array
    {
        $s = (array) self::value('security_check', []);

        return ['at' => $s['at'] ?? null, 'areas' => array_map(Finding::sort(...), $s['areas'] ?? [])];
    }

    /** @return array{at: ?string, host: ?string, findings: list<array>} Ergebnisse zu einer früheren Adresse gelten nicht mehr */
    public static function external(): array
    {
        $s = (array) self::value('security_external', []);

        return ($s['host'] ?? null) === PortChecks::host() && $s ? $s : ['at' => null, 'host' => PortChecks::host(), 'findings' => []];
    }

    /** Alle Ergebnisse nach Schlüssel, die Bibliotheken aus der täglichen Abfrage. @return array<string, array> */
    public static function findings(): array
    {
        return collect(self::state()['areas'])->flatten(1)->push(LibraryCheck::finding())->concat(self::external()['findings'])->keyBy('key')->all();
    }

    /** @return array<string, list<array>> */
    public static function checklist(): array
    {
        return SecurityChecklist::for(self::hosting(), self::findings());
    }

    public static function outdated(?string $at): bool
    {
        return ! $at || Carbon::parse($at)->lt(now()->subDays(self::MAX_AGE));
    }

    /** Ampel rot: Anzahl Ergebnisse «Handeln». */
    public static function failures(): int
    {
        return count(array_filter(self::findings(), fn ($f) => $f['status'] === 'fail'));
    }

    /** Ampel orange: höchstens 1, damit offene Punkte die anderen Aufgaben am Zahnrad nicht übertönen. */
    public static function incomplete(): int
    {
        return self::outdated(self::state()['at']) || SecurityChecklist::open(self::checklist()) ? 1 : 0;
    }
}
