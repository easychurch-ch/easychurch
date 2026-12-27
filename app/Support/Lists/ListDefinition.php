<?php

namespace App\Support\Lists;

use Closure;
use Illuminate\Database\Query\Builder;

/**
 * Beschreibung einer Liste: Quelle, Spalten, Suche, Standard-Sortierung, Rechte.
 * Der Kern (ListQuery) übernimmt Sortierung, Filter pro Spalte, Seiten und Export.
 */
final class ListDefinition
{
    /**
     * @param  string  $id  eindeutig `<modul>.<liste>` – Schlüssel für gemerkte Ansichten, nie umbenennen
     * @param  Closure(): Builder  $source  Abfrage mit Joins (ohne Select)
     * @param  string  $idSql  eindeutiger Schlüssel der Zeile
     * @param  list<Column>  $columns
     * @param  (Closure(Builder, ListState): void)|null  $base  immer geltende Bedingung
     * @param  (Closure(Builder, string): void)|null  $search  Freitextsuche
     * @param  (Closure(object): ?string)|null  $rowUrl  Link der Zeile (z. B. Detailseite)
     */
    public function __construct(
        public readonly string $id,
        public readonly string|array $permission,
        public readonly Closure $source,
        public readonly string $idSql,
        public readonly array $columns,
        public readonly string $defaultSort,
        public readonly string $defaultDir = 'asc',
        public readonly ?Closure $base = null,
        public readonly ?Closure $search = null,
        public readonly ?Closure $rowUrl = null,
        public readonly string|array|null $exportPermission = null,
        public readonly ?string $exportRoute = null,
        // Knopf am Zeilenende, z. B. „Wiederherstellen“: fn ($row) => ['label' => …, 'url' => …] (POST)
        public readonly ?Closure $rowAction = null,
        // Zusatzfelder dieser Entität als Spalten: ['entity' => 'people.person', 'idSql' => 'p.id']
        public readonly ?array $extensible = null,
        // Drei-Punkte-Menü am Zeilenende: fn (array $rows): array<id, list<array{label: string, value: string}>> (Werte zum Kopieren)
        public readonly ?Closure $rowMenu = null,
        // «Als E-Mail-Adressliste» im Export-Menü: Route, die {text: "a@x;b@y"} liefert
        public readonly ?string $emailExportRoute = null,
        // Mehrfachauswahl: fn (): list<array{label: string, url: string, value?: string, class?: string, confirm?: string}>
        // Knöpfe senden per POST ids[] (und action = value); «:n» in confirm wird zur Anzahl. Keine Knöpfe = keine Auswahl.
        public readonly ?Closure $bulk = null,
        // Profilbild vor der ersten Spalte: fn ($row): ?HtmlString (siehe App\Support\Avatar)
        public readonly ?Closure $avatar = null,
        // Aufklappbare Zeilen: fn (array $rows): array<id, Htmlable>; Zeilen ohne Eintrag lassen sich nicht aufklappen
        public readonly ?Closure $details = null,
        // Kartenansicht zum Umschalten: fn (array $rows): array<id, Htmlable>, eine Karte je Zeile
        public readonly ?Closure $cards = null,
    ) {}

    public function column(string $key): ?Column
    {
        foreach ($this->columns as $c) {
            if ($c->key === $key) {
                return $c;
            }
        }

        return null;
    }
}
