<?php

namespace App\Modules\Keys;

use App\Support\Lists\Column;
use App\Support\Lists\ListDefinition;
use App\Support\Lists\ListState;
use App\Support\Permissions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Listen der Schlüsselverwaltung: wer welchen Schlüssel hat (Menü «Schlüssel») und alle Schlüssel (Administration → Infrastruktur). */
class KeysLists
{
    /** Ausgegebene Exemplare eines Schlüssels (k). */
    public const ISSUED = '(select count(*) from keys_assignments x where x.key_id = k.id and x.returned_on is null)';

    /** Name der Person; gibt es sie nicht mehr, der Name bei der Ausgabe. */
    public const PERSON = "coalesce(nullif(concat_ws(' ', p.first_name, p.last_name), ''), a.person_name)";

    /** Person im Papierkorb, ehemalig oder nicht mehr vorhanden. */
    public const GONE = "(p.id is null or p.deleted_at is not null or p.status in ('former', 'anonymized'))";

    public const STATES = ['issued', 'returned'];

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
                new Column('person', $l.'person', 'text', 'coalesce(a.key_name, a.person_name)'),   // wie im Schliesssystem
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
