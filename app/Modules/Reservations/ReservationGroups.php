<?php

namespace App\Modules\Reservations;

use App\Models\User;
use App\Modules\People\GroupTree;
use App\Support\GroupAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Gruppen, Teams und Kleingruppen, für die jemand reservieren kann: die eigenen (Mitglied oder Leitung). Wer Reservationen oder
 * Gruppen verwaltet, für andere bucht oder Personen ansehen darf, wählt aus allen. Werte: «group:<id>» bzw. «small:<id>».
 */
class ReservationGroups
{
    /** @return array<string, array<string, string>> Überschrift → [Wert => Name], ohne leere Abschnitte */
    public static function options(User $user): array
    {
        $all = GroupTree::all();
        $active = $all->filter(fn ($g) => $g->is_active);
        $small = DB::table('people_small_groups')->where('is_active', true)->orderBy('name')->pluck('name', 'id');
        $own = self::own($user);

        $label = fn ($g) => implode(' › ', array_column(GroupTree::path($g->id, $all), 1));
        $groups = $active->mapWithKeys(fn ($g) => ["group:{$g->id}" => $label($g)])->sort(SORT_NATURAL | SORT_FLAG_CASE);
        $smalls = $small->mapWithKeys(fn ($name, $id) => ["small:{$id}" => $name]);
        $mine = $groups->union($smalls)->only($own);

        $out = ['Meine Gruppen' => $mine->all()];
        if (Gate::forUser($user)->any(['reservations.manage', 'reservations.behalf', 'people.groups', 'people.read'])) {
            $isTeam = fn ($name, $key) => (bool) $all[substr($key, 6)]->is_team;
            $rest = $groups->except($own);
            $out += ['Teams' => $rest->filter($isTeam)->all(), 'Gruppen' => $rest->reject($isTeam)->all(), 'Kleingruppen' => $smalls->except($own)->all()];
        }

        return array_filter($out);
    }

    /** @return list<string> */
    private static function own(User $user): array
    {
        $pid = DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->value('id');
        $groups = $pid ? DB::table('people_group_members')->where('person_id', $pid)->pluck('group_id')->all() : [];
        $small = $pid ? DB::table('people_small_group_members')->where('person_id', $pid)->pluck('small_group_id')->all() : [];

        return [
            ...array_map(fn ($id) => "group:{$id}", array_unique([...$groups, ...GroupAccess::ledGroups($user)])),
            ...array_map(fn ($id) => "small:{$id}", array_unique($small)),
        ];
    }

    /** Auswahl «Meine» / «Meine Gruppen» in Kalender, Belegungsplan und Liste. */
    public const WHO = ['me', 'groups'];

    public static function hasOwn(User $user): bool
    {
        return self::own($user) !== [];
    }

    /**
     * Bedingung auf reservations_reservations (Alias r): me = «Gebucht von» bin ich (nicht: für jemanden eingetippt), groups = für eine eigene Gruppe, ein eigenes Team oder
     * eine eigene Kleingruppe. Aus kOOL eingelesene Reservationen haben kein Konto; dort zählt die bestätigte E-Mail-Adresse.
     */
    public static function whoSql(?User $user, string $who): string
    {
        if (! $user) {
            return '0 = 1';
        }
        $quote = fn ($v) => DB::connection()->getPdo()->quote((string) $v);
        if ($who === 'me') {
            $mail = $user->email && $user->email_verified_at ? ' or (r.created_by is null and r.contact_email = '.$quote($user->email).')' : '';

            $pid = DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->value('id');
            $booked = $pid ? ' or r.booked_by_person_id = '.$quote($pid) : '';

            return '((r.created_by = '.(int) $user->id.' and r.booked_by_person_id is null)'.$booked.$mail.')';
        }
        $or = [];
        foreach (['group:' => 'r.for_group_id', 'small:' => 'r.for_small_group_id'] as $prefix => $column) {
            $ids = array_map(fn ($v) => $quote(substr($v, 6)), array_filter(self::own($user), fn ($v) => str_starts_with($v, $prefix)));
            if ($ids) {
                $or[] = "{$column} in (".implode(',', $ids).')';
            }
        }

        return $or ? '('.implode(' or ', $or).')' : '0 = 1';
    }

    /** Gewählter Wert → Spalten der Reservation. @return array{for_group_id: ?string, for_small_group_id: ?string} */
    public static function columns(?string $value): array
    {
        [$kind, $id] = array_pad(explode(':', (string) $value, 2), 2, null);

        return ['for_group_id' => $kind === 'group' ? $id : null, 'for_small_group_id' => $kind === 'small' ? $id : null];
    }
}
