<?php

namespace App\Support\Lists;

use Illuminate\Http\Request;

/**
 * Zustand einer Liste: Suche, Sortierung, Filter pro Spalte, Spalten, Seite, Seitengrösse.
 * Reihenfolge, woher er kommt (wie in myChurchPortal):
 *   Adresse (?q=&sort=&f[…]=&cols=…) → gewählte Ansicht (?view=ID) → zuletzt benutzter Zustand (Session) → Standard.
 * Eine gespeicherte Ansicht ist genau dieser Zustand (ohne Seite).
 */
final class ListState
{
    public const PER_PAGE = [25, 50, 100, 250];

    /** Schlüssel, die einen ausdrücklichen Zustand in der Adresse kennzeichnen. */
    private const KEYS = ['q', 'sort', 'dir', 'f', 'cols', 'page', 'per', 'exp', 'layout'];

    /** Schlüssel im Filter für «bewusst kein Filter»: ohne ihn wäre f leer, fiele aus der Adresse, und der gemerkte Filter (Sitzung, Ansicht) käme zurück. */
    public const NO_FILTER = '-';

    /**
     * @param  array<string, string>  $filter
     * @param  list<string>|null  $columns  null = Standardspalten
     */
    public function __construct(
        public string $q = '',
        public ?string $sort = null,
        public string $dir = 'asc',
        public array $filter = [],
        public ?array $columns = null,
        public int $page = 1,
        public int $perPage = 50,
        public ?string $viewId = null,
        public ?array $export = null,
        public ?string $layout = null,   // «cards» = Karten statt Tabelle (nur Listen mit ListDefinition::$cards)
    ) {}

    public static function fromRequest(Request $request, ListDefinition $def): self
    {
        $sessionKey = 'list.'.$def->id;
        $user = $request->user();
        $input = $request->only(self::KEYS);
        $viewId = null;

        if ($request->boolean('reset')) {
            $request->session()->forget($sessionKey);
            $input = [];
        } else {
            $requested = is_string($request->query('view')) ? ViewStore::visible($def->id, $user, $request->query('view')) : null;
            if ($input !== []) {
                $viewId = $requested?->id;          // Zustand aus der Adresse, Ansicht als Bezug („geändert“)
            } elseif ($requested) {
                $input = (array) json_decode($requested->state, true);
                $viewId = $requested->id;
            } elseif ($request->session()->has($sessionKey)) {
                $input = (array) $request->session()->get($sessionKey);
                $viewId = ViewStore::visible($def->id, $user, $input['view'] ?? null)?->id;
            }
        }

        $state = self::fromInput($input);
        $state->viewId = $viewId;
        $state->remember($request, $def->id);

        return $state;
    }

    /** Zuletzt benutzter Zustand der Liste in dieser Sitzung. */
    public function remember(Request $request, string $listId): void
    {
        $request->session()->put('list.'.$listId, $this->toQuery() + ['view' => $this->viewId]);
    }

    /** Erster Aufruf der Liste in dieser Sitzung, ohne Angaben in der Adresse? Vor fromRequest() fragen. */
    public static function isFresh(Request $request, string $listId): bool
    {
        return ! $request->hasAny([...self::KEYS, 'view', 'reset']) && ! $request->session()->has('list.'.$listId);
    }

    /** Aus Formular-/Adress-/gespeicherten Werten (alle Werte werden geprüft). */
    public static function fromInput(array $input): self
    {
        return new self(
            q: mb_substr(trim((string) ($input['q'] ?? '')), 0, 100),
            sort: is_string($input['sort'] ?? null) && ($input['sort'] ?? '') !== '' ? mb_substr($input['sort'], 0, 60) : null,
            dir: ($input['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            filter: array_filter(array_map(self::filterValue(...), array_slice((array) ($input['f'] ?? []), 0, 60, true)), fn ($v) => $v !== ''),
            columns: self::columnsValue($input['cols'] ?? null),
            page: max(1, (int) ($input['page'] ?? 1)),
            perPage: in_array((int) ($input['per'] ?? 50), self::PER_PAGE, true) ? (int) ($input['per'] ?? 50) : 50,
            export: self::columnsValue($input['exp'] ?? null),
            layout: ($input['layout'] ?? null) === 'cards' ? 'cards' : null,
        );
    }

    /** Formularwerte: Text, Mehrfachauswahl (Array) oder Bereich [from, to] → „von..bis“. */
    private static function filterValue(mixed $v): string
    {
        if (is_array($v) && (array_key_exists('from', $v) || array_key_exists('to', $v))) {
            $from = trim((string) ($v['from'] ?? ''));
            $to = trim((string) ($v['to'] ?? ''));

            return $from === '' && $to === '' ? '' : "{$from}..{$to}";
        }

        return mb_substr(is_array($v) ? implode(',', array_filter(array_map('strval', $v))) : trim((string) $v), 0, 4000);   // lang genug für rund 100 gewählte Gruppen (je 36 Zeichen)
    }

    /** @return list<string>|null */
    private static function columnsValue(mixed $v): ?array
    {
        $list = is_array($v) ? $v : explode(',', (string) $v);
        $list = array_values(array_filter(array_map(fn ($x) => mb_substr((string) $x, 0, 60), $list)));

        return $list ? array_slice($list, 0, 100) : null;
    }

    /** Für Links: aktueller Zustand mit Änderungen (die Ansicht bleibt als Bezug erhalten). @return array<string, mixed> */
    public function toQuery(array $changes = []): array
    {
        $q = array_filter([
            'view' => $this->viewId,
            'q' => $this->q,
            'sort' => $this->sort,
            'dir' => $this->sort ? $this->dir : null,
            'f' => $this->filter ?: null,
            'cols' => $this->columns ? implode(',', $this->columns) : null,
            'page' => $this->page > 1 ? $this->page : null,
            'per' => $this->perPage !== 50 ? $this->perPage : null,
            'exp' => $this->export ? implode(',', $this->export) : null,
            'layout' => $this->layout,
        ], fn ($v) => $v !== null && $v !== '');

        return array_filter(array_replace($q, $changes), fn ($v) => $v !== null && $v !== '');
    }

    /** Für Links: aktueller Zustand ohne alle Filter (Suche, Sortierung und Spalten bleiben). @return array<string, mixed> */
    public function withoutFilters(): array
    {
        return $this->toQuery(['f' => [self::NO_FILTER => ''], 'page' => null]);
    }

    /** Was in einer Ansicht gespeichert wird (ohne Seite und Ansichts-ID). */
    public function toStored(): array
    {
        return array_diff_key($this->toQuery(), ['page' => 1, 'view' => 1]);
    }
}
