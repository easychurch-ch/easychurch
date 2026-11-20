<?php

namespace App\Support\Lists;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Führt eine Liste aus: Rechte je Spalte, Suche, Filter pro Spalte, Sortierung, Seiten, CSV-Export.
 */
final class ListQuery
{
    public const EXPORT_MAX = 20000;

    /** @var list<Column> */
    public readonly array $allowed;

    /** @var list<Column> */
    public readonly array $visible;

    public function __construct(public readonly ListDefinition $def, public readonly ListState $state, public readonly ?User $user)
    {
        $columns = $def->columns;
        if ($def->extensible) {
            // Zusatzfelder als weitere Spalten (ADR-0009)
            $columns = [...$columns, ...\App\Support\CustomFields\CustomFields::columns($def->extensible['entity'], $def->extensible['idSql'], $user)];
        }
        $this->allowed = array_values(array_filter($columns, fn (Column $c) => ! $c->permission || Permissions::can($user, $c->permission)));
        $wanted = $state->columns;
        $visible = $wanted
            ? array_values(array_filter(array_map(fn ($k) => $this->find($k), $wanted)))
            : array_values(array_filter($this->allowed, fn (Column $c) => $c->defaultVisible));
        $this->visible = $visible ?: array_values(array_filter($this->allowed, fn (Column $c) => $c->defaultVisible));
    }

    /** Anzahl aktiver Spaltenfilter (nur auf erlaubte Spalten). */
    public function activeFilters(): int
    {
        return count(array_filter(array_keys($this->state->filter), fn ($k) => $this->find($k)?->filterable));
    }

    /**
     * Zustand, wie er in einer Ansicht gespeichert wird: nur erlaubte Spalten/Filter, Spalten ausdrücklich (auch die Standardspalten),
     * damit eine spätere Änderung der Standardspalten gespeicherte Ansichten nicht verschiebt.
     */
    public function storable(): array
    {
        return [
            'q' => $this->state->q ?: null,
            'sort' => $this->sortColumn()->key, 'dir' => $this->sortDir(),
            'f' => array_filter($this->state->filter, fn ($v, $k) => $this->find($k)?->filterable, ARRAY_FILTER_USE_BOTH) ?: null,
            'cols' => implode(',', array_map(fn (Column $c) => $c->key, $this->visible)),
            'per' => $this->state->perPage !== 50 ? $this->state->perPage : null,
        ];
    }

    /** Vergleichbarer Fingerabdruck eines gespeicherten oder aktuellen Zustands (ohne Seite). */
    public static function signature(array $stored): string
    {
        $f = (array) ($stored['f'] ?? []);
        ksort($f);

        return json_encode([(string) ($stored['q'] ?? ''), (string) ($stored['sort'] ?? ''), (string) ($stored['dir'] ?? 'asc'), $f, (string) ($stored['cols'] ?? ''), (int) ($stored['per'] ?? 50)]);
    }

    /** Weicht der aktuelle Zustand von der gewählten Ansicht ab? */
    public function dirty(?object $view): bool
    {
        return $view !== null && self::signature($this->storable()) !== self::signature((array) json_decode($view->state, true));
    }

    public function find(string $key): ?Column
    {
        foreach ($this->allowed as $c) {
            if ($c->key === $key) {
                return $c;
            }
        }

        return null;
    }

    public function sortColumn(): Column
    {
        $c = $this->state->sort ? $this->find($this->state->sort) : null;

        return $c && $c->sortable ? $c : ($this->find($this->def->defaultSort) ?? $this->allowed[0]);
    }

    public function sortDir(): string
    {
        return $this->state->sort && $this->find($this->state->sort) ? $this->state->dir : $this->def->defaultDir;
    }

    /** Abfrage mit Bedingungen (ohne Select, Sortierung, Seiten). */
    public function filtered(): Builder
    {
        $q = ($this->def->source)();
        if ($this->def->base) {
            ($this->def->base)($q, $this->state);
        }
        if ($this->state->q !== '' && $this->def->search) {
            ($this->def->search)($q, self::likeEscape($this->state->q));
        }
        foreach ($this->state->filter as $key => $value) {
            $c = $this->find($key);
            if ($c && $c->filterable) {
                self::applyFilter($q, $c, $value);
            }
        }

        return $q;
    }

    /** @param list<Column> $columns */
    private function select(Builder $q, array $columns): Builder
    {
        $q->selectRaw($this->def->idSql.' as __id');
        foreach ($columns as $c) {
            $q->selectRaw("({$c->sql}) as `{$c->key}`");
        }
        $sort = $this->sortColumn();
        $dir = $this->sortDir() === 'desc' ? 'desc' : 'asc';
        // Leere Werte immer zuletzt, dann stabil nach ID
        $q->orderByRaw("({$sort->sql}) is null")->orderByRaw("({$sort->sql}) {$dir}")->orderByRaw($this->def->idSql);

        return $q;
    }

    /** @return array{rows: list<object>, total: int, page: int, pages: int, from: int, to: int} */
    public function page(): array
    {
        $total = $this->filtered()->count(DB::raw('distinct '.$this->def->idSql));
        $per = $this->state->perPage;
        $pages = max(1, (int) ceil($total / $per));
        $page = min($this->state->page, $pages);
        $rows = $this->select($this->filtered(), $this->visible)->offset(($page - 1) * $per)->limit($per)->get()->all();

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'from' => $total ? ($page - 1) * $per + 1 : 0,
            'to' => min($total, $page * $per),
        ];
    }

    /** CSV (Semikolon, UTF-8 mit BOM – öffnet sich direkt in Excel) mit den sichtbaren Spalten. */
    public function exportCsv(string $filename): StreamedResponse
    {
        $columns = $this->visible;
        $rows = $this->select($this->filtered(), $columns)->limit(self::EXPORT_MAX)->cursor();

        return response()->streamDownload(function () use ($columns, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (Column $c) => $c->label(), $columns), ';');
            foreach ($rows as $r) {
                fputcsv($out, array_map(fn (Column $c) => $c->display($r->{$c->key} ?? null), $columns), ';');
            }
            fclose($out);
        }, $filename.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function likeEscape(string $v): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v);
    }

    /** Filter einer Spalte; ungültige Werte werden ignoriert. */
    public static function applyFilter(Builder $q, Column $c, string $value): void
    {
        $v = trim($value);
        if ($v === '') {
            return;
        }
        switch ($c->type) {
            case 'text':
                $q->whereRaw("({$c->sql}) like ?", ['%'.self::likeEscape($v).'%']);
                break;
            case 'select':
                $values = array_values(array_filter(explode(',', $v), fn ($w) => ! $c->options || in_array($w, $c->options['values'], true)));
                if ($values) {
                    $q->whereRaw("({$c->sql}) in (".implode(',', array_fill(0, count($values), '?')).')', $values);
                }
                break;
            case 'boolean':
                if ($v === '1' || $v === '0') {
                    $q->whereRaw("coalesce(({$c->sql}), 0) = ?", [(int) $v]);
                }
                break;
            case 'date':
            case 'timestamp':
            case 'number':
                // „von..bis“, eine Seite darf leer sein
                [$from, $to] = array_pad(explode('..', $v, 2), 2, '');
                $cast = $c->type === 'number' ? fn ($x) => is_numeric($x) ? (float) $x : null
                    : fn ($x) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $x) ? $x : null;
                if (($f = $cast(trim($from))) !== null) {
                    $q->whereRaw("({$c->sql}) >= ?", [$f]);
                }
                if (($t = $cast(trim($to))) !== null) {
                    $c->type === 'timestamp'
                        ? $q->whereRaw("({$c->sql}) < date_add(?, interval 1 day)", [$t])
                        : $q->whereRaw("({$c->sql}) <= ?", [$t]);
                }
                break;
        }
    }
}
