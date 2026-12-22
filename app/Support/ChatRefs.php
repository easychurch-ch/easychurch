<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Verweise mit # im Austausch: Teams, Gruppen, Kleingruppen, Räume und Material. Ein Verweis ist nur ein Link, niemand wird benachrichtigt.
 * Zur Auswahl steht, was die schreibende Person selbst sieht. Wer liest und die Seite nicht öffnen darf, sieht nur den Namen ohne Link.
 */
class ChatRefs
{
    private const MAX = 20;

    /** Art => [Tabelle, Route]. room = einzelner Raum, auch nicht buchbar; resource = Material (Buchungseinheiten werden nicht verlinkt). */
    private const KINDS = [
        'group' => ['people_groups', 'people.groups.show'],
        'small' => ['people_small_groups', 'people.small.show'],
        'room' => ['reservations_rooms', 'rooms.show'],
        'resource' => ['reservations_resources', 'rooms.show'],
    ];

    /** Vorschläge zum Suchtext. @return list<array{id: string, name: string, hint: string}> */
    public static function search(User $user, string $q): array
    {
        $like = addcslashes($q, '%_\\');
        $rows = collect();
        foreach (array_keys(self::KINDS) as $kind) {
            $rows = $rows->concat(self::visible($user, $kind)->when($kind !== 'room', fn ($w) => $w->where('t.is_active', true))->where('t.name', 'like', "%{$like}%")
                ->orderByRaw('t.name like ? desc', ["{$like}%"])->orderBy('t.name')->limit(10)->get()
                ->map(fn ($r) => ['id' => $kind.':'.$r->id, 'name' => $r->name, 'hint' => self::label($kind, $r).(($r->parent ?? null) ? ' · '.$r->parent : '')]));
        }
        $starts = fn (array $r) => str_starts_with(mb_strtolower($r['name']), mb_strtolower($q)) ? 0 : 1;

        return $rows->sort(fn ($a, $b) => [$starts($a), $a['name']] <=> [$starts($b), $b['name']])->take(10)->values()->all();
    }

    /**
     * Mitgeschickte Verweise prüfen: Die Person sieht das Ziel, und «#Name» steht im Text.
     *
     * @param  list<mixed>  $refs  «art:id»
     * @return list<array{k: string, id: string, n: string}>
     */
    public static function clean(User $user, string $body, array $refs): array
    {
        $ids = [];
        foreach (array_slice(array_unique(array_filter($refs, 'is_string')), 0, self::MAX) as $ref) {
            [$kind, $id] = explode(':', $ref, 2) + [1 => ''];
            if (isset(self::KINDS[$kind])) {
                $ids[$kind][] = $id;
            }
        }
        $out = [];
        foreach ($ids as $kind => $list) {
            foreach (self::visible($user, $kind)->whereIn('t.id', $list)->get() as $r) {
                if (str_contains($body, '#'.$r->name)) {
                    $out[] = ['k' => $kind, 'id' => $r->id, 'n' => $r->name];
                }
            }
        }

        return $out;
    }

    /** Für die Spalte refs. */
    public static function encode(array $refs): ?string
    {
        return $refs ? json_encode($refs, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null;
    }

    /**
     * Verweise mehrerer Beiträge für die lesende Person auflösen.
     *
     * @param  iterable<string, ?string>  $json  Beitrag => Spalte refs
     * @return array<string, list<array{name: string, url: ?string, title: string}>>
     */
    public static function links(User $user, iterable $json): array
    {
        $refs = [];
        $ids = [];
        foreach ($json as $message => $value) {
            foreach ($value ? (json_decode($value, true) ?: []) : [] as $r) {
                if (isset(self::KINDS[$r['k'] ?? ''])) {
                    $refs[$message][] = $r;
                    $ids[$r['k']][$r['id']] = true;
                }
            }
        }
        $found = [];
        foreach ($ids as $kind => $list) {
            $found[$kind] = DB::table(self::KINDS[$kind][0])->whereIn('id', array_keys($list))->get()->keyBy('id');
        }

        return array_map(fn (array $list) => array_map(function (array $r) use ($user, $found) {
            $row = $found[$r['k']][$r['id']] ?? null;
            $open = $row && self::opens($user, $r['k'], $r['id']);

            return ['name' => $r['n'], 'url' => $open ? route(self::KINDS[$r['k']][1], $r['id']) : null,
                'title' => $row ? self::label($r['k'], $row).($open ? ' öffnen' : ' (für dich nicht einsehbar)') : 'Gibt es nicht mehr'];
        }, $list), $refs);
    }

    /** Darf die Person die Seite öffnen? Gleiche Regeln wie die Seiten selbst. */
    private static function opens(User $user, string $kind, string $id): bool
    {
        return match ($kind) {
            'room', 'resource' => ! $user->isVisitor(),
            'group' => $user->hasTier('staff') && (Gate::forUser($user)->allows('people.read') || GroupAccess::leadsGroup($user, $id)),
            'small' => $user->hasTier('staff') && (Gate::forUser($user)->allows('people.read') || GroupAccess::leadsSmall($user, $id)),
        };
    }

    /** Was die Person verlinken kann: alles mit Leserecht, sonst geleitete Gruppen und jene, in denen sie Mitglied ist. */
    private static function visible(User $user, string $kind): \Illuminate\Database\Query\Builder
    {
        if ($kind === 'room' || $kind === 'resource') {
            return DB::table(self::KINDS[$kind][0].' as t')->select('t.id', 't.name')->when($kind === 'resource', fn ($w) => $w->where('t.kind', 'material'))->when($user->isVisitor(), fn ($w) => $w->whereRaw('1 = 0'));
        }
        $q = $kind === 'group'
            ? DB::table('people_groups as t')->leftJoin('people_groups as p', 'p.id', '=', 't.parent_id')->select('t.id', 't.name', 't.is_team', 'p.name as parent')
            : DB::table('people_small_groups as t')->select('t.id', 't.name');
        if ($user->hasTier('staff') && Gate::forUser($user)->allows('people.read')) {
            return $q;
        }
        [$led, $members, $column] = $kind === 'group' ? [GroupAccess::ledGroups($user), 'people_group_members', 'group_id'] : [GroupAccess::ledSmallGroups($user), 'people_small_group_members', 'small_group_id'];

        return $q->where(fn ($w) => $w->whereIn('t.id', $led)->orWhereIn('t.id', fn ($s) => $s->from("{$members} as gm")
            ->join('people_persons as pp', 'pp.id', '=', 'gm.person_id')->where('pp.user_id', $user->id)->whereNull('pp.deleted_at')->select("gm.{$column}")));
    }

    private static function label(string $kind, object $row): string
    {
        return match ($kind) {
            'group' => $row->is_team ? 'Team' : 'Gruppe',
            'small' => 'Kleingruppe',
            'room' => 'Raum',
            'resource' => 'Material',
        };
    }
}
