<?php

namespace App\Modules\Kool;

use App\Modules\Keys\Keys;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * kOOL → easychurch, Modul Personen: liest ko_familie und ko_leute direkt aus der kOOL-Datenbank
 * (Verbindung „kool“, .kooldb.cnf, nur lesen) und schreibt Haushalte, Personen, Adressen, Kontakte, Beziehungen.
 *
 * Zuordnung wie im kOOL-Export von myChurchPortal (ADR-0008). Jede kOOL-ID wird in core_external_ids
 * festgehalten: Ein zweiter Lauf aktualisiert statt doppelt anzulegen.
 */
class KoolPeopleMigration
{
    public const SOURCE = 'kool';

    /** Tabelle → Entität (gleiche Namen wie Importziele und Zusatzfelder, z. B. people.person). */
    public const ENTITY = [
        'people_households' => 'people.household',
        'people_persons' => 'people.person',
        'people_addresses' => 'people.address',
        'people_contacts' => 'people.contact',
        'people_relationships' => 'people.relationship',
    ];

    private const MISSING = '–';

    private const GENDER = ['m' => 'male', 'w' => 'female', 'f' => 'female'];

    private const MARITAL = ['married' => 'married', 'single' => 'single', 'divorced' => 'divorced', 'widowed' => 'widowed', 'separated' => 'separated'];

    private const ROLE = ['husband' => 'partner', 'wife' => 'partner', 'child' => 'child'];

    private const EXPORT = ['standard' => 'default', 'ja' => 'yes', 'nein' => 'no'];

    public const LOG_FILE = 'logs/kool-migration.log';

    private const MAILING = ['email' => 'email', 'briefpost' => 'letter', 'whatsapp' => 'whatsapp', 'sms' => 'sms'];

    private const COUNTRY = [
        'schweiz' => 'CH', 'suisse' => 'CH', 'switzerland' => 'CH', 'ch' => 'CH', 'deutschland' => 'DE', 'germany' => 'DE', 'de' => 'DE',
        'österreich' => 'AT', 'oesterreich' => 'AT', 'austria' => 'AT', 'at' => 'AT', 'frankreich' => 'FR', 'france' => 'FR',
        'italien' => 'IT', 'italy' => 'IT', 'liechtenstein' => 'LI', 'niederlande' => 'NL', 'spanien' => 'ES', 'portugal' => 'PT',
        'bulgarien' => 'BG', 'rumänien' => 'RO', 'polen' => 'PL', 'ungarn' => 'HU', 'tschechien' => 'CZ', 'grossbritannien' => 'GB',
        'england' => 'GB', 'usa' => 'US',
    ];

    /** @var array<string, array{created: int, updated: int}> */
    private array $stats = [];

    private int $warnings = 0;

    /** @var array<string, string> Cache kOOL-ID → lokale ID je Entität */
    private array $ids = [];

    public function __construct(private ?ConnectionInterface $kool = null)
    {
        $this->kool ??= DB::connection('kool');
    }

    /** @return array<string, array{created: int, updated: int}> */
    public function run(): array
    {
        $familie = array_map(fn ($r) => (array) $r, $this->kool->table('ko_familie')->get()->all());
        $leute = array_map(fn ($r) => (array) $r, $this->kool->table('ko_leute')->get()->all());

        $famIds = [];
        foreach ($familie as $f) {
            if (($id = self::clean($f['famid'])) !== '') {
                $famIds[$id] = true;
            }
        }

        $this->households($familie, $leute);
        $this->people($leute, $famIds);
        $this->contacts($leute);
        $this->relationships($leute);
        $this->keys($leute);
        if ($this->warnings > 0) {
            $this->stats['log_warnings'] = ['created' => $this->warnings, 'updated' => 0];
        }

        return $this->stats;
    }

    /** @param list<array<string, mixed>> $familie @param list<array<string, mixed>> $leute */
    private function households(array $familie, array $leute): void
    {
        $byFam = [];
        foreach ($leute as $p) {
            $byFam[self::clean($p['famid'])][] = self::clean($p['nachname']);
        }
        foreach ($familie as $f) {
            $famid = self::clean($f['famid']);
            if ($famid === '') {
                continue;
            }
            // Name: famlastname, sonst häufigster Nachname der Mitglieder
            $counts = array_count_values(array_filter($byFam[$famid] ?? []));
            arsort($counts);
            $lastName = self::clean($f['famlastname']) ?: self::clean($f['nachname']) ?: (string) (array_key_first($counts) ?? '');
            $anrede = self::clean($f['famanrede']);
            $addressee = $anrede !== '' && $anrede !== 'Familie' ? trim(implode(' ', array_filter([$anrede, self::clean($f['famfirstname']), $lastName]))) : null;

            $id = $this->upsert('people_households', $famid, [
                'name' => $lastName !== '' ? "Familie {$lastName}" : "Haushalt {$famid}",
                'addressee_override' => $addressee,
            ]);
            $this->address(['household_id' => $id], $f);
        }
    }

    /** @param list<array<string, mixed>> $leute @param array<string, bool> $famIds */
    private function people(array $leute, array $famIds): void
    {
        foreach ($leute as $p) {
            $kid = self::clean($p['id']);
            $famid = self::clean($p['famid']);
            $inHousehold = isset($famIds[$famid]);
            $deleted = self::clean($p['deleted']) === '1';

            $id = $this->upsert('people_persons', $kid, [
                'salutation' => self::nullable($p['anrede']),
                'first_name' => self::clean($p['vorname']) ?: self::MISSING,
                'last_name' => self::clean($p['nachname']) ?: self::clean($p['firm']) ?: self::MISSING,
                'birth_date' => $this->date($kid, 'Geburtsdatum', $p['geburtsdatum']),
                'gender' => self::GENDER[strtolower(self::clean($p['geschlecht']))] ?? null,
                'marital_status' => self::MARITAL[strtolower(self::clean($p['zivilstand']))] ?? null,
                'letter_salutation' => self::nullable($p['ZusatzFeld06']),
                'household_id' => $inHousehold ? $this->localId('people_households', $famid) : null,
                'household_role' => $inHousehold ? (self::ROLE[strtolower(self::clean($p['famfunction']))] ?? null) : null,
                'mailing_preference' => self::MAILING[strtolower(self::clean($p['versandtype']))] ?? null,
                'notes' => self::nullable(implode("\n\n", array_filter([self::clean($p['memo1']), self::clean($p['memo2'])]))),
                'company' => self::nullable($p['firm']),
                'department' => self::nullable($p['department']),
                'monthly_mailing' => self::clean($p['versand']) === '1',
                'mailing_items' => self::nullable($p['versandobj']),
                'export_address' => self::EXPORT[mb_strtolower(self::clean($p['ZusatzFeld01']))] ?? null,
                'joined_on' => $this->date($kid, 'Eintritt (ZusatzFeld09)', $p['ZusatzFeld09']),
                'left_on' => $this->date($kid, 'Austritt (ZusatzFeld10)', $p['ZusatzFeld10']),
                'baptized_on' => $this->date($kid, 'Taufe (ZusatzFeld13)', $p['ZusatzFeld13']),
                'died_on' => $this->date($kid, 'Todestag (ZusatzFeld14)', $p['ZusatzFeld14']),
                'deleted_at' => $deleted ? (self::isoDate($p['lastchange']) ?? now()->toDateString()) : null,
            ]);

            // Adresse nur ohne Haushalt (sonst trägt der Haushalt sie)
            if (! $inHousehold) {
                $this->address(['person_id' => $id], $p);
            }
            foreach (['email' => 'email', 'natel' => 'mobile', 'telp' => 'phone', 'fax' => 'fax'] as $col => $type) {
                $this->contact($kid, $id, $col, $type, $p[$col] ?? null, null);
            }
        }
    }

    /** Schlüsselfeld: jeder Schlüssel kommt in die Schlüsselverwaltung und wird der Person zugewiesen, auch bei gelöschten Personen. @param list<array<string, mixed>> $leute */
    private function keys(array $leute): void
    {
        $texts = [];
        foreach ($leute as $p) {
            $texts[$this->localId('people_persons', self::clean($p['id']))] = self::nullable($p['givenkeys']);
        }
        $this->stats += Keys::syncKool($texts);
    }

    /** Weitere Kontakte, die nicht in die Personenzeile passen. @param list<array<string, mixed>> $leute */
    private function contacts(array $leute): void
    {
        foreach ($leute as $p) {
            $kid = self::clean($p['id']);
            $id = $this->localId('people_persons', $kid);
            if ($id === null) {
                continue;
            }
            $this->contact($kid, $id, 'telg', 'phone', $p['telg'] ?? null, 'geschäftlich');
            $this->contact($kid, $id, 'email2', 'email', $p['email2'] ?? null, 'zweite E-Mail');
            $this->contact($kid, $id, 'web', 'web', $p['web'] ?? null, null);
        }
    }

    /** Ehepartner einmal, Eltern als „parent“ aus Sicht des Kindes. @param list<array<string, mixed>> $leute */
    private function relationships(array $leute): void
    {
        $seen = [];
        foreach ($leute as $p) {
            $kid = self::clean($p['id']);
            foreach (['spouse' => 'spouse', 'father' => 'parent', 'mother' => 'parent'] as $col => $type) {
                $other = self::clean($p[$col] ?? '');
                if ($other === '' || $other === '0' || $other === $kid) {
                    continue;
                }
                // Gespeichert wird „person_id ist Elternteil von related_id“ (wie myChurchPortal);
                // Ehepartner in fester Reihenfolge, damit das Paar nur einmal entsteht.
                $pair = $type === 'parent' ? [$other, $kid] : [$kid, $other];
                if ($type === 'spouse') {
                    sort($pair);
                }
                $person = $this->localId('people_persons', $pair[0]);
                $related = $this->localId('people_persons', $pair[1]);
                if ($person === null || $related === null) {
                    continue;
                }
                $key = "{$type}:{$pair[0]}-{$pair[1]}";
                if (isset($seen[$key])) {
                    continue; // beide Ehepartner verweisen aufeinander
                }
                $seen[$key] = true;
                $this->upsert('people_relationships', $key, ['person_id' => $person, 'related_id' => $related, 'type' => $type]);
            }
        }
    }

    /** @param array<string, string> $owner @param array<string, mixed> $src */
    private function address(array $owner, array $src): void
    {
        $values = [
            'street' => self::nullable($src['adresse']),
            'street2' => self::nullable($src['adresse_zusatz']),
            'postal_code' => self::nullable($src['plz']),
            'city' => self::nullable($src['ort']),
        ];
        if (array_filter($values) === []) {
            return;
        }
        $key = (isset($owner['household_id']) ? 'household:' : 'person:').reset($owner);
        $this->upsert('people_addresses', $key, $owner + $values + ['country' => self::country($src['land']) ?? 'CH']);
    }

    private function contact(string $kid, string $personId, string $col, string $type, mixed $value, ?string $label): void
    {
        $v = self::clean($value);
        if ($v === '') {
            return;
        }
        $this->upsert('people_contacts', "{$kid}-{$col}", [
            'person_id' => $personId,
            'type' => $type,
            'value' => $type === 'email' ? Str::lower($v) : $v,
            'label' => $label,
        ]);
    }

    /** Neu anlegen oder aktualisieren, Zuordnung in core_external_ids. Gibt die lokale ID zurück. */
    private function upsert(string $table, string $externalId, array $values): string
    {
        $this->stats[$table] ??= ['created' => 0, 'updated' => 0];
        $now = now();
        $local = $this->localId($table, $externalId);
        if ($local !== null && DB::table($table)->where('id', $local)->exists()) {
            DB::table($table)->where('id', $local)->update($values + ['updated_at' => $now]);
            $this->stats[$table]['updated']++;

            return $local;
        }
        $local ??= (string) Str::uuid7();   // bekannte kOOL-ID ohne Zeile (nach dem Leeren): gleiche ID wie vorher
        DB::table($table)->insert(['id' => $local] + $values + ['created_at' => $now, 'updated_at' => $now]);
        DB::table('core_external_ids')->updateOrInsert(
            ['source' => self::SOURCE, 'entity' => self::ENTITY[$table], 'external_id' => $externalId],
            ['local_id' => $local, 'updated_at' => $now, 'created_at' => $now],
        );
        $this->ids["{$table}:{$externalId}"] = $local;
        $this->stats[$table]['created']++;

        return $local;
    }

    private function localId(string $table, string $externalId): ?string
    {
        $k = "{$table}:{$externalId}";
        if (! array_key_exists($k, $this->ids)) {
            $this->ids[$k] = DB::table('core_external_ids')
                ->where(['source' => self::SOURCE, 'entity' => self::ENTITY[$table], 'external_id' => $externalId])
                ->value('local_id');
        }

        return $this->ids[$k];
    }

    public static function clean(mixed $v): string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '-' || preg_match('/^0{4}-0{2}-0{2}/', $s) ? '' : $s;
    }

    private static function nullable(mixed $v): ?string
    {
        $s = self::clean($v);

        return $s === '' ? null : $s;
    }

    /**
     * Datumsfeld aus kOOL: akzeptiert die Schreibweisen von parseDate; vertauschte Tag/Monat-Angaben werden korrigiert
     * und protokolliert. Alles andere (Freitext wie «im Kindesalter») wird
     * nicht übernommen und in storage/logs/kool-migration.log festgehalten, damit das Sekretariat es nachtragen kann.
     */
    private function date(string $kid, string $field, mixed $v): ?string
    {
        $s = self::clean($v);
        if ($s === '') {
            return null;
        }
        [$iso, $note] = self::parseDate($s);
        if ($iso !== null) {
            if ($note !== null) {
                $this->warn("kOOL-Person {$kid}: {$field} «{$s}»: {$note} – bitte prüfen");
            }

            return $iso;
        }
        $this->warn("kOOL-Person {$kid}: {$field} nicht als Datum lesbar: «{$s}»");

        return null;
    }

    /** Meldung ins Migrationsprotokoll (eine Zeile). */
    private function warn(string $message): void
    {
        $this->warnings++;
        @file_put_contents(storage_path(self::LOG_FILE), '['.now()->format('Y-m-d H:i:s').'] '.$message.PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /** Gültiges Datum (Y-m-d) oder null; vertauschte Tag/Monat-Angaben werden korrigiert (siehe parseDate). */
    public static function isoDate(mixed $v): ?string
    {
        return self::parseDate($v)[0];
    }

    /**
     * Datum aus den in kOOL vorkommenden Schreibweisen lesen. Probiert der Reihe nach:
     *  - Jahr vorne: 2002-06-30, 2002/06/30, 2002.06.30, 20020630, auch mit Uhrzeit dahinter
     *  - Tag vorne: 30.06.2002, 30.6.02, 30/06/2002, 30-06-2002, 30. 06. 2002
     * Ist die Angabe so kein gültiges Datum, aber mit vertauschtem Tag und Monat schon (2002-30-06, 06.30.2002),
     * wird sie getauscht übernommen und als Hinweis zurückgegeben. Unvollständige (1980-00-00) und ungültige
     * Angaben (31.02.2002, Freitext) ergeben null.
     *
     * @return array{0: ?string, 1: ?string} [Datum Y-m-d oder null, Hinweis bei Korrektur]
     */
    public static function parseDate(mixed $v): array
    {
        $s = self::clean($v);
        if ($s === '') {
            return [null, null];
        }
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:$|[\sT])/', $s, $m)
            || preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) {
            [$y, $a, $b] = [(int) $m[1], (int) $m[2], (int) $m[3]];   // erwartet: Monat, Tag
        } elseif (preg_match('/^(\d{1,2})\.\s?(\d{1,2})\.\s?(\d{4}|\d{2})$/', $s, $m)
            || preg_match('/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4}|\d{2})$/', $s, $m)) {
            $y = (int) $m[3];
            if (strlen($m[3]) === 2) {
                $y += $y > (int) date('y') ? 1900 : 2000;
            }
            [$a, $b] = [(int) $m[2], (int) $m[1]];
        } else {
            return [null, null];
        }
        if ($y < 1800 || $y > 2200) {
            return [null, null];
        }
        if (checkdate($a, $b, $y)) {
            return [sprintf('%04d-%02d-%02d', $y, $a, $b), null];
        }
        if ($a > 12 && checkdate($b, $a, $y)) {   // Tag und Monat vertauscht
            $date = sprintf('%04d-%02d-%02d', $y, $b, $a);

            return [$date, "Tag und Monat vertauscht, gelesen als {$date}"];
        }

        return [null, null];
    }

    public static function country(mixed $v): ?string
    {
        $s = self::clean($v);
        if ($s === '') {
            return null;
        }
        $code = self::COUNTRY[mb_strtolower($s)] ?? null;

        return $code ?? (strlen($s) === 2 ? strtoupper($s) : null);
    }
}
