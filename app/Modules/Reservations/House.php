<?php

namespace App\Modules\Reservations;

use Illuminate\Support\Collection;

/**
 * Räume als Haus: ordnet die reservierbaren Objekte den Stockwerken zu (oben das höchste, unten das Untergeschoss).
 * Das Geschoss steht am Raum (Räume & Material) oder ergibt sich aus der Raumnummer: U… Untergeschoss, E… Erdgeschoss, O… Obergeschoss.
 */
class House
{
    private const PREFIX = ['O' => 'Obergeschoss', 'E' => 'Erdgeschoss', 'U' => 'Untergeschoss'];

    /** Geschoss eines Objekts: erfasst, sonst aus der Raumnummer (z. B. «E12 Saal»), sonst null. */
    public static function floor(object $resource): ?string
    {
        return trim((string) ($resource->floor ?? '')) ?: self::fromName((string) $resource->name);
    }

    public static function fromName(string $name): ?string
    {
        return preg_match('/^([OEU])[\s.\-]?\d/i', trim($name), $m) ? self::PREFIX[strtoupper($m[1])] : null;
    }

    /** Höhe eines Geschosses: 0 = Erdgeschoss, darüber positiv, unter dem Boden negativ; null = kein bekanntes Geschoss (z. B. «Nebengebäude»). */
    public static function level(string $floor): ?int
    {
        $f = mb_strtolower(trim($floor));
        $n = preg_match('/\d+/', $f, $m) ? max(1, (int) $m[0]) : 1;

        return match (true) {
            (bool) preg_match('/untergesch|\bug\b|^-\d|keller/', $f) => -$n,
            (bool) preg_match('/erdgesch|\beg\b|parterre/', $f) => 0,
            (bool) preg_match('/dachgesch|\bdg\b|estrich|dachstock/', $f) => 100,
            (bool) preg_match('/obergesch|\bog\b|stock|etage/', $f) => $n,
            default => null,
        };
    }

    /** Überschrift und Reihenfolge für Räume ohne Stockwerk oder mit eigener Bezeichnung (z. B. «Nebengebäude»). */
    public const NO_FLOOR = 'Ohne Stockwerk';

    /**
     * Räume nach Stockwerk, von oben nach unten. Bezeichnungen ohne bekannte Höhe («Nebengebäude») und Räume ohne Geschoss kommen zuletzt (level null).
     *
     * @param  Collection<int, object>  $rooms
     * @return Collection<int, object{name: string, level: ?int, items: Collection}>
     */
    public static function byFloor(Collection $rooms): Collection
    {
        $level = fn (object $r) => ($f = self::floor($r)) === null ? null : self::level($f);

        return $rooms->groupBy(fn ($r) => $level($r) ?? 'x'.(self::floor($r) ?? self::NO_FLOOR))
            ->map(fn ($items) => (object) ['name' => self::floor($items->first()) ?? self::NO_FLOOR, 'level' => $level($items->first()), 'items' => $items->values()])
            ->sortBy(fn ($f) => $f->level === null ? [1, $f->name === self::NO_FLOOR ? 1 : 0] : [0, -$f->level])->values();
    }

    /**
     * Teilt die Gruppen aus ReservationsRepo::groups() auf: floors = Stockwerke des Hauses (nur Räume), others = Räume ohne Stockwerk und das Material nach Gruppen.
     *
     * @return array{floors: Collection, others: Collection}
     */
    public static function split(Collection $groups): array
    {
        [$in, $out] = self::byFloor($groups->pluck('items')->flatten(1)->filter(fn ($r) => $r->kind === 'room'))->partition(fn ($f) => $f->level !== null);
        $material = $groups->map(fn ($g) => (object) ['name' => $g->name, 'items' => $g->items->filter(fn ($r) => $r->kind !== 'room')->values()])->filter(fn ($g) => $g->items->isNotEmpty());

        return ['floors' => $in->values(), 'others' => $out->concat($material)->values()];
    }
}
