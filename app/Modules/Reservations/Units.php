<?php

namespace App\Modules\Reservations;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Buchungseinheiten (reservations_resources, kind = room): was man reserviert. Eine Einheit besteht aus einem oder mehreren Räumen (reservations_rooms),
 * ein Raum kann in mehreren Einheiten vorkommen oder in keiner. Einheiten mit einem gemeinsamen Raum schliessen sich zur gleichen Zeit aus.
 *
 * Verantwortliche, Raumordnung und Pläne (Rooms) gehören zum Raum, beim Material zum Material selber. Wird ein Raum aus einer Einheit abgeleitet,
 * bekommt der erste ihre ID: Links und Angaben von früher bleiben so gültig.
 */
class Units
{
    private static ?bool $ready = null;

    /** Datenbank-Anpassung vorhanden? (Reservieren soll auch vor dem Update funktionieren.) */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('reservations_rooms') && Schema::hasTable('reservations_resource_rooms');
    }

    /**
     * Räume, die im Namen einer Buchungseinheit stecken. sure = der Name steht eindeutig fest, sonst nur die Raumnummer.
     * «E1a Grosser Saal und E1b Foyer» → beide mit Namen; «O01+4 Cafeteria/Küche» → «O01», «O04», weil offen ist, was was ist.
     *
     * @return list<array{name: string, sure: bool}>
     */
    public static function splitName(string $name): array
    {
        $name = trim($name);
        $number = '[OEU][ .\-]?\d+[a-z]?(?![a-z0-9])';
        if (! preg_match("/^{$number}/i", $name)) {
            return [['name' => $name, 'sure' => true]];
        }
        $parts = preg_split("/\s*(?:[+&,\/]|\bund\b)\s*(?={$number})/iu", $name);
        if (count($parts) > 1) {
            $full = array_filter($parts, fn ($p) => preg_match("/^{$number}\s+\S/iu", $p));

            return count($full) === count($parts) ? array_map(fn ($p) => ['name' => trim($p), 'sure' => true], $parts)
                : array_map(fn ($p) => ['name' => self::number($p) ?? trim($p), 'sure' => false], $parts);
        }
        // Kurzform: O01+4, O02+3, E1a+b
        if (preg_match('/^([OEU])[ .\-]?(\d+)([a-z]?)((?:\s*[+&,\/]\s*(?:\d+[a-z]?|[a-z])(?![a-z0-9]))+)/i', $name, $m)) {
            $out = [strtoupper($m[1]).$m[2].strtolower($m[3])];
            foreach (preg_split('/\s*[+&,\/]\s*/', trim($m[4]), -1, PREG_SPLIT_NO_EMPTY) as $p) {
                $out[] = strtoupper($m[1]).(ctype_digit($p[0]) ? str_pad((string) (int) $p, strlen($m[2]), '0', STR_PAD_LEFT).strtolower(ltrim($p, '0..9')) : $m[2].strtolower($p));
            }

            return array_map(fn ($n) => ['name' => $n, 'sure' => false], $out);
        }

        return [['name' => $name, 'sure' => true]];
    }

    /** Raumnummer am Anfang des Namens, wie geschrieben («E1a», «O01»), sonst null. */
    private static function number(string $name): ?string
    {
        return preg_match('/^([OEU])[ .\-]?(\d+[a-z]?)(?![a-z0-9])/i', trim($name), $m) ? strtoupper($m[1]).strtolower($m[2]) : null;
    }

    /** Zum Vergleichen: «O1», «O01» und «o 1» sind derselbe Raum; ohne Nummer zählt der Name. */
    private static function key(string $name): string
    {
        $n = self::number($name);

        return $n === null ? mb_strtolower(trim($name)) : preg_replace('/^([OEU])0+(?=\d)/', '$1', $n);
    }

    /** Nach Raumnummer, unabhängig von führenden Nullen (E1a vor E02), sonst nach Name. */
    public static function sort(Collection $rooms): Collection
    {
        return $rooms->sortBy(fn ($r) => self::key($r->name).' '.mb_strtolower($r->name), SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Buchungseinheiten ohne Raum (Datenbank-Anpassung, neu aus kOOL) auf Räume aufteilen. Gibt es den Raum schon (gleiche Nummer), wird er zugeordnet.
     * Einheiten mit einem einzigen Raum kommen zuerst dran, damit ihr Name gilt.
     */
    public static function ensureRooms(): void
    {
        $units = DB::table('reservations_resources as s')->where('s.kind', 'room')->whereNotExists(fn ($q) => $q->from('reservations_resource_rooms as x')->whereColumn('x.resource_id', 's.id'))
            ->orderBy('s.sort_order')->orderBy('s.name')->get(['s.id', 's.name', 's.floor', 's.capacity', 's.description'])
            ->each(fn ($u) => $u->parts = self::splitName($u->name))->sortBy(fn ($u) => count($u->parts))->values();
        if ($units->isEmpty()) {
            return;
        }
        $known = DB::table('reservations_rooms')->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [self::key((string) $name) => $id])->all();
        foreach ($units as $u) {
            $single = count($u->parts) === 1;
            $ids = [];
            foreach ($u->parts as $p) {
                $key = self::key($p['name']);
                if (! isset($known[$key])) {
                    // Die Angaben der Einheit gehen auf ihre Räume über; die Plätze nur, wenn klar ist, wozu sie gehören
                    $known[$key] = in_array($u->id, $known, true) ? (string) Str::uuid7() : $u->id;
                    DB::table('reservations_rooms')->insert(['id' => $known[$key], 'name' => mb_substr($p['name'], 0, 190), 'floor' => $u->floor, 'capacity' => $single ? $u->capacity : null,
                        'description' => $u->description, 'name_from' => $p['sure'] ? null : $u->name, 'created_at' => now(), 'updated_at' => now()]);
                }
                $ids[] = $known[$key];
            }
            self::carry($u->id, array_values(array_unique($ids)));
            self::setRooms($u->id, $ids);
        }
        Rooms::forgetMissing();
    }

    /** Verantwortliche, ausgeschaltete E-Mails und Dateien einer Einheit an ihre Räume weitergeben. Was der Raum schon hat, bleibt. */
    private static function carry(string $unitId, array $roomIds): void
    {
        foreach (Rooms::DETAIL_TABLES as $table) {
            $rows = DB::table($table)->where('resource_id', $unitId)->get();
            foreach ($rows->isEmpty() ? [] : array_diff($roomIds, [$unitId]) as $roomId) {
                if (! DB::table($table)->where('resource_id', $roomId)->exists()) {
                    foreach ($rows as $row) {
                        DB::table($table)->insert(['resource_id' => $roomId] + (isset($row->id) ? ['id' => (string) Str::uuid7()] : []) + (array) $row);
                    }
                }
            }
        }
    }

    /** Räume einer Einheit festlegen. Das Geschoss der Einheit ist das ihres ersten Raums. @param  list<string>  $roomIds */
    public static function setRooms(string $unitId, array $roomIds): void
    {
        DB::table('reservations_resource_rooms')->where('resource_id', $unitId)->delete();
        DB::table('reservations_resource_rooms')->insert(array_map(fn ($id) => ['resource_id' => $unitId, 'room_id' => $id], array_values(array_unique($roomIds))));
        self::syncFloor([$unitId]);
    }

    /** @param  list<string>  $unitIds */
    public static function syncFloor(array $unitIds): void
    {
        $rooms = self::roomsOf($unitIds);
        foreach ($unitIds as $id) {
            if ($first = ($rooms[$id] ?? collect())->first()) {
                DB::table('reservations_resources')->where('id', $id)->update(['floor' => House::floor($first)]);
            }
        }
    }

    /** Räume nach Einheit, nach Name sortiert. @param  list<string>|null  $unitIds  null = alle @return Collection<string, Collection> */
    public static function roomsOf(?array $unitIds = null): Collection
    {
        return ! self::ready() ? collect() : self::sort(DB::table('reservations_resource_rooms as x')->join('reservations_rooms as m', 'm.id', '=', 'x.room_id')
            ->when($unitIds !== null, fn ($q) => $q->whereIn('x.resource_id', $unitIds))->get(['x.resource_id', 'm.id', 'm.name', 'm.floor', 'm.capacity']))
            ->groupBy('resource_id');
    }

    /**
     * Ergänzt Einheiten um rooms (Collection) und um die Plätze: eigene Angabe, sonst die Summe der Räume, wenn sie bei allen bekannt ist.
     *
     * @param  Collection<int, object>  $units
     */
    public static function withRooms(Collection $units): Collection
    {
        $rooms = self::roomsOf();

        return $units->each(function ($u) use ($rooms) {
            $u->rooms = $rooms[$u->id] ?? collect();
            $u->capacity ??= $u->rooms->isNotEmpty() && $u->rooms->every(fn ($r) => $r->capacity) ? $u->rooms->sum('capacity') : null;
        });
    }

    /** Einheiten nach Raum: id, name, color, is_active. @return Collection<string, Collection> */
    public static function ofRooms(): Collection
    {
        return DB::table('reservations_resource_rooms as x')->join('reservations_resources as s', 's.id', '=', 'x.resource_id')->orderByDesc('s.is_active')->orderBy('s.sort_order')->orderBy('s.name')
            ->get(['x.room_id', 's.id', 's.name', 's.color', 's.is_active'])->groupBy('room_id');
    }

    /**
     * Welche Einheiten sich ausschliessen, weil sie einen Raum gemeinsam haben: ID → IDs, ohne sie selber. Einheiten ohne Überschneidung fehlen.
     *
     * @return array<string, list<string>>
     */
    public static function overlaps(): array
    {
        $out = [];
        foreach (self::ready() ? DB::table('reservations_resource_rooms as a')->join('reservations_resource_rooms as b', fn ($j) => $j->on('b.room_id', '=', 'a.room_id')->on('b.resource_id', '<>', 'a.resource_id'))
            ->distinct()->get(['a.resource_id as a', 'b.resource_id as b']) : [] as $r) {
            $out[$r->a][] = $r->b;
        }

        return $out;
    }

    /** Bestätigte Reservation, die einer Buchung im Weg steht: dieselbe Einheit oder eine mit einem gemeinsamen Raum. @return object|null {resource_id, name} */
    public static function clash(string $unitId, string $start, string $end, ?string $exceptId = null): ?object
    {
        return DB::table('reservations_reservations as r')->join('reservations_resources as s', 's.id', '=', 'r.resource_id')
            ->whereIn('r.resource_id', [$unitId, ...(self::overlaps()[$unitId] ?? [])])->where('r.status', 'confirmed')->when($exceptId, fn ($q) => $q->where('r.id', '<>', $exceptId))
            ->where('r.starts_at', '<', $end)->where('r.ends_at', '>', $start)->orderByRaw('r.resource_id = ? desc', [$unitId])->first(['r.resource_id', 's.name']);
    }

    /** Falsch vorbelegt: Aus der Einheit wird Material. Nur mit höchstens einem Raum, der sonst nirgends vorkommt; seine Angaben gehen mit. @return bool false = geht nicht */
    public static function toMaterial(string $unitId): bool
    {
        $rooms = DB::table('reservations_resource_rooms')->where('resource_id', $unitId)->pluck('room_id');
        $room = $rooms->first();
        if ($rooms->count() > 1 || ($room && DB::table('reservations_resource_rooms')->where('room_id', $room)->count() > 1)) {
            return false;
        }
        if ($room) {
            $r = DB::table('reservations_rooms')->where('id', $room)->first();
            foreach ($room === $unitId ? [] : Rooms::DETAIL_TABLES as $table) {
                DB::table($table)->where('resource_id', $unitId)->delete();
                DB::table($table)->where('resource_id', $room)->update(['resource_id' => $unitId]);
            }
            DB::table('reservations_resources')->where('id', $unitId)->update(['description' => $r?->description]);
            DB::table('reservations_resource_rooms')->where('resource_id', $unitId)->delete();
            DB::table('reservations_rooms')->where('id', $room)->delete();
        }
        DB::table('reservations_resources')->where('id', $unitId)->update(['kind' => 'material', 'floor' => null, 'capacity' => null, 'updated_at' => now()]);

        return true;
    }

    /** Umgekehrt: Aus Material wird eine Buchungseinheit mit ihrem Raum. */
    public static function toRoom(string $id): void
    {
        DB::table('reservations_resources')->where('id', $id)->update(['kind' => 'room', 'updated_at' => now()]);
        self::ensureRooms();
    }
}
