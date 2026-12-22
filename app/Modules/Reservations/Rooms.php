<?php

namespace App\Modules\Reservations;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Angaben zu einem Raum (reservations_rooms) oder Material (reservations_resources, kind = material): Verantwortliche, Raumordnung, Pläne.
 * «resource_id» in den Tabellen dazu ist die ID des Raums oder des Materials, nie die einer Buchungseinheit (siehe Units).
 * Verantwortlich ist eine Person (mit oder ohne Stellvertretung) oder eine Gruppe bzw. ein Team; das bestimmt, wer Räume verwaltet
 * (reservations.resources). Beschreibung, Raumordnung und Pläne pflegen auch die Verantwortlichen selber. Ob sie bei Buchungen
 * eine E-Mail bekommen, entscheidet jede Person für sich.
 */
class Rooms
{
    public const KINDS = ['rules' => 'Raumordnung', 'plan' => 'Pläne'];

    /** Angaben je Raum oder Material. */
    public const DETAIL_TABLES = ['reservations_resource_owners', 'reservations_resource_muted', 'reservations_resource_files'];

    public const MAX_MB = 10;

    /** Farbe für Räume ohne Buchungseinheit. */
    public const NEUTRAL = '#7a8699';

    private const PHOTO_SIDE = 1800;   // längste Seite gespeicherter Bilder in Pixeln

    private static ?bool $ready = null;

    /** Datenbank-Anpassung vorhanden? (Reservieren soll auch vor dem Update funktionieren.) */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('reservations_resource_owners') && Schema::hasTable('reservations_resource_files') && Units::ready();
    }

    /** Alle Räume, nach Raumnummer sortiert. @return Collection<int, object> */
    public static function all(): Collection
    {
        return Units::sort(DB::table('reservations_rooms')->get());
    }

    /** Bedingung «hat eine gültige verantwortliche Person oder Gruppe»; $id = Spalte mit der Objekt-ID. */
    public static function ownedSql(string $id): string
    {
        return "exists (select 1 from reservations_resource_owners xo left join people_persons xp on xp.id = xo.person_id and xp.deleted_at is null left join people_groups xg on xg.id = xo.group_id
            where xo.resource_id = {$id} and (xp.id is not null or xg.id is not null))";
    }

    /** Räume (auch nicht buchbare) bzw. aktives Material ohne Verantwortliche: Aufgabe für die Verwaltung. */
    public static function withoutOwner(string $kind): int
    {
        if (! self::ready()) {
            return 0;
        }
        $q = $kind === 'room' ? DB::table('reservations_rooms as s') : DB::table('reservations_resources as s')->where('s.kind', 'material')->where('s.is_active', true);

        return $q->whereRaw('not '.self::ownedSql('s.id'))->count();
    }

    /** Räume, deren Name sich nicht sicher aus der Buchungseinheit ergab. */
    public static function withoutName(): int
    {
        return Units::ready() ? DB::table('reservations_rooms')->whereNotNull('name_from')->count() : 0;
    }

    /** Bezeichnung im Protokoll. */
    public static function entity(string $id): string
    {
        return DB::table('reservations_rooms')->where('id', $id)->exists() ? 'reservations_room' : 'reservations_resource';
    }

    /** Eintrag mit Namen: person_id, person, deputy_id, deputy, group_id, group. */
    public static function owner(string $resourceId): ?object
    {
        return self::owners()[$resourceId] ?? null;
    }

    /** Alle Einträge mit gültiger Person oder Gruppe, nach Objekt-ID. @return Collection<string, object> */
    public static function owners(): Collection
    {
        return DB::table('reservations_resource_owners as o')->leftJoin('people_persons as p', fn ($j) => $j->on('p.id', '=', 'o.person_id')->whereNull('p.deleted_at'))
            ->leftJoin('people_persons as d', fn ($j) => $j->on('d.id', '=', 'o.deputy_id')->whereNull('d.deleted_at'))->leftJoin('people_groups as g', 'g.id', '=', 'o.group_id')
            ->where(fn ($w) => $w->whereNotNull('p.id')->orWhereNotNull('g.id'))
            ->get(['o.resource_id', 'p.id as person_id', DB::raw("concat_ws(' ', p.first_name, p.last_name) as person"), 'd.id as deputy_id', DB::raw("concat_ws(' ', d.first_name, d.last_name) as deputy"), 'g.id as group_id', 'g.name as group'])
            ->keyBy('resource_id');
    }

    /** Verantwortliche festlegen: ['person_id' => …, 'deputy_id' => …] oder ['group_id' => …]. */
    public static function setOwner(string $resourceId, array $owner): void
    {
        $new = ['person_id' => $owner['person_id'] ?? null, 'deputy_id' => $owner['deputy_id'] ?? null, 'group_id' => $owner['group_id'] ?? null];
        $old = (array) DB::table('reservations_resource_owners')->where('resource_id', $resourceId)->first(array_keys($new));
        DB::table('reservations_resource_owners')->updateOrInsert(['resource_id' => $resourceId], $new + ['updated_at' => now()] + ($old ? [] : ['created_at' => now()]));
        if ($diff = Audit::diff($old, $new)) {
            Audit::log(self::entity($resourceId), $resourceId, 'owner_changed', $diff);
        }
    }

    /** Alle verantwortlichen Personen (auch jede Person der Gruppe) mit Konto, falls vorhanden. */
    public static function managers(string $resourceId): Collection
    {
        return self::managerQuery()->where('o.resource_id', $resourceId)->orderByRaw('p.id = o.person_id desc')->orderBy('p.last_name')->orderBy('p.first_name')
            ->get(['p.id as person_id', DB::raw('(x.person_id is null) as notify'), 'p.first_name', 'p.last_name', 'u.id as user_id', 'u.email'])
            ->each(fn ($m) => $m->name = trim("{$m->first_name} {$m->last_name}"));
    }

    private static function managerQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('reservations_resource_owners as o')
            ->join('people_persons as p', fn ($j) => $j->on('p.id', '=', 'o.person_id')->orOn('p.id', '=', 'o.deputy_id')
                ->orWhereExists(fn ($q) => $q->from('people_group_members as gm')->whereColumn('gm.group_id', 'o.group_id')->whereColumn('gm.person_id', 'p.id')))
            ->whereNull('p.deleted_at')
            ->leftJoin('reservations_resource_muted as x', fn ($j) => $j->on('x.resource_id', '=', 'o.resource_id')->on('x.person_id', '=', 'p.id'))
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'p.user_id')->whereNull('u.locked_at'));
    }

    /** Eigene E-Mails bei Buchungen ein- oder ausschalten. */
    public static function setNotify(string $resourceId, string $personId, bool $on): void
    {
        $key = ['resource_id' => $resourceId, 'person_id' => $personId];
        $on ? DB::table('reservations_resource_muted')->where($key)->delete() : DB::table('reservations_resource_muted')->insertOrIgnore($key);
    }

    public static function isManager(User $user, string $resourceId): bool
    {
        return self::managerQuery()->where('o.resource_id', $resourceId)->where('u.id', $user->id)->exists();
    }

    /** Beschreibung, Raumordnung und Pläne ändern. */
    public static function canEdit(User $user, string $resourceId): bool
    {
        return Gate::forUser($user)->allows('reservations.resources') || self::isManager($user, $resourceId);
    }

    /** Dateien ohne Inhalt, nach Art. @return Collection<string, Collection> */
    public static function files(string $resourceId): Collection
    {
        return DB::table('reservations_resource_files')->where('resource_id', $resourceId)->orderBy('created_at')->orderBy('id')
            ->get(['id', 'kind', 'title', 'mime', 'size'])->groupBy('kind');
    }

    /** Objekte mit Raumordnung (für den Hinweis beim Reservieren). @return list<string> */
    public static function withRules(): array
    {
        return self::ready() ? DB::table('reservations_resource_files')->where('kind', 'rules')->distinct()->pluck('resource_id')->all() : [];
    }

    /** PDF unverändert, Bilder verkleinert und ohne Aufnahmeort. @return bool false = Datei nicht lesbar */
    public static function addFile(string $resourceId, string $kind, UploadedFile $file, ?string $title, User $user): bool
    {
        $data = (string) $file->getContent();
        $mime = str_starts_with($data, '%PDF-') ? 'application/pdf' : 'image/jpeg';
        if ($mime === 'image/jpeg' && ($data = self::photo($data)) === null) {
            return false;
        }
        $id = (string) Str::uuid7();
        $title = trim((string) $title) ?: (trim(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: self::KINDS[$kind]);
        DB::table('reservations_resource_files')->insert(['id' => $id, 'resource_id' => $resourceId, 'kind' => $kind, 'title' => mb_substr($title, 0, 160), 'mime' => $mime,
            'size' => strlen($data), 'content' => base64_encode($data), 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log(self::entity($resourceId), $resourceId, 'file_added', [$kind => ['from' => null, 'to' => $title]]);

        return true;
    }

    private static function photo(string $data): ?string
    {
        $info = @getimagesizefromstring($data);
        if (! $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 30_000_000) {
            return null;
        }
        if (! function_exists('imagecreatefromstring')) {   // PHP ohne gd: nur, was der Browser schon verkleinert hat
            return $info['mime'] === 'image/jpeg' && max($info[0], $info[1]) <= self::PHOTO_SIDE ? $data : null;
        }
        $src = @imagecreatefromstring($data);
        if (! $src) {
            return null;
        }
        if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($data));
            $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
            $src = $angle ? (imagerotate($src, $angle, 0) ?: $src) : $src;
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $f = min(1, self::PHOTO_SIDE / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $f)), max(1, (int) round($h * $f))];
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($out, null, 86);

        return (string) ob_get_clean();
    }

    /**
     * E-Mail an die Verantwortlichen: eine Buchung ist gültig geworden ($cancelled = false) oder eine gültige fällt weg.
     * Bei einer Buchungseinheit sind das die Verantwortlichen all ihrer Räume. Pro Person eine E-Mail, auch bei mehreren Räumen.
     * Wer es selber gebucht oder ausgelöst hat, bekommt keine.
     *
     * @param  list<string>  $reservationIds  gleiche Zeit und gleicher Zweck
     */
    public static function notify(array $reservationIds, bool $cancelled = false): void
    {
        if (! self::ready() || ! $reservationIds) {
            return;
        }
        $rows = DB::table('reservations_reservations as r')->join('reservations_resources as s', 's.id', '=', 'r.resource_id')->leftJoin('users as cu', 'cu.id', '=', 'r.created_by')
            ->whereIn('r.id', $reservationIds)->where('r.ends_at', '>=', now())->orderBy('s.name')
            ->get(['r.resource_id', 'r.starts_at', 'r.ends_at', 'r.purpose', 'r.contact_name', 'r.created_by', 'r.booked_by_person_id', 'cu.name as account', 's.name', 's.kind']);
        // Raum bzw. Material, an dem die Verantwortung hängt: ID → Name und Buchung
        $parts = Units::roomsOf($rows->pluck('resource_id')->all());
        $objects = $rows->flatMap(fn ($r) => $r->kind === 'room' ? ($parts[$r->resource_id] ?? collect())->map(fn ($m) => (object) ['id' => $m->id, 'name' => $m->name, 'booking' => $r]) : [(object) ['id' => $r->resource_id, 'name' => $r->name, 'booking' => $r]]);
        $people = self::managerQuery()->whereIn('o.resource_id', $objects->pluck('id')->unique())->whereNull('x.person_id')->whereNotNull('u.email')
            ->get(['o.resource_id', 'u.id', 'u.name', 'u.email'])->groupBy('id');
        $site = site_name();
        foreach ($people as $userId => $own) {
            $mine = $objects->whereIn('id', $own->pluck('resource_id'));
            $r = $mine->first()->booking;
            if ((int) $userId === (int) auth()->id() || (int) $userId === (int) ReservationsRepo::ownerId($r)) {
                continue;
            }
            $names = $mine->pluck('booking.name')->unique()->implode(', ');
            $sameDay = substr($r->starts_at, 0, 10) === substr($r->ends_at, 0, 10);
            $when = date_short(substr($r->starts_at, 0, 10)).', '.dt($r->starts_at)->format('H:i').' bis '.($sameDay ? '' : date_short(substr($r->ends_at, 0, 10)).', ').dt($r->ends_at)->format('H:i');
            $body = "Hallo {$own->first()->name}\n\n".($cancelled ? 'Diese Buchung fällt weg:' : 'Diese Buchung ist gültig:')."\n\n{$names}\n{$when}\n"
                .($r->purpose ? "Zweck: {$r->purpose}\n" : '').'Gebucht von: '.(trim((string) $r->contact_name) ?: ($r->account ?: 'unbekannt'))
                ."\n\nDafür bist du verantwortlich:\n".$mine->unique('id')->map(fn ($m) => $m->name.': '.route('rooms.show', $m->id))->implode("\n")
                ."\n\nWillst du diese E-Mails nicht, kannst du sie auf der verlinkten Seite ausschalten.";
            try {
                Mail::raw($body, fn ($m) => $m->to($own->first()->email)->subject(($cancelled ? 'Buchung abgesagt: ' : 'Gebucht: ').Str::limit($names, 80)." ({$site})"));
            } catch (\Throwable $e) {
                report($e);   // die Buchung selber ist gespeichert
            }
        }
    }

    /** Angaben zu Räumen und Material, die es nicht mehr gibt, entfernen; ebenso die Raum-Zuordnung gelöschter Buchungseinheiten. Räume bleiben. */
    public static function forgetMissing(): void
    {
        if (! self::ready()) {
            return;
        }
        DB::table('reservations_resource_rooms')->where(fn ($w) => $w->whereNotIn('resource_id', DB::table('reservations_resources')->select('id'))->orWhereNotIn('room_id', DB::table('reservations_rooms')->select('id')))->delete();
        foreach (self::DETAIL_TABLES as $table) {
            DB::table($table)->whereNotIn('resource_id', DB::table('reservations_rooms')->select('id'))->whereNotIn('resource_id', DB::table('reservations_resources')->where('kind', 'material')->select('id'))->delete();
        }
    }
}
