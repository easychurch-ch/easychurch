<?php

namespace App\Support\Lists;

use Illuminate\Http\Request;

/**
 * Zustand einer Liste aus der Adresse (?q=&sort=&dir=&f[spalte]=&cols=&page=&per=).
 * Ohne Angaben in der Adresse gilt der zuletzt benutzte Zustand dieser Liste (Session).
 */
final class ListState
{
    public const PER_PAGE = [25, 50, 100, 250];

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
    ) {}

    public static function fromRequest(Request $request, ListDefinition $def): self
    {
        $keys = ['q', 'sort', 'dir', 'f', 'cols', 'page', 'per'];
        $sessionKey = 'list.'.$def->id;
        $input = $request->only($keys);
        if ($request->boolean('reset')) {
            $request->session()->forget($sessionKey);
            $input = [];
        } elseif ($input === [] && $request->session()->has($sessionKey)) {
            $input = $request->session()->get($sessionKey);
        }

        $state = new self(
            q: mb_substr(trim((string) ($input['q'] ?? '')), 0, 100),
            sort: is_string($input['sort'] ?? null) ? $input['sort'] : null,
            dir: ($input['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            filter: array_filter(array_map(self::filterValue(...), (array) ($input['f'] ?? [])), fn ($v) => $v !== ''),
            columns: self::columnsValue($input['cols'] ?? null),
            page: max(1, (int) ($input['page'] ?? 1)),
            perPage: in_array((int) ($input['per'] ?? 50), self::PER_PAGE, true) ? (int) ($input['per'] ?? 50) : 50,
        );
        $request->session()->put($sessionKey, $state->toQuery());

        return $state;
    }

    /** Formularwerte: Text, Mehrfachauswahl (Array) oder Bereich [from, to] → „von..bis“. */
    private static function filterValue(mixed $v): string
    {
        if (is_array($v) && (array_key_exists('from', $v) || array_key_exists('to', $v))) {
            $from = trim((string) ($v['from'] ?? ''));
            $to = trim((string) ($v['to'] ?? ''));

            return $from === '' && $to === '' ? '' : "{$from}..{$to}";
        }

        return is_array($v) ? implode(',', array_filter(array_map('strval', $v))) : trim((string) $v);
    }

    /** @return list<string>|null */
    private static function columnsValue(mixed $v): ?array
    {
        $list = is_array($v) ? $v : explode(',', (string) $v);
        $list = array_values(array_filter(array_map('strval', $list)));

        return $list ?: null;
    }

    /** Für Links: aktueller Zustand mit Änderungen. @return array<string, mixed> */
    public function toQuery(array $changes = []): array
    {
        $q = array_filter([
            'q' => $this->q,
            'sort' => $this->sort,
            'dir' => $this->sort ? $this->dir : null,
            'f' => $this->filter ?: null,
            'cols' => $this->columns ? implode(',', $this->columns) : null,
            'page' => $this->page > 1 ? $this->page : null,
            'per' => $this->perPage !== 50 ? $this->perPage : null,
        ], fn ($v) => $v !== null && $v !== '');

        return array_filter(array_replace($q, $changes), fn ($v) => $v !== null && $v !== '');
    }
}
