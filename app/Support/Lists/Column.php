<?php

namespace App\Support\Lists;

use Closure;

/**
 * Spalte einer Liste (wie ListColumn in myChurchPortal, ADR-0007): Wert als SQL-Ausdruck,
 * damit Sortierung, Filter und Export in der Datenbank laufen.
 */
final class Column
{
    public const TYPES = ['text', 'select', 'date', 'timestamp', 'number', 'boolean'];

    /**
     * @param  string  $label  Übersetzungsschlüssel (z. B. people.columns.name)
     * @param  string  $sql  SQL-Ausdruck für SELECT, ORDER BY und WHERE
     * @param  array{values: list<string>, labelPrefix: string}|null  $options  für select: Werte und Übersetzungs-Präfix
     * @param  string|null  $permission  nur mit diesem Recht sichtbar, filterbar, exportierbar
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $type,
        public readonly string $sql,
        public readonly ?array $options = null,
        public readonly bool $defaultVisible = true,
        public readonly ?string $permission = null,
        public readonly bool $sortable = true,
        public readonly bool $filterable = true,
        // Bezeichnung und Auswahlwerte sind Klartext statt Übersetzungsschlüssel (Zusatzfelder)
        public readonly bool $raw = false,
        // Eigene Filterbedingung (z. B. Gruppe inkl. Untergruppen): fn (Builder $q, string $wert): void
        public readonly ?Closure $filter = null,
        // Zelle als Link: ['sql' => Ausdruck für den Wert, 'url' => fn (string $wert): string]; ohne Wert kein Link
        public readonly ?array $link = null,
        // Der Filter wird ausserhalb der Filterzeile gesetzt (z. B. Leiste rechts): dort kein Eingabefeld, der Wert bleibt aber erhalten
        public readonly bool $filterOutside = false,
    ) {}

    public function label(): string
    {
        return $this->raw ? $this->label : __($this->label);
    }

    /** Anzeigetext eines Auswahlwerts. */
    public function optionLabel(string $value): string
    {
        return $this->raw || ! $this->options ? $value : __($this->options['labelPrefix'].'.'.$value);
    }

    /** Anzeigetext eines Werts (Auswahl übersetzt, Datum Schweizer Format). */
    public function display(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($this->type) {
            'select' => $this->optionLabel((string) $value),
            'date' => \Illuminate\Support\Carbon::parse($value)->format('d.m.Y'),
            'timestamp' => \Illuminate\Support\Carbon::parse($value)->timezone(config('app.timezone'))->format('d.m.Y H:i'),
            'boolean' => $value ? __('view.yes') : __('view.no'),
            'number' => number_format((float) $value, 0, '.', "'"),
            default => (string) $value,
        };
    }
}
