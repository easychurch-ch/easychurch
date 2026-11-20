<?php

namespace App\Support\Import;

/**
 * Importziel (ADR-0008, wie ImportTarget in myChurchPortal). Module melden ihre Ziele in config/import.php an.
 * Werte kommen bereits umgewandelt (Datum ISO, Zahl, bool, Verweis = lokale ID); null = leer = nicht ändern.
 */
abstract class Target
{
    /** `<modul>.<objekt>`, z. B. people.person */
    abstract public function entity(): string;

    /** Übersetzungsschlüssel */
    abstract public function label(): string;

    /** Recht, um diese Entität zu importieren (zusätzlich zu admin.import) */
    abstract public function permission(): string;

    /**
     * @return list<array{key: string, label: string, type: string, required?: bool, options?: list<string>, ref?: string}>
     *                                                                                                                   type: text, number, date, boolean, select, ref
     */
    abstract public function fields(): array;

    /** Entität der Zusatzfelder (cf.<key> im Satzformat) oder null */
    public function customFields(): ?string
    {
        return null;
    }

    /** Bestehenden Datensatz anhand von Feldwerten finden (Abgleich ohne Fremd-ID). */
    public function find(array $values, array $keys): ?string
    {
        return null;
    }

    abstract public function create(array $values, Context $ctx): string;

    /** Ändert und gibt die vorherigen Werte der geänderten Felder zurück (für Rückgängig). */
    abstract public function update(string $id, array $values, Context $ctx): array;

    /** Rückgängig: angelegten Datensatz entfernen. */
    abstract public function remove(string $id): void;

    /** Rückgängig: vorherige Werte zurückschreiben. */
    abstract public function restore(string $id, array $previous): void;

    public function field(string $key): ?array
    {
        foreach ($this->fields() as $f) {
            if ($f['key'] === $key) {
                return $f;
            }
        }

        return null;
    }

    /** Nur gesetzte Werte (null = leer = nicht ändern). */
    protected static function given(array $v, array $keys): array
    {
        return array_filter(array_intersect_key($v, array_flip($keys)), fn ($x) => $x !== null);
    }

    /** Geänderte Felder: [vorherige Werte, zu setzende Werte]. */
    protected static function changed(object|array $current, array $next): array
    {
        $current = (array) $current;
        $previous = [];
        $set = [];
        foreach ($next as $k => $v) {
            $cur = $current[$k] ?? null;
            if ((is_bool($v) ? (int) $v : $v) != $cur || ($cur === null) !== ($v === null)) {
                $previous[$k] = $cur;
                $set[$k] = $v;
            }
        }

        return [$previous, $set];
    }
}
