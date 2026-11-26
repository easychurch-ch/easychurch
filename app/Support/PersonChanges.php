<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Änderungswünsche von Personen an ihren eigenen Daten (Mein Profil). Die Person trägt Kontakte und Adresse neu ein; die Änderung wird als Antrag
 * gespeichert und erst von Angestellten (Recht people.changes.approve) in die Datenbank übernommen. Wer das Recht selbst hat, übernimmt sofort.
 * Anpassbar sind nur nicht sensible Angaben: E-Mail, Mobil, Telefon und die Adresse. Name, Status u. Ä. ändert das Sekretariat.
 */
class PersonChanges
{
    /** Feld → Bezeichnung */
    public const FIELDS = [
        'email' => 'E-Mail', 'mobile' => 'Mobiltelefon', 'phone' => 'Telefon',
        'street' => 'Strasse', 'street2' => 'Adresszusatz', 'postal_code' => 'PLZ', 'city' => 'Ort', 'country' => 'Land',
    ];

    private const CONTACTS = ['email', 'mobile', 'phone'];

    /** @return object|null Adresszeile (Haushalt vor Person), die gerade gilt */
    private static function addressRow(string $personId): ?object
    {
        $household = DB::table('people_persons')->where('id', $personId)->value('household_id');
        foreach (array_filter([['household_id', $household], ['person_id', $personId]], fn ($c) => $c[1]) as [$col, $id]) {
            $row = DB::table('people_addresses')->where($col, $id)->whereNull('valid_to')->orderByDesc('valid_from')->orderByDesc('created_at')->first();
            if ($row) {
                return $row;
            }
        }

        return null;
    }

    /** Aktuelle Werte der änderbaren Felder. @return array<string, string> */
    public static function current(string $personId): array
    {
        $contacts = DB::table('people_contacts')->where('person_id', $personId)->where('sensitivity', '<>', 'sensitive')->orderByDesc('preferred')->orderBy('created_at')->get();
        $out = [];
        foreach (self::CONTACTS as $t) {
            $out[$t] = (string) ($contacts->firstWhere('type', $t)->value ?? '');
        }
        $a = self::addressRow($personId);
        foreach (['street', 'street2', 'postal_code', 'city', 'country'] as $f) {
            $out[$f] = (string) ($a->{$f} ?? '');
        }

        return $out;
    }

    public static function pending(string $personId): ?object
    {
        $r = DB::table('people_change_requests')->where(['person_id' => $personId, 'status' => 'pending'])->first();
        if ($r) {
            $r->changes = json_decode($r->changes, true) ?: [];
        }

        return $r;
    }

    /**
     * Antrag stellen (ersetzt einen offenen). Wer das Recht zum Bestätigen hat, übernimmt sofort.
     *
     * @return string 'none' (nichts geändert) | 'pending' | 'applied'
     */
    public static function submit(string $personId, User $by, array $input, bool $applyNow): string
    {
        $cur = self::current($personId);
        $changes = [];
        foreach (self::FIELDS as $f => $label) {
            if (array_key_exists($f, $input)) {
                $v = trim((string) $input[$f]);
                if ($f === 'country') {
                    $v = strtoupper($v);
                }
                if ($v !== $cur[$f]) {
                    $changes[$f] = $v;
                }
            }
        }
        DB::table('people_change_requests')->where(['person_id' => $personId, 'status' => 'pending'])->delete();
        if (! $changes) {
            return 'none';
        }
        $id = (string) Str::uuid7();
        DB::table('people_change_requests')->insert(['id' => $id, 'person_id' => $personId, 'requested_by' => $by->id, 'changes' => json_encode($changes), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('people_person', $personId, 'change_requested', ['fields' => ['from' => null, 'to' => implode(', ', array_keys($changes))]], $by->id);
        if ($applyNow) {
            self::approve($id, $by);

            return 'applied';
        }

        return 'pending';
    }

    /** Antrag in die Datenbank übernehmen. */
    public static function approve(string $id, User $by): bool
    {
        $r = DB::table('people_change_requests')->where(['id' => $id, 'status' => 'pending'])->first();
        if (! $r) {
            return false;
        }
        $changes = json_decode($r->changes, true) ?: [];
        $before = self::current($r->person_id);
        DB::transaction(function () use ($r, $changes, $by) {
            foreach (self::CONTACTS as $t) {
                if (! array_key_exists($t, $changes)) {
                    continue;
                }
                $row = DB::table('people_contacts')->where(['person_id' => $r->person_id, 'type' => $t])->where('sensitivity', '<>', 'sensitive')->orderByDesc('preferred')->orderBy('created_at')->first();
                $v = $t === 'email' ? Str::lower($changes[$t]) : $changes[$t];
                if ($v === '') {
                    $row && DB::table('people_contacts')->where('id', $row->id)->delete();
                } elseif ($row) {
                    DB::table('people_contacts')->where('id', $row->id)->update(['value' => $v, 'updated_at' => now()]);
                } else {
                    DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $r->person_id, 'type' => $t, 'value' => $v, 'preferred' => false, 'sensitivity' => 'internal', 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $addr = array_intersect_key($changes, array_flip(['street', 'street2', 'postal_code', 'city', 'country']));
            if ($addr) {
                $row = self::addressRow($r->person_id);
                $addr = array_map(fn ($v) => $v === '' ? null : $v, $addr);
                if ($row) {
                    DB::table('people_addresses')->where('id', $row->id)->update($addr + ['updated_at' => now()]);
                } else {
                    DB::table('people_addresses')->insert($addr + ['id' => (string) Str::uuid7(), 'person_id' => $r->person_id, 'country' => $addr['country'] ?? 'CH', 'valid_from' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            DB::table('people_change_requests')->where('id', $r->id)->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);
        });
        $diff = [];
        foreach ($changes as $f => $v) {
            $diff[$f] = ['from' => $before[$f] ?? '', 'to' => $v];
        }
        Audit::log('people_person', $r->person_id, 'change_approved', $diff, $by->id);

        return true;
    }

    public static function reject(string $id, User $by): bool
    {
        $r = DB::table('people_change_requests')->where(['id' => $id, 'status' => 'pending'])->first();
        if (! $r) {
            return false;
        }
        DB::table('people_change_requests')->where('id', $id)->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log('people_person', $r->person_id, 'change_rejected', ['fields' => ['from' => implode(', ', array_keys(json_decode($r->changes, true) ?: [])), 'to' => null]], $by->id);

        return true;
    }
}
