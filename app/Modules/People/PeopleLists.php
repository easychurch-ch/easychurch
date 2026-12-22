<?php

namespace App\Modules\People;

use App\Modules\People\Models\Person;
use App\Models\User;
use App\Support\Invitation;
use App\Support\Lists\Column;
use App\Support\Lists\ListDefinition;
use App\Support\Lists\ListState;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Listen des Personenmoduls (wie peopleListDef / trashListDef in myChurchPortal). */
class PeopleLists
{
    public const STATUS = ['prospect', 'friend', 'member', 'former', 'contact', 'anonymized'];

    public const GENDERS = ['female', 'male', 'diverse'];

    public const MARITAL = ['single', 'married', 'separated', 'divorced', 'widowed', 'partnership'];

    public const ROLES = ['partner', 'child', 'other'];

    public const MAILING = ['email', 'letter', 'sms', 'whatsapp'];

    /** Adresse für Export: Standard / immer / nie (kOOL «Adresse für Export»). */
    public const EXPORT_ADDRESS = ['default', 'yes', 'no'];

    /** Kontaktwert (bevorzugt, sonst ältester) – sensible nur mit Recht. */
    private static function contactSql(array $types, bool $sensitive): string
    {
        $in = implode(',', array_map(fn ($t) => "'{$t}'", $types));
        $hide = $sensitive ? '' : " and k.sensitivity <> 'sensitive'";

        return "(select k.value from people_contacts k where k.person_id = p.id and k.type in ({$in}){$hide} order by k.preferred desc, k.created_at limit 1)";
    }

    /**
     * Kopierbare Kontakte je Person für das Drei-Punkte-Menü (E-Mail, Handy, Telefon; bevorzugte zuerst).
     *
     * @param  list<string>  $ids
     * @return array<string, list<array{label: string, value: string}>>
     */
    public static function copyItems(array $ids, bool $sensitive): array
    {
        $labels = ['email' => 'E-Mail-Adresse kopieren', 'mobile' => 'Handynummer kopieren', 'phone' => 'Telefonnummer kopieren'];
        $rows = DB::table('people_contacts')->whereIn('person_id', $ids)->whereIn('type', array_keys($labels))
            ->when(! $sensitive, fn ($q) => $q->where('sensitivity', '<>', 'sensitive'))
            ->orderByDesc('preferred')->orderBy('created_at')->get(['person_id', 'type', 'value']);
        $out = [];
        foreach ($rows as $r) {
            $out[$r->person_id][$r->type] ??= ['label' => $labels[$r->type], 'value' => $r->value];
        }

        return array_map(fn ($m) => array_values(array_filter(array_map(fn ($t) => $m[$t] ?? null, array_keys($labels)))), $out);
    }

    /**
     * Drei-Punkte-Menü der Personenliste: kopieren und, mit dem Recht «Benutzer verwalten», zum Benutzer springen oder ohne Konto einladen.
     *
     * @param  list<string>  $ids
     * @return array<string, list<array<string, string>>>
     */
    public static function rowMenu(array $ids, bool $sensitive): array
    {
        $out = self::copyItems($ids, $sensitive);
        if (! Gate::allows('admin.users')) {
            return $out;
        }
        $users = DB::table('people_persons')->whereIn('id', $ids)->whereNotNull('user_id')->pluck('user_id', 'id');
        // still angelegte, nie benutzte Konten zählen nicht als Konto
        $used = User::whereIn('id', $users->values())->get()->reject(fn (User $u) => $u->isUnused())->pluck('id')->flip();
        $names = DB::table('people_persons')->whereIn('id', $ids)->whereIn('status', ['prospect', 'friend', 'member'])->pluck(DB::raw("concat(first_name, ' ', last_name)"), 'id');
        foreach ($names as $id => $name) {
            if (isset($used[$users[$id] ?? 0])) {
                $out[$id][] = ['label' => 'Zum Benutzer', 'href' => route('admin.users.show', $users[$id])];
                continue;
            }
            if (Invitation::email($id) === null) {
                continue;
            }
            $out[$id][] = ['label' => 'Per E-Mail einladen', 'post' => route('persons.invite', $id), 'confirm' => "«{$name}» zu easychurch einladen? Die Person erhält ein E-Mail."];
        }

        return $out;
    }

    /**
     * E-Mail-Adressen von Personen als Semikolon-Liste (je Person die bevorzugte, gemeinsame Adressen nur einmal).
     *
     * @param  list<string>  $ids
     * @return array{text: string, count: int}
     */
    public static function emailList(array $ids, bool $sensitive): array
    {
        $items = self::copyItems($ids, $sensitive);
        $emails = [];
        foreach ($ids as $id) {
            foreach ($items[$id] ?? [] as $i) {
                if ($i['label'] === 'E-Mail-Adresse kopieren') {
                    $emails[mb_strtolower(trim($i['value']))] ??= trim($i['value']);
                }
            }
        }

        return ['text' => implode(';', $emails), 'count' => count($emails)];
    }

    /** Feld der aktuellen Adresse (eigene vor Haushalt, jüngste zuerst). */
    private static function addressSql(string $field): string
    {
        return "(select {$field} from people_addresses a where a.valid_to is null and (a.person_id = p.id or a.household_id = p.household_id) order by (a.person_id = p.id) desc, a.valid_from desc, a.created_at desc limit 1)";
    }

    /**
     * Personenliste. Anonymisierte erscheinen nur, wenn nach Status „Anonymisiert“ gefiltert wird.
     * Die Suche findet Name, Kontakte und Adresse.
     */
    public static function people(bool $sensitive): ListDefinition
    {
        return new ListDefinition(
            id: 'people.people',
            permission: 'people.read',
            exportPermission: 'people.export',
            exportRoute: 'people.export',
            emailExportRoute: 'people.export.emails',
            rowMenu: fn (array $rows) => self::rowMenu(array_column($rows, '__id'), $sensitive),
            source: fn () => DB::table('people_persons as p')->leftJoin('people_households as h', 'h.id', '=', 'p.household_id'),
            idSql: 'p.id',
            base: function (Builder $q, ListState $s) {
                $q->whereNull('p.deleted_at');
                if (! str_contains($s->filter['status'] ?? '', 'anonymized')) {
                    $q->where('p.status', '<>', 'anonymized');
                }
            },
            search: function (Builder $q, string $term) use ($sensitive) {
                $m = "%{$term}%";
                $q->where(function (Builder $w) use ($m, $sensitive) {
                    $w->whereRaw("concat(p.first_name, ' ', p.last_name) like ?", [$m])
                        ->orWhereRaw("concat(p.last_name, ' ', p.first_name) like ?", [$m])
                        ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('people_contacts as k')->whereColumn('k.person_id', 'p.id')
                            ->where('k.value', 'like', $m)->when(! $sensitive, fn ($x) => $x->where('k.sensitivity', '<>', 'sensitive')))
                        ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('people_addresses as a')->whereNull('a.valid_to')
                            ->where(fn ($o) => $o->whereColumn('a.person_id', 'p.id')->orWhereColumn('a.household_id', 'p.household_id'))
                            ->where(fn ($o) => $o->where('a.city', 'like', $m)->orWhere('a.postal_code', 'like', $m)->orWhere('a.street', 'like', $m)));
                });
            },
            defaultSort: 'name',
            rowUrl: fn ($row) => route('people.show', $row->__id),
            // die Liste zeigt «Nachname Vorname», die Initialen stehen wie überall in der Reihenfolge Vorname Nachname
            avatar: fn ($row) => isset($row->name) ? \App\Support\Avatar::forPerson($row->__id, implode(' ', array_reverse(explode(' ', trim($row->name)))), 26, 'av-cell') : null,
            extensible: ['entity' => 'people.person', 'idSql' => 'p.id'],
            columns: [
                new Column('name', 'people.columns.name', 'text', "concat(p.last_name, ' ', p.first_name)"),
                new Column('salutation', 'people.fields.salutation', 'text', 'p.salutation', defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'salutation')),
                new Column('firstName', 'people.fields.firstName', 'text', 'p.first_name', defaultVisible: false),
                new Column('lastName', 'people.fields.lastName', 'text', 'p.last_name', defaultVisible: false),
                new Column('status', 'people.columns.status', 'select', 'p.status', ['values' => self::STATUS, 'labelPrefix' => 'people.status']),
                new Column('gender', 'people.fields.gender', 'select', 'p.gender', ['values' => self::GENDERS, 'labelPrefix' => 'people.gender'], defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'gender')),
                new Column('birthDate', 'people.fields.birthDate', 'date', 'p.birth_date', defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'birth_date')),
                new Column('maritalStatus', 'people.fields.maritalStatus', 'select', 'p.marital_status', ['values' => self::MARITAL, 'labelPrefix' => 'people.maritalStatus'], defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'marital_status')),
                new Column('letterSalutation', 'people.fields.letterSalutation', 'text', 'p.letter_salutation', defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'letter_salutation')),
                new Column('company', 'people.fields.company', 'text', 'p.company', defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'company')),
                new Column('department', 'people.fields.department', 'text', 'p.department', defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'department')),
                new Column('joinedOn', 'people.fields.joinedOn', 'date', 'p.joined_on', defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'joined_on')),
                new Column('leftOn', 'people.fields.leftOn', 'date', 'p.left_on', defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'left_on')),
                new Column('baptizedOn', 'people.fields.baptizedOn', 'date', 'p.baptized_on', defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'baptized_on')),
                new Column('diedOn', 'people.fields.diedOn', 'date', 'p.died_on', defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'died_on')),
                new Column('mailingItems', 'people.fields.mailingItems', 'text', 'p.mailing_items', defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'mailing_items')),
                new Column('keyCodes', 'people.fields.keyCodes', 'text', "(select group_concat(kk.name order by kk.name separator ', ') from keys_assignments ka join keys_keys kk on kk.id = ka.key_id where ka.person_id = p.id and ka.returned_on is null)", defaultVisible: false, permission: 'keys.view'),
                new Column('household', 'people.columns.household', 'text', 'h.name'),
                new Column('householdRole', 'people.fields.householdRole', 'select', 'p.household_role', ['values' => self::ROLES, 'labelPrefix' => 'people.householdRole'], defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'household_role')),
                new Column('mailingPreference', 'people.fields.mailingPreference', 'select', 'p.mailing_preference', ['values' => self::MAILING, 'labelPrefix' => 'people.mailingPreference'], defaultVisible: false, permission: \App\Support\FieldAccess::key('people.person', 'mailing_preference')),
                new Column('street', 'people.columns.street', 'text', self::addressSql('a.street'), defaultVisible: false),
                new Column('postalCode', 'people.columns.postalCode', 'text', self::addressSql('a.postal_code'), defaultVisible: false),
                new Column('cityName', 'people.columns.cityName', 'text', self::addressSql('a.city'), defaultVisible: false),
                new Column('city', 'people.columns.city', 'text', self::addressSql("trim(concat(coalesce(a.postal_code, ''), ' ', coalesce(a.city, '')))")),
                new Column('country', 'people.columns.country', 'text', self::addressSql('a.country'), defaultVisible: false),
                new Column('email', 'people.columns.email', 'text', self::contactSql(['email'], $sensitive)),
                new Column('phone', 'people.columns.phone', 'text', self::contactSql(['mobile', 'phone'], $sensitive)),
                new Column('groups', 'people.columns.groups', 'text', "(select group_concat(gr.name order by gr.name separator ', ') from people_group_members gmm join people_groups gr on gr.id = gmm.group_id where gmm.person_id = p.id)", defaultVisible: false, sortable: false, filter: self::groupFilter()),
                new Column('staff', 'people.columns.staff', 'text', StaffRoles::columnSql(), defaultVisible: false, filter: StaffRoles::filter(...), filterOutside: true),
                new Column('recorded', 'people.columns.recorded', 'timestamp', 'p.created_at', defaultVisible: false),
            ],
        );
    }

    /** Papierkorb: gelöschte Personen (Recht people.restore). */
    public static function trash(): ListDefinition
    {
        return new ListDefinition(
            id: 'people.trash',
            permission: 'people.restore',
            source: fn () => DB::table('people_persons as p')->leftJoin('people_households as h', 'h.id', '=', 'p.household_id'),
            idSql: 'p.id',
            base: fn (Builder $q) => $q->whereNotNull('p.deleted_at'),
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->whereRaw("concat(p.first_name, ' ', p.last_name) like ?", ["%{$t}%"])
                ->orWhereRaw("concat(p.last_name, ' ', p.first_name) like ?", ["%{$t}%"])),
            exportRoute: 'people.trash.export',
            defaultSort: 'deletedAt',
            defaultDir: 'desc',
            rowAction: fn ($row) => ['label' => __('people.restore'), 'url' => route('people.restore', $row->__id)],
            columns: [
                new Column('name', 'people.columns.name', 'text', "concat(p.last_name, ' ', p.first_name)"),
                new Column('status', 'people.columns.status', 'select', 'p.status', ['values' => self::STATUS, 'labelPrefix' => 'people.status']),
                new Column('household', 'people.columns.household', 'text', 'h.name'),
                new Column('deletedAt', 'people.columns.deletedAt', 'timestamp', 'p.deleted_at'),
            ],
        );
    }

    public const WEEKDAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    public const RHYTHMS = ['weekly', 'biweekly', 'monthly', 'irregular'];
    public const SMALL_GENDERS = ['mixed', 'female', 'male'];

    /** Kleingruppen (eigener Gruppentyp, nicht verschachtelt): Treffen, Ort, Alter, Mitgliederzahl. */
    public static function smallGroups(): ListDefinition
    {
        return new ListDefinition(
            id: 'people.groups.small',
            permission: 'people.read',
            source: fn () => DB::table('people_small_groups as g'),
            idSql: 'g.id',
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('g.name', 'like', "%{$t}%")->orWhere('g.description', 'like', "%{$t}%")->orWhere('g.location', 'like', "%{$t}%")->orWhere('g.type', 'like', "%{$t}%")->orWhere('g.region', 'like', "%{$t}%")),
            rowUrl: fn ($row) => route('people.small.show', $row->__id),
            exportRoute: 'people.groups.small.export',
            defaultSort: 'name',
            columns: [
                new Column('name', 'people.small.columns.name', 'text', 'g.name'),
                new Column('type', 'people.small.columns.type', 'text', 'g.type'),
                new Column('weekday', 'people.small.columns.weekday', 'select', 'g.weekday', ['values' => self::WEEKDAYS, 'labelPrefix' => 'people.small.weekday']),
                new Column('time', 'people.small.columns.time', 'text', 'g.meeting_time'),
                new Column('rhythm', 'people.small.columns.rhythm', 'select', 'g.rhythm', ['values' => self::RHYTHMS, 'labelPrefix' => 'people.small.rhythm']),
                new Column('location', 'people.small.columns.location', 'text', 'g.location'),
                new Column('region', 'people.small.columns.region', 'text', 'g.region', defaultVisible: false),
                new Column('age', 'people.small.columns.age', 'text', 'g.age_range', defaultVisible: false),
                new Column('gender', 'people.small.columns.gender', 'select', 'g.gender', ['values' => self::SMALL_GENDERS, 'labelPrefix' => 'people.small.gender'], defaultVisible: false),
                new Column('freePlaces', 'people.small.columns.freePlaces', 'number', 'g.free_places', defaultVisible: false),
                new Column('members', 'people.small.columns.members', 'number', '(select count(*) from people_small_group_members m where m.small_group_id = g.id)'),
                new Column('description', 'people.small.columns.description', 'text', 'g.description', defaultVisible: false),
                new Column('active', 'people.small.columns.active', 'boolean', 'g.is_active', defaultVisible: false),
            ],
        );
    }

    /** Gruppen als Liste (Teams / alle): Hierarchie, Art, Mitgliederzahl. $kind: all, teams. */
    public static function groups(string $kind = 'all'): ListDefinition
    {
        $ids = ['all' => 'people.groups', 'teams' => 'people.groups.teams'];
        $exports = ['all' => 'people.groups.export', 'teams' => 'people.groups.teams.export'];

        return new ListDefinition(
            id: $ids[$kind],
            permission: 'people.read',
            source: fn () => DB::table('people_groups as g')->leftJoin('people_groups as pg', 'pg.id', '=', 'g.parent_id'),
            idSql: 'g.id',
            base: function (Builder $q) use ($kind) {
                if ($kind === 'teams') {
                    $q->where('g.is_team', true);
                }
            },
            search: fn (Builder $q, string $t) => $q->where(fn ($w) => $w->where('g.name', 'like', "%{$t}%")->orWhere('g.description', 'like', "%{$t}%")->orWhere('pg.name', 'like', "%{$t}%")),
            rowUrl: fn ($row) => route('people.groups.show', $row->__id),
            exportRoute: $exports[$kind],
            defaultSort: 'name',
            columns: [
                new Column('name', 'people.groups.columns.name', 'text', 'g.name'),
                new Column('parent', 'people.groups.columns.parent', 'text', 'pg.name'),
                new Column('isTeam', 'people.groups.columns.isTeam', 'boolean', 'g.is_team'),
                new Column('members', 'people.groups.columns.members', 'number', '(select count(*) from people_group_members m where m.group_id = g.id)'),
                new Column('description', 'people.groups.columns.description', 'text', 'g.description', defaultVisible: false),
                new Column('active', 'people.groups.columns.active', 'boolean', 'g.is_active', defaultVisible: false),
            ],
        );
    }

    /** Filter «Gruppe» der Personenliste: Gruppen-ID(s) mit Untergruppen (Personen aus mindestens einer davon), oder Text (Gruppenname). */
    public static function groupFilter(): \Closure
    {
        return function (Builder $q, string $v) {
            $ids = GroupPicks::ids($v);
            if ($ids) {
                $all = [];
                foreach ($ids as $id) {
                    $all = [...$all, ...GroupTree::withDescendants($id)];
                }
                $q->where(fn ($w) => $w
                    ->whereExists(fn ($e) => $e->selectRaw('1')->from('people_group_members as gm')->whereColumn('gm.person_id', 'p.id')->whereIn('gm.group_id', array_unique($all)))
                    ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('people_small_group_members as sm')->whereColumn('sm.person_id', 'p.id')->whereIn('sm.small_group_id', $ids)));

                return;
            }
            $like = '%'.\App\Support\Lists\ListQuery::likeEscape($v).'%';
            $q->where(fn ($w) => $w
                ->whereExists(fn ($e) => $e->selectRaw('1')->from('people_group_members as gm')->join('people_groups as gg', 'gg.id', '=', 'gm.group_id')->whereColumn('gm.person_id', 'p.id')->where('gg.name', 'like', $like))
                ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('people_small_group_members as sm')->join('people_small_groups as sg', 'sg.id', '=', 'sm.small_group_id')->whereColumn('sm.person_id', 'p.id')->where('sg.name', 'like', $like)));
        };
    }

    /** Kennzahl für Portal: Personen ohne „ehemalig“/„anonymisiert“, nicht gelöscht. */
    public static function activeCount(): int
    {
        return Person::query()->whereIn('status', ['prospect', 'friend', 'member', 'contact'])->count();
    }
}
