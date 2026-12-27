<?php

namespace App\Modules\Keys;

use App\Support\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Schlüsselverwaltung: Schlüssel (keys_keys) und wer welchen hat (keys_assignments). Eine Zeile je Ausgabe; ohne returned_on hat die Person den Schlüssel noch.
 *
 * Früher standen die Schlüssel als Freitext bei der Person. Datenbank-Anpassung, kOOL-Migration und Import zerlegen solche Texte (parse) und legen
 * fehlende Schlüssel an. keys_aliases merkt sich, welche Schreibweise welchen Schlüssel meint: Umbenannte und zusammengelegte Schlüssel entstehen so
 * beim nächsten Einlesen nicht neu, gelöschte (key_id = null) auch nicht.
 *
 * Im Schliesssystem ist ein Schlüssel Name + Nummer: Die Nummer ist die Bezeichnung (keys_keys.name), den Namen nach der Namenschablone speichert easychurch
 * an jeder Ausgabe (keys_assignments.key_name). Die Plugins zum Schliesssystem gleichen dagegen ab.
 *
 * Die Tabellen überleben das Leeren vor einer kOOL-Migration (config/tables.php). Was von Hand erfasst wurde, ändert die Migration nie; origin = 'kool'
 * kennzeichnet, was allein aus kOOL stammt und dort auch wieder wegfallen darf.
 */
class Keys
{
    public const KOOL = 'kool';

    private static ?bool $ready = null;

    private static bool $named = false;

    /** Datenbank-Anpassung vorhanden? (Menü und Personen sollen auch vor dem Update funktionieren.) */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('keys_assignments') && Schema::hasTable('keys_aliases') && self::hasNames() && Schema::hasColumn('keys_assignments', 'is_primary');
    }

    /** Spalte für den Namen im Schliesssystem vorhanden? Frühere Datenbank-Anpassungen geben Schlüssel aus, bevor es sie gibt. */
    private static function hasNames(): bool
    {
        return self::$named = self::$named || Schema::hasColumn('keys_assignments', 'key_name');
    }

    /**
     * Namen im Schliesssystem neu rechnen: nach der Ausgabe, wenn die Schablone ändert und vor jedem Lesen. Personen werden an vielen Orten geändert
     * (Formular, Import, Migration); so stimmt der Name immer. Geschrieben wird nur, was abweicht. Gibt es die Person nicht mehr, bleibt der letzte Name.
     *
     * @return int Anzahl geänderter Namen
     */
    public static function refreshNames(): int
    {
        if (! self::hasNames()) {
            return 0;
        }
        $name = 'left('.KeyName::sql('p.first_name', 'p.last_name').', 190)';

        return DB::affectingStatement("update keys_assignments a join people_persons p on p.id = a.person_id set a.key_name = {$name} where {$name} is not null and not (binary a.key_name <=> binary {$name})");
    }

    /**
     * Freitext in einzelne Schlüssel zerlegen: getrennt durch Komma, Strichpunkt, senkrechten Strich, Zeilenumbruch oder « / » mit Abständen.
     * «A1/A2» bleibt ein Schlüssel, weil der Strich zur Bezeichnung gehören kann.
     *
     * @return list<string>
     */
    public static function parse(?string $text): array
    {
        $out = [];
        foreach (preg_split('~[,;|\r\n]+|\s+/\s+~u', (string) $text) ?: [] as $part) {
            $part = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $part)), 0, 190);
            if (! in_array($part, ['', '-', '–', '0'], true)) {
                $out[self::norm($part)] ??= $part;
            }
        }

        return array_values($out);
    }

    /** Zum Vergleichen: «A 12», «a12» und «A12» sind derselbe Schlüssel, «1 2» und «12» nicht. */
    public static function norm(string $name): string
    {
        $s = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));

        return mb_substr((string) preg_replace('/(?<=\p{L}) (?=\d)|(?<=\d) (?=\p{L})/u', '', $s), 0, 190);
    }

    /** Schlüssel mit dieser Bezeichnung (auch frühere Schreibweisen). */
    public static function findByName(string $name): ?object
    {
        $id = DB::table('keys_aliases')->where('alias', self::norm($name))->value('key_id');

        return $id ? DB::table('keys_keys')->where('id', $id)->first() : null;
    }

    public static function create(string $name, array $values = [], ?string $origin = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('keys_keys')->insert($values + ['id' => $id, 'name' => $name, 'is_active' => true, 'origin' => $origin, 'created_at' => now(), 'updated_at' => now()]);
        self::remember($name, $id);

        return $id;
    }

    /** Schreibweise einem Schlüssel zuordnen (null = beim Einlesen übergehen). */
    public static function remember(string $name, ?string $keyId): void
    {
        DB::table('keys_aliases')->updateOrInsert(['alias' => self::norm($name)], ['key_id' => $keyId]);
    }

    /** Alle Schlüssel mit Anzahl ausgegebener Exemplare, nach Bezeichnung sortiert. @return Collection<int, object> */
    public static function all(bool $onlyActive = false): Collection
    {
        return DB::table('keys_keys as k')->when($onlyActive, fn ($q) => $q->where('k.is_active', true))->get(['k.*', DB::raw(KeysLists::ISSUED.' as issued')])
            ->each(fn ($k) => $k->free = $k->quantity === null ? null : max(0, $k->quantity - $k->issued))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Ausgaben mit Namen, die neusten zuerst. @param  array{key_id?: string, person_id?: string}  $where */
    public static function assignments(array $where): Collection
    {
        return DB::table('keys_assignments as a')->join('keys_keys as k', 'k.id', '=', 'a.key_id')->leftJoin('people_persons as p', 'p.id', '=', 'a.person_id')
            ->where(collect($where)->mapWithKeys(fn ($v, $c) => ["a.{$c}" => $v])->all())->orderBy('p.last_name')->orderBy('p.first_name')->orderBy('k.name')->orderByDesc('a.returned_on')
            ->get(['a.*', 'k.name as key_name', 'k.description as key_description', DB::raw(KeysLists::PERSON.' as person'), DB::raw(KeysLists::GONE.' as gone'), DB::raw('(p.id is not null and p.deleted_at is null) as linkable')]);
    }

    /**
     * Schlüssel, die diese Personen haben, je Person: zuerst der Primärschlüssel (primary), dann die Zweitschlüssel.
     *
     * @param  list<string>  $personIds
     * @return Collection<string, Collection<int, object>>
     */
    public static function ofPeople(array $personIds): Collection
    {
        return DB::table('keys_assignments as a')->join('keys_keys as k', 'k.id', '=', 'a.key_id')->leftJoin('people_persons as p', 'p.id', '=', 'a.person_id')
            ->whereIn('a.person_id', $personIds)->whereNull('a.returned_on')->orderByRaw('a.is_primary desc, a.created_at, a.id')
            ->get(['a.id', 'a.key_id', 'a.person_id', 'a.issued_on', 'a.note', 'k.name', 'k.description', DB::raw('coalesce(a.key_name, a.person_name) as person'), DB::raw(KeysLists::PERSON.' as plain_name'), DB::raw(KeysLists::GONE.' as gone'), DB::raw('(p.id is not null and p.deleted_at is null) as linkable')])
            ->groupBy('person_id')
            ->each(function (Collection $keys) {
                foreach ($keys as $i => $k) {
                    $k->primary = $i === 0;
                }
            });
    }

    /** Diesen Schlüssel zum Primärschlüssel der Person machen; ihre anderen sind dann Zweitschlüssel. */
    public static function makePrimary(object $assignment): void
    {
        DB::transaction(function () use ($assignment) {
            DB::table('keys_assignments')->where('person_id', $assignment->person_id)->where('is_primary', true)->update(['is_primary' => false]);
            DB::table('keys_assignments')->where('id', $assignment->id)->update(['is_primary' => true]);
            Audit::log('keys_key', $assignment->key_id, 'primary', ['person' => ['from' => null, 'to' => $assignment->person_id]]);
        });
    }

    /**
     * Schlüssel ausgeben.
     *
     * @return ?string Meldung, warum es nicht geht; null = ausgegeben
     */
    public static function issue(string $keyId, string $personId, ?string $issuedOn, ?string $note): ?string
    {
        return DB::transaction(function () use ($keyId, $personId, $issuedOn, $note) {
            $k = DB::table('keys_keys')->where('id', $keyId)->lockForUpdate()->first();
            $p = DB::table('people_persons')->where('id', $personId)->whereNull('deleted_at')->first(['first_name', 'last_name']);
            if (! $k || ! $p) {
                return 'Schlüssel oder Person gibt es nicht mehr.';
            }
            if (! $k->is_active) {
                return "«{$k->name}» wird nicht mehr ausgegeben.";
            }
            $name = trim("{$p->first_name} {$p->last_name}");
            $out = DB::table('keys_assignments')->where('key_id', $keyId)->whereNull('returned_on');
            if ((clone $out)->where('person_id', $personId)->exists()) {
                return "{$name} hat «{$k->name}» schon.";
            }
            if ($k->quantity !== null && $out->count() >= $k->quantity) {
                return $k->quantity === 1 ? "«{$k->name}» ist schon ausgegeben." : "Alle {$k->quantity} Exemplare von «{$k->name}» sind ausgegeben.";
            }
            self::insert($keyId, $personId, $name, ['issued_on' => $issuedOn, 'note' => $note, 'created_by' => auth()->id()]);
            self::refreshNames();
            Audit::log('keys_key', $keyId, 'issued', ['key' => ['from' => null, 'to' => $k->name], 'person' => ['from' => null, 'to' => $personId]]);

            return null;
        });
    }

    /** Schlüssel zurücknehmen. */
    public static function takeBack(object $assignment): void
    {
        DB::table('keys_assignments')->where('id', $assignment->id)->whereNull('returned_on')->update(['returned_on' => today()->toDateString(), 'returned_by' => auth()->id(), 'is_primary' => false, 'origin' => null, 'updated_at' => now()]);
        Audit::log('keys_key', $assignment->key_id, 'returned', ['key' => ['from' => DB::table('keys_keys')->where('id', $assignment->key_id)->value('name'), 'to' => null], 'person' => ['from' => $assignment->person_id, 'to' => null]]);
    }

    /** Ausgaben von $fromId zu $toId verschieben und $fromId entfernen: zwei Schreibweisen desselben Schlüssels. */
    public static function merge(string $fromId, string $toId): void
    {
        DB::transaction(function () use ($fromId, $toId) {
            $names = DB::table('keys_keys')->whereIn('id', [$fromId, $toId])->pluck('name', 'id');
            $has = DB::table('keys_assignments')->where('key_id', $toId)->whereNull('returned_on')->pluck('person_id')->filter()->all();
            // Hat die Person beide, bleibt ein Eintrag, auch als gewählter Primärschlüssel
            $primary = DB::table('keys_assignments')->where(['key_id' => $fromId, 'is_primary' => true])->pluck('person_id')->all();
            DB::table('keys_assignments')->where('key_id', $toId)->whereNull('returned_on')->whereIn('person_id', $primary)->update(['is_primary' => true]);
            DB::table('keys_assignments')->where('key_id', $fromId)->whereNull('returned_on')->whereIn('person_id', $has)->delete();
            DB::table('keys_assignments')->where('key_id', $fromId)->update(['key_id' => $toId]);
            DB::table('keys_aliases')->where('key_id', $fromId)->update(['key_id' => $toId]);
            DB::table('keys_keys')->where('id', $fromId)->delete();
            DB::table('keys_keys')->where('id', $toId)->update(['origin' => null, 'updated_at' => now()]);
            Audit::log('keys_key', $toId, 'merged', ['name' => ['from' => $names[$fromId] ?? null, 'to' => $names[$toId] ?? null]]);
        });
    }

    /** Schlüssel mit allen Ausgaben löschen. Seine Schreibweisen übergeht das Einlesen künftig. */
    public static function delete(object $key): void
    {
        DB::transaction(function () use ($key) {
            $people = DB::table('keys_assignments')->where('key_id', $key->id)->whereNull('returned_on')->count();
            DB::table('keys_assignments')->where('key_id', $key->id)->delete();
            DB::table('keys_aliases')->where('key_id', $key->id)->update(['key_id' => null]);
            DB::table('keys_keys')->where('id', $key->id)->delete();
            Audit::log('keys_key', $key->id, 'deleted', ['name' => ['from' => $key->name, 'to' => null], 'issued' => ['from' => $people, 'to' => 0]]);
        });
    }

    /**
     * Freitext einer Person zuweisen. Was sie hat oder einmal hatte, bleibt unverändert; fehlende Schlüssel werden angelegt.
     *
     * @return array{wanted: list<string>, added: list<string>, keys: int} IDs aller genannten Schlüssel, IDs der neuen Ausgaben, Anzahl neu angelegter Schlüssel
     */
    public static function assignText(string $personId, ?string $text, ?string $origin = null): array
    {
        $r = ['wanted' => [], 'added' => [], 'keys' => 0];
        foreach (self::parse($text) as $name) {
            $alias = DB::table('keys_aliases')->where('alias', self::norm($name))->first();
            if ($alias && $alias->key_id === null) {
                continue;   // in der Schlüsselverwaltung gelöscht
            }
            if (! $keyId = $alias?->key_id) {
                $keyId = self::create($name, [], $origin);
                $r['keys']++;
            }
            if (in_array($keyId, $r['wanted'], true)) {
                continue;   // zwei Schreibweisen desselben Schlüssels
            }
            $r['wanted'][] = $keyId;
            if (! DB::table('keys_assignments')->where(['key_id' => $keyId, 'person_id' => $personId])->exists()) {
                $person = DB::table('people_persons')->where('id', $personId)->first(['first_name', 'last_name']);
                $r['added'][] = self::insert($keyId, $personId, trim("{$person?->first_name} {$person?->last_name}"), ['source_text' => mb_substr((string) $text, 0, 255), 'origin' => $origin]);
            }
        }

        return $r;
    }

    /**
     * Schlüsselfeld aus kOOL übernehmen. Einträge, die nur aus kOOL stammen und dort nicht mehr stehen, fallen weg; von Hand Erfasstes bleibt.
     *
     * @param  array<string, ?string>  $texts  Personen-ID → Inhalt des Schlüsselfelds, für alle Personen aus kOOL
     * @return array<string, array{created: int, updated: int}>
     */
    public static function syncKool(array $texts): array
    {
        $stats = ['keys_keys' => ['created' => 0, 'updated' => 0], 'keys_assignments' => ['created' => 0, 'updated' => 0]];
        $old = DB::table('keys_assignments')->where('origin', self::KOOL)->get(['id', 'key_id', 'person_id'])->groupBy('person_id');
        $seen = [];
        foreach ($texts as $personId => $text) {
            $r = self::assignText($personId, $text, self::KOOL);
            $seen += array_flip($r['wanted']);
            $stats['keys_keys']['created'] += $r['keys'];
            $stats['keys_assignments']['created'] += count($r['added']);
            $stats['keys_assignments']['updated'] += count($r['wanted']) - count($r['added']);
            $gone = ($old[$personId] ?? collect())->whereNotIn('key_id', $r['wanted'])->pluck('id')->all();
            if ($gone) {
                DB::table('keys_assignments')->whereIn('id', $gone)->delete();
            }
        }
        $stats['keys_keys']['updated'] = count($seen) - $stats['keys_keys']['created'];
        self::refreshNames();
        // Schlüssel, die nur aus kOOL stammen und niemand mehr hat (z. B. Tippfehler, in kOOL korrigiert)
        $unused = DB::table('keys_keys as k')->where('k.origin', self::KOOL)->whereNotExists(fn ($q) => $q->from('keys_assignments as a')->whereColumn('a.key_id', 'k.id'))->pluck('k.id')->all();
        DB::table('keys_aliases')->whereIn('key_id', $unused)->delete();
        DB::table('keys_keys')->whereIn('id', $unused)->delete();

        return $stats;
    }

    /** Personen haben nach dem Leeren und Neueinlesen eine andere ID bekommen. @param  array<string, string>  $map  alte → neue ID */
    public static function remapPeople(array $map): void
    {
        foreach ($map as $from => $to) {
            if ($from !== $to) {
                DB::table('keys_assignments')->where('person_id', $from)->update(['person_id' => $to]);
            }
        }
    }

    /** Ausgegebene Schlüssel bei Personen, die gelöscht oder ehemalig sind: zurückverlangen. */
    public static function goneCount(): int
    {
        return ! self::ready() ? 0 : DB::table('keys_assignments as a')->join('keys_keys as k', 'k.id', '=', 'a.key_id')->leftJoin('people_persons as p', 'p.id', '=', 'a.person_id')->whereNull('a.returned_on')->whereRaw(KeysLists::GONE)->count();
    }

    private static function insert(string $keyId, string $personId, string $name, array $values): string
    {
        $id = (string) Str::uuid7();
        DB::table('keys_assignments')->insert($values + ['id' => $id, 'key_id' => $keyId, 'person_id' => $personId, 'person_name' => mb_substr($name, 0, 190), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
