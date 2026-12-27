<?php

namespace App\Modules\Keys;

use App\Support\Lists\Column;
use App\Support\Lists\ListDefinition;
use App\Support\Lists\ListState;
use App\Support\Permissions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/** Listen der Schlüsselverwaltung: Personen mit ihren Schlüsseln und jede Ausgabe einzeln (Menü «Schlüssel») und alle Schlüssel (Administration → Infrastruktur). */
class KeysLists
{
    /** Ausgegebene Exemplare eines Schlüssels (k). */
    public const ISSUED = '(select count(*) from keys_assignments x where x.key_id = k.id and x.returned_on is null)';

    /** Name der Person; gibt es sie nicht mehr, der Name bei der Ausgabe. */
    public const PERSON = "coalesce(nullif(concat_ws(' ', p.first_name, p.last_name), ''), a.person_name)";

    /** Person im Papierkorb, ehemalig oder nicht mehr vorhanden. */
    public const GONE = "(p.id is null or p.deleted_at is not null or p.status in ('former', 'anonymized'))";

    /** Primärschlüssel der Person (a): der von Hand gewählte, sonst der zuerst eingetragene. Alle anderen sind Zweitschlüssel. Gleiche Reihenfolge wie Keys::ofPeople(). */
    public const PRIMARY = '(select x.id from keys_assignments x where x.person_id = a.person_id and x.returned_on is null order by x.is_primary desc, x.created_at, x.id limit 1)';

    public const STATES = ['issued', 'returned'];

    /** Eine Zeile bzw. Karte je Person, die Schlüssel hat. */
    public static function people(): ListDefinition
    {
        $l = 'lists.keys.';
        // Zeile = Ausgabe des Primärschlüssels
        $others = 'from keys_assignments o join keys_keys ok on ok.id = o.key_id where o.person_id = a.person_id and o.returned_on is null';
        $render = fn (string $view) => function (array $rows) use ($view) {
            $keys = Keys::ofPeople(array_column($rows, '__id'));

            return collect($rows)->filter(fn ($r) => isset($keys[$r->__id]))->mapWithKeys(fn ($r) => [$r->__id => new HtmlString(view($view, ['keys' => $keys[$r->__id]])->render())])->all();
        };

        return new ListDefinition(
            id: 'keys.people',
            permission: ['keys.view'],
            exportRoute: 'keys.people.export',
            source: function () {
                Keys::refreshNames();
                DB::statement('set session group_concat_max_len = 1000000');

                return DB::table('keys_assignments as a')->join('keys_keys as k', 'k.id', '=', 'a.key_id')->leftJoin('people_persons as p', 'p.id', '=', 'a.person_id')
                    ->whereNull('a.returned_on')->whereRaw('a.id = '.self::PRIMARY);
            },
            idSql: 'a.person_id',
            // Auch Zweitschlüssel finden die Person
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('a.key_name', 'like', "%{$t}%")->orWhereRaw(self::PERSON.' like ?', ["%{$t}%"])->orWhereRaw("concat_ws(' ', p.last_name, p.first_name) like ?", ["%{$t}%"])
                ->orWhereRaw("exists (select 1 {$others} and (ok.name like ? or ok.description like ? or o.note like ?))", ["%{$t}%", "%{$t}%", "%{$t}%"])),
            defaultSort: 'person',
            columns: [
                new Column('person', $l.'person', 'text', self::PERSON),
                new Column('primary', $l.'primary', 'text', 'coalesce(a.key_name, k.name)'),   // Name nach der Schablone, wie im Schliesssystem
                new Column('number', $l.'number', 'text', 'k.name'),
                new Column('secondary', $l.'secondary', 'text', "(select group_concat(ok.name order by o.created_at, o.id separator ', ') {$others} and o.id <> a.id)"),
                new Column('amount', $l.'amount', 'number', "(select count(*) {$others})"),
                new Column('description', $l.'description', 'text', 'k.description', defaultVisible: false),
                new Column('issuedOn', $l.'issuedOn', 'date', 'a.issued_on', defaultVisible: false),
                new Column('gone', $l.'gone', 'boolean', self::GONE, defaultVisible: false),
            ],
            details: $render('keys.person-detail'),
            cards: $render('keys.person-tile'),
        );
    }

    /** Eine Zeile je Ausgabe, auch zurückgenommene. */
    public static function assignments(): ListDefinition
    {
        $l = 'lists.keys.';
        $state = "case when a.returned_on is null then 'issued' else 'returned' end";

        return new ListDefinition(
            id: 'keys.assignments',
            permission: ['keys.view'],
            exportRoute: 'keys.export',
            source: function () {
                Keys::refreshNames();

                return DB::table('keys_assignments as a')->join('keys_keys as k', 'k.id', '=', 'a.key_id')->leftJoin('people_persons as p', 'p.id', '=', 'a.person_id');
            },
            idSql: 'a.id',
            // Zurückgenommene nur, wenn nach dem Stand gefiltert wird
            base: fn (Builder $q, ListState $s) => str_contains($s->filter['state'] ?? '', 'returned') ? null : $q->whereNull('a.returned_on'),
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('k.name', 'like', "%{$t}%")->orWhere('k.description', 'like', "%{$t}%")->orWhereRaw(self::PERSON.' like ?', ["%{$t}%"])
                ->orWhereRaw("concat_ws(' ', p.last_name, p.first_name) like ?", ["%{$t}%"])->orWhere('a.key_name', 'like', "%{$t}%")->orWhere('a.note', 'like', "%{$t}%")),
            defaultSort: 'key',
            rowUrl: fn ($row) => route('keys.show', $row->__id),   // Ausgabe: führt zu ihrem Schlüssel
            bulk: fn () => Permissions::can(auth()->user(), 'keys.assign') ? [['label' => 'Zurücknehmen', 'url' => route('keys.return'), 'class' => 'btn-dark', 'confirm' => 'Bei :n Einträgen den Schlüssel heute zurücknehmen?']] : [],
            columns: [
                new Column('key', $l.'key', 'text', 'k.name'),
                new Column('description', $l.'description', 'text', 'k.description'),
                new Column('person', $l.'person', 'text', self::PERSON),
                new Column('keyName', $l.'keyName', 'text', 'a.key_name'),
                new Column('issuedOn', $l.'issuedOn', 'date', 'a.issued_on'),
                new Column('returnedOn', $l.'returnedOn', 'date', 'a.returned_on', defaultVisible: false),
                new Column('state', $l.'state', 'select', $state, ['values' => self::STATES, 'labelPrefix' => 'lists.keys.states'], defaultVisible: false),
                new Column('note', $l.'note', 'text', 'a.note'),
                new Column('gone', $l.'gone', 'boolean', self::GONE, defaultVisible: false),
                new Column('source', $l.'source', 'text', 'a.source_text', defaultVisible: false),
            ],
        );
    }

    public static function keys(): ListDefinition
    {
        $l = 'lists.keys.';

        return new ListDefinition(
            id: 'keys.keys',
            permission: ['reservations.resources', 'menu.admin.keys'],
            exportRoute: 'admin.keys.export',
            source: function () {
                DB::statement('set session group_concat_max_len = 1000000');   // Spalte «people»: MySQL schneidet sonst nach 1024 Zeichen ab

                return DB::table('keys_keys as k');
            },
            idSql: 'k.id',
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('k.name', 'like', "%{$t}%")->orWhere('k.description', 'like', "%{$t}%")),
            defaultSort: 'key',
            rowUrl: fn ($row) => Permissions::can(auth()->user(), 'keys.view') ? route('keys.show', $row->__id) : null,
            columns: [
                new Column('key', $l.'key', 'text', 'k.name'),
                new Column('description', $l.'description', 'text', 'k.description'),
                new Column('quantity', $l.'quantity', 'number', 'k.quantity'),
                new Column('issued', $l.'issued', 'number', self::ISSUED),
                new Column('free', $l.'free', 'number', 'greatest(0, cast(k.quantity as signed) - '.self::ISSUED.')'),
                new Column('people', $l.'people', 'text', "(select group_concat(".self::PERSON." order by p.last_name separator ', ') from keys_assignments a left join people_persons p on p.id = a.person_id where a.key_id = k.id and a.returned_on is null)", permission: 'keys.view'),
                new Column('active', $l.'active', 'boolean', 'k.is_active', defaultVisible: false),
            ],
        );
    }
}
