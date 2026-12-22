<?php

namespace App\Modules\People;

use App\Support\Impersonation;
use App\Support\Lists\ListState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Auswahl im Gruppenfilter der Personenliste: mehrere Gruppen, je Reiter (Alle, Teams, Kleingruppen) eine eigene Auswahl.
 * Der Filter der Liste enthält immer nur die Auswahl des offenen Reiters. Gemerkt wird pro Konto (users.group_picks), auch über die
 * Anmeldung hinaus; während der Sitzung zählt der Stand der Sitzung.
 */
final class GroupPicks
{
    public const TABS = ['all' => 'Alle', 'teams' => 'Teams', 'small' => 'Kleingruppen'];

    private const SESSION = 'people.group-picks';

    /** @param  array<string, list<string>>  $picks  gewählte Gruppen je Reiter */
    private function __construct(public readonly string $tab, public readonly array $picks, private readonly ListState $state) {}

    /**
     * @param  array<string, list<string>>  $known  vorhandene Gruppen je Reiter
     * @param  bool  $fresh  erster Aufruf der Liste in dieser Sitzung, ohne Angaben in der Adresse: die gemerkte Auswahl gilt wieder
     */
    public static function resolve(Request $request, ListState $state, array $known, bool $fresh = false): self
    {
        $saved = self::load($request);
        $tab = isset(self::TABS[$saved['tab'] ?? '']) ? $saved['tab'] : 'all';
        $picks = [];
        foreach (self::TABS as $key => $label) {
            $picks[$key] = array_values(array_intersect((array) ($saved[$key] ?? []), $known[$key]));   // gelöschte Gruppen fallen weg
        }
        if ($fresh && $picks[$tab]) {
            $state->filter['groups'] = implode(',', $picks[$tab]);
            $state->remember($request, 'people.people');
        }

        $asked = $request->query('gtab');
        $asked = is_string($asked) && isset(self::TABS[$asked]) ? $asked : null;
        $filter = $state->filter['groups'] ?? '';
        $ids = self::ids($filter);
        if ($ids) {
            $tab = self::tabOf($ids, $asked, $picks, $known);
            $picks[$tab] = array_values(array_intersect($ids, $known[$tab]));
            self::save($request, $tab, $picks);
        } else {
            $tab = $asked ?? $tab;
            $picks[$tab] = [];
            // Nur vergessen, wenn jemand den Filter entfernt hat; eine Ansicht oder ein Link ohne Gruppenfilter lässt die gemerkte Auswahl stehen
            $f = (array) $request->query('f');
            if ($asked || $request->boolean('reset') || array_key_exists('groups', $f) || array_key_exists(ListState::NO_FILTER, $f)) {
                self::save($request, $tab, $picks);
            }
        }

        return new self($tab, $picks, $state);
    }

    /** @return array<string, mixed> */
    private static function load(Request $request): array
    {
        return (array) ($request->session()->get(self::SESSION) ?? json_decode((string) $request->user()->group_picks, true));
    }

    private static function save(Request $request, string $tab, array $picks): void
    {
        $new = ['tab' => $tab] + $picks;
        $user = $request->user();
        $request->session()->put(self::SESSION, $new);
        // mit angenommener Identität nichts am fremden Konto ändern; vor der Datenbank-Anpassung gibt es die Spalte noch nicht
        if (Impersonation::active() || ! array_key_exists('group_picks', $user->getAttributes()) || json_decode((string) $user->group_picks, true) == $new) {
            return;
        }
        DB::table('users')->where('id', $user->id)->update(['group_picks' => json_encode($new)]);
    }

    /** Gruppen-IDs eines Filterwerts (leer bei einer Textsuche nach dem Gruppennamen). @return list<string> */
    public static function ids(string $filter): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $filter)), fn ($x) => Str::isUuid($x))));
    }

    /** Reiter einer Auswahl: angeklickter Reiter, sonst der mit genau dieser Auswahl, sonst aus den Gruppen abgeleitet (Links, Ansichten). */
    private static function tabOf(array $ids, ?string $asked, array $picks, array $known): string
    {
        $in = fn (string $tab) => array_intersect($ids, $known[$tab]) !== [] && array_diff($ids, $known[$tab]) === [];
        if ($asked && $in($asked)) {
            return $asked;
        }
        foreach ($picks as $tab => $picked) {
            if ($picked && ! array_diff($picked, $ids) && ! array_diff($ids, $picked)) {
                return $tab;
            }
        }

        return $in('teams') ? 'teams' : ($in('small') ? 'small' : 'all');
    }

    public function has(string $tab, string $id): bool
    {
        return in_array($id, $this->picks[$tab], true);
    }

    /** Link, der eine Gruppe in ihrem Reiter dazunimmt oder wieder wegnimmt. */
    public function toggle(string $tab, string $id): string
    {
        $picked = $this->picks[$tab];

        return $this->url($this->has($tab, $id) ? array_values(array_diff($picked, [$id])) : [...$picked, $id], ['gtab' => $tab]);
    }

    /** Reiter öffnen: Seine Auswahl gilt; hat er keine, zeigt die Liste alle Personen. */
    public function open(string $tab): string
    {
        return $this->url($this->picks[$tab], ['gtab' => $tab]);
    }

    /** Auswahl des offenen Reiters entfernen; die anderen Reiter behalten ihre. */
    public function clear(): string
    {
        return $this->url([], ['gtab' => $this->tab]);
    }

    /** Nur nach dieser Gruppe filtern. */
    public function only(string $id): string
    {
        return $this->url([$id]);
    }

    /** Leerer Wert statt weglassen: sonst wäre die Adresse ohne Angaben und die Liste nähme den gemerkten Filter wieder auf. */
    private function url(array $ids, array $extra = []): string
    {
        return route('people.index', $this->state->toQuery(['f' => array_merge($this->state->filter, ['groups' => implode(',', $ids)]), 'page' => null]) + $extra);
    }
}
