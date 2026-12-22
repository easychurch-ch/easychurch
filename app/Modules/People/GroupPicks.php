<?php

namespace App\Modules\People;

use App\Support\Lists\ListState;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Auswahl im Gruppenfilter der Personenliste: mehrere Gruppen, aber nur aus einem Bereich (Alle, Teams, Kleingruppen).
 * Der Filter der Liste enthält immer nur die Auswahl des geltenden Bereichs; die Auswahl der anderen Bereiche merkt sich die Sitzung,
 * damit sie beim Zurückwechseln wieder da ist.
 */
final class GroupPicks
{
    public const TABS = ['all' => 'Alle', 'teams' => 'Teams', 'small' => 'Kleingruppen'];

    private const SESSION = 'people.group-picks';

    /** @param  array<string, list<string>>  $picks  gewählte Gruppen je Bereich */
    private function __construct(public readonly string $tab, public readonly array $picks, private readonly ListState $state) {}

    /** @param  array<string, list<string>>  $known  vorhandene Gruppen je Bereich */
    public static function resolve(Request $request, ListState $state, array $known): self
    {
        $saved = $request->boolean('reset') ? [] : (array) $request->session()->get(self::SESSION, []);
        $picks = [];
        foreach (self::TABS as $key => $label) {
            $picks[$key] = array_values(array_intersect((array) ($saved[$key] ?? []), $known[$key]));   // gelöschte Gruppen fallen weg
        }
        $tab = isset(self::TABS[$saved['tab'] ?? '']) ? $saved['tab'] : 'all';
        $asked = $request->query('gtab');
        $asked = is_string($asked) && isset(self::TABS[$asked]) ? $asked : null;

        $filter = $state->filter['groups'] ?? '';
        $ids = self::ids($filter);
        if ($ids) {
            $tab = self::tabOf($ids, $asked, $picks, $known);
            $picks[$tab] = array_values(array_intersect($ids, $known[$tab]));
        } elseif ($filter === '') {
            $tab = $asked ?? $tab;
            $picks[$tab] = [];
        }
        if ($request->query('gclear')) {
            $picks = array_fill_keys(array_keys(self::TABS), []);
        }
        $request->session()->put(self::SESSION, $picks + ['tab' => $tab]);

        return new self($tab, $picks, $state);
    }

    /** Gruppen-IDs eines Filterwerts (leer bei einer Textsuche nach dem Gruppennamen). @return list<string> */
    public static function ids(string $filter): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $filter)), fn ($x) => Str::isUuid($x))));
    }

    /** Bereich einer Auswahl: angeklickter Bereich, sonst der mit genau dieser Auswahl, sonst aus den Gruppen abgeleitet (Links, Ansichten). */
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

    /** Link, der eine Gruppe in ihrem Bereich dazunimmt oder wieder wegnimmt. */
    public function toggle(string $tab, string $id): string
    {
        $picked = $this->picks[$tab];

        return $this->url($this->has($tab, $id) ? array_values(array_diff($picked, [$id])) : [...$picked, $id], ['gtab' => $tab]);
    }

    /** Beim Wechsel in einen Bereich mit gemerkter Auswahl gilt diese wieder; sonst null (die Liste bleibt bis zum ersten Klick). */
    public function restore(string $tab): ?string
    {
        return $tab !== $this->tab && $this->picks[$tab] ? $this->url($this->picks[$tab], ['gtab' => $tab]) : null;
    }

    /** Gruppenfilter ganz entfernen, auch die gemerkte Auswahl der anderen Bereiche. */
    public function clear(): string
    {
        return $this->url([], ['gclear' => 1]);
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
