<?php

namespace App\Support;

use App\Modules\Kool\KoolPeopleMigration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Verknüpfungen zwischen Konten und Personen über eine Migration mit Leeren retten.
 *
 * Konten bleiben beim Leeren stehen, die Verknüpfung steht aber bei der Person und ginge mit ihr verloren. snapshot() merkt sie sich samt der von Hand
 * gesetzten Stufe; restore() sucht die Person nach dem Einlesen über die kOOL-ID, sonst über E-Mail und Name (nur wenn genau eine freie Person passt).
 * Verknüpfte Personen, die kOOL nicht kennt (in easychurch erfasst), werden mit Kontakten und Adressen wieder angelegt.
 * Was nicht passt, bleibt in core_user_links_kept (Administration → Benutzer) und wird bei der nächsten Migration mit Leeren erneut versucht.
 */
class UserLinkKeeper
{
    /** @return list<array<string, mixed>> Personen mit Konto oder mit von Hand gesetzter Stufe */
    public static function snapshot(): array
    {
        $persons = DB::table('people_persons')->where(fn ($w) => $w->whereNotNull('user_id')->orWhere('level', '<>', 'visitor'))->get();
        $koolIds = DB::table('core_external_ids')->where(['source' => KoolPeopleMigration::SOURCE, 'entity' => 'people.person'])->pluck('external_id', 'local_id');
        $contacts = DB::table('people_contacts')->whereIn('person_id', $persons->pluck('id'))->get()->groupBy('person_id');
        $addresses = DB::table('people_addresses')->whereIn('person_id', $persons->pluck('id'))->get()->groupBy('person_id');

        return $persons->map(fn ($p) => [
            'user_id' => $p->user_id, 'person_id' => $p->id, 'kool_id' => isset($koolIds[$p->id]) ? (string) $koolIds[$p->id] : null,
            'first_name' => $p->first_name, 'last_name' => $p->last_name, 'level' => $p->level,
            'emails' => ($contacts[$p->id] ?? collect())->where('type', 'email')->map(fn ($c) => Str::lower(trim((string) $c->value)))->unique()->values()->all(),
            'row' => (array) $p,
            'contacts' => ($contacts[$p->id] ?? collect())->map(fn ($c) => (array) $c)->values()->all(),
            'addresses' => ($addresses[$p->id] ?? collect())->map(fn ($a) => (array) $a)->values()->all(),
        ])->all();
    }

    /** @param list<array<string, mixed>> $snapshot @return list<int> */
    public static function userIds(array $snapshot): array
    {
        return array_values(array_filter(array_column($snapshot, 'user_id')));
    }

    /**
     * @param  list<array<string, mixed>>  $snapshot
     * @return array{restored: int, kept: int, map: array<string, string>} map: frühere Personen-ID → neue, wo sie sich geändert hat
     */
    public static function restore(array $snapshot): array
    {
        $restored = 0;
        $map = [];
        foreach (DB::table('core_user_links_kept')->get() as $k) {
            $snapshot[] = ['emails' => json_decode($k->emails, true) ?: [], 'row' => null] + (array) $k;
        }
        foreach ($snapshot as $item) {
            $uid = $item['user_id'];
            if ($uid && (! DB::table('users')->where('id', $uid)->exists() || DB::table('people_persons')->where('user_id', $uid)->exists())) {
                continue;
            }
            $pid = self::match($item) ?? ($item['row'] && $item['kool_id'] === null ? self::recreate($item) : null);
            if ($pid) {
                DB::table('people_persons')->where('id', $pid)->update(['level' => $item['level']] + ($uid ? ['user_id' => $uid] : []));
                if ($pid !== $item['person_id']) {
                    $map[$item['person_id']] = $pid;
                }
                $restored += $uid ? 1 : 0;
            } elseif ($uid) {
                DB::table('core_user_links_kept')->updateOrInsert(['user_id' => $uid], ['person_id' => $item['person_id'], 'kool_id' => $item['kool_id'],
                    'first_name' => $item['first_name'], 'last_name' => $item['last_name'], 'emails' => json_encode($item['emails']), 'level' => $item['level'], 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('core_user_links_kept')->whereIn('user_id', DB::table('people_persons')->whereNotNull('user_id')->select('user_id'))->delete();

        return ['restored' => $restored, 'kept' => self::kept()->count(), 'map' => $map];
    }

    /** Konten, die nach der Migration noch ohne Person sind. @return Collection<int, object> */
    public static function kept(): Collection
    {
        return DB::table('core_user_links_kept as k')->join('users as u', 'u.id', '=', 'k.user_id')
            ->whereNotIn('k.user_id', DB::table('people_persons')->whereNotNull('user_id')->select('user_id'))
            ->orderBy('u.username')->selectRaw("k.user_id, u.username, concat(k.first_name, ' ', k.last_name) as person_name")->get();
    }

    /** Die freie Person zu einer gemerkten Verknüpfung. @param array<string, mixed> $item */
    private static function match(array $item): ?string
    {
        $free = fn (?string $id) => $id && DB::table('people_persons')->where('id', $id)->whereNull('user_id')->exists() ? $id : null;
        if ($id = $free($item['person_id'])) {
            return $id;
        }
        if ($item['kool_id'] !== null && ($id = $free(DB::table('core_external_ids')->where(['source' => KoolPeopleMigration::SOURCE, 'entity' => 'people.person', 'external_id' => $item['kool_id']])->value('local_id')))) {
            return $id;
        }
        $name = fn ($first, $last) => mb_strtolower(trim((string) $first).' '.trim((string) $last));
        $found = collect($item['emails'])->flatMap(fn ($email) => PersonMatch::byEmail($email))->whereNull('user_id')
            ->filter(fn ($p) => $name($p->first_name, $p->last_name) === $name($item['first_name'], $item['last_name']))->pluck('id')->unique();

        return $found->count() === 1 ? $found->first() : null;
    }

    /** Person, die nur in easychurch erfasst war, mit der gleichen ID wieder anlegen (der Haushalt nur, wenn es ihn noch gibt). @param array<string, mixed> $item */
    private static function recreate(array $item): string
    {
        $row = $item['row'];
        $household = $row['household_id'] && DB::table('people_households')->where('id', $row['household_id'])->exists();
        DB::table('people_persons')->insert(['user_id' => null, 'household_id' => $household ? $row['household_id'] : null, 'household_role' => $household ? $row['household_role'] : null] + $row);
        foreach (['people_contacts' => $item['contacts'], 'people_addresses' => $item['addresses']] as $table => $rows) {
            if ($rows) {
                DB::table($table)->insert($rows);
            }
        }

        return $item['person_id'];
    }
}
