<?php

namespace App\Modules\Kool;

use Illuminate\Database\ConnectionInterface;
use App\Support\SmallGroupLeaderGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * kOOL → easychurch, Termine, Reservationen und Dienstplan (wie KoolPeopleMigration, wiederholbar über core_external_ids).
 * ko_eventgruppen → events_groups, ko_event → events_events, ko_resgruppen/ko_resitem → reservations_*,
 * ko_reservation (bestätigt) und ko_reservation_mod (Anfragen) → reservations_reservations,
 * ko_rota_teams → rota_teams, ko_rota_schedulling → rota_slots (Personen über die migrierten IDs, Gruppen als Name).
 */
class KoolEventsMigration
{
    public const ENTITY = [
        'events_groups' => 'events.group', 'events_events' => 'events.event',
        'reservations_groups' => 'reservations.group', 'reservations_resources' => 'reservations.resource', 'reservations_reservations' => 'reservations.reservation',
        'rota_duties' => 'rota.team', 'people_groups' => 'people.group', 'people_small_groups' => 'people.small_group', 'rota_slots' => 'rota.slot', 'portal_news' => 'portal.news',
    ];

    /** @var array<string, array{created: int, updated: int}> */
    private array $stats = [];

    /** @var array<string, ?string> */
    private array $ids = [];

    public function __construct(private ?ConnectionInterface $kool = null)
    {
        $this->kool ??= DB::connection('kool');
    }

    public function run(): array
    {
        $this->groups();
        $this->peopleGroups();
        $this->smallGroups();
        $this->smallGroupLeaders();
        $this->personStatus();
        $this->events();
        $this->resources();
        $this->reservations();
        $this->rota();
        $this->consensus();
        $this->news();

        return $this->stats;
    }

    private static function c(mixed $v): string
    {
        return KoolPeopleMigration::clean($v);
    }

    /** Datum + Zeit als gültiger Zeitpunkt; kOOL kennt „24:00:00“ als Tagesende. */
    private static function at(string $date, string $time): string
    {
        $time = $time === '' ? '00:00:00' : $time;
        if (! preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $time, $m) || (int) $m[1] > 24 || (int) $m[2] > 59) {
            $time = '00:00:00';
        } elseif ((int) $m[1] === 24) {
            $time = '23:59:00';
        }

        return "{$date} {$time}";
    }

    private static function color(mixed $v, string $default): string
    {
        $s = ltrim(self::c($v), '#');

        return preg_match('/^[0-9a-fA-F]{6}$/', $s) ? '#'.strtolower($s) : $default;
    }

    private function groups(): void
    {
        // Öffentlich ist alles ausser den Termingruppen im Kalender «Intern» (ko_event_calendar). Das gilt als Vorbelegung der Gruppe («auf der Webseite publizieren»)
        // und, daraus abgeleitet, für ihre Termine. Beides nur beim Anlegen: was in easychurch später von Hand geändert wird, bleibt.
        $internal = $this->kool->table('ko_event_calendar')->get(['id', 'name'])->filter(fn ($c) => mb_strtolower(trim((string) $c->name)) === 'intern')->pluck('id')->map(fn ($i) => (string) $i)->all();
        foreach ($this->kool->table('ko_eventgruppen')->orderBy('id')->get() as $g) {
            $this->upsert('events_groups', (string) $g->id, [
                'name' => self::c($g->name) ?: "Gruppe {$g->id}", 'color' => self::color($g->farbe, '#777777'),
                'has_rota' => (int) $g->rota > 0, 'sort_order' => (int) $g->id,
            ], ['publish_default' => ! in_array((string) $g->calendar_id, $internal, true)]);
        }
    }

    private function events(): void
    {
        $groups = $this->kool->table('ko_eventgruppen')->pluck('name', 'id');
        foreach ($this->kool->table('ko_event')->orderBy('id')->cursor() as $e) {
            $start = self::c($e->startdatum);
            if ($start === '') {
                continue;
            }
            $allDay = in_array(self::c($e->startzeit), ['', '00:00:00'], true) && in_array(self::c($e->endzeit), ['', '00:00:00'], true);
            $s = $allDay ? '00:00:00' : (self::c($e->startzeit) ?: '00:00:00');
            $end = self::c($e->enddatum) ?: $start;
            $et = $allDay ? '23:59:00' : (self::c($e->endzeit) ?: $s);
            $this->upsert('events_events', (string) $e->id, [
                'group_id' => $this->local('events_groups', (string) $e->eventgruppen_id),
                'title' => self::c($e->title) ?: ($groups[$e->eventgruppen_id] ?? 'Termin'),
                'starts_at' => self::at($start, $s), 'ends_at' => self::at($end, $et), 'all_day' => $allDay,
                'location' => self::c($e->room) ?: null, 'description' => trim(implode("\n", array_filter([self::c($e->kommentar), self::c($e->kommentar2)]))) ?: null,
                'url' => self::c($e->url) ?: null, 'rota_enabled' => (int) $e->rota > 0,
            ], ['is_published' => (bool) DB::table('events_groups')->where('id', $this->local('events_groups', (string) $e->eventgruppen_id))->value('publish_default')]);
        }
    }

    private function resources(): void
    {
        $groups = [];
        foreach ($this->kool->table('ko_resgruppen')->orderBy('id')->get() as $g) {
            $groups[$g->id] = self::c($g->name ?? '');
            $this->upsert('reservations_groups', (string) $g->id, ['name' => $groups[$g->id] === 'Raum' ? 'Räume' : ($groups[$g->id] ?: "Gruppe {$g->id}"), 'sort_order' => (int) $g->id]);
        }
        foreach ($this->kool->table('ko_resitem')->orderBy('id')->get() as $r) {
            $this->upsert('reservations_resources', (string) $r->id, [
                'group_id' => $this->local('reservations_groups', (string) $r->gruppen_id), 'name' => self::c($r->name) ?: "Objekt {$r->id}",
                'color' => self::color($r->farbe, '#3281be'), 'sort_order' => (int) $r->id,
            ], ['is_active' => true,   // was hier steht, gilt nur beim Anlegen: danach wird es in der Raumverwaltung gepflegt
                'description' => self::c($r->beschreibung) ?: null,
                'kind' => \App\Modules\Reservations\ReservationsRepo::guessKind(self::c($r->name), $groups[$r->gruppen_id] ?? null)]);
        }
    }

    private function reservations(): void
    {
        foreach (['ko_reservation' => ['confirmed', 'res'], 'ko_reservation_mod' => ['pending', 'resmod']] as $table => [$status, $prefix]) {
            foreach ($this->kool->table($table)->orderBy('id')->cursor() as $r) {
                $rid = $this->local('reservations_resources', (string) ($r->item_id ?? ''));
                $start = self::c($r->startdatum ?? '');
                if (! $rid || $start === '') {
                    continue;
                }
                $s = self::c($r->startzeit ?? '') ?: '00:00:00';
                $this->upsert('reservations_reservations', "{$prefix}:{$r->id}", [
                    'resource_id' => $rid, 'starts_at' => self::at($start, $s),
                    'ends_at' => self::at(self::c($r->enddatum ?? '') ?: $start, self::c($r->endzeit ?? '') ?: $s),
                    'purpose' => self::c($r->zweck ?? '') ?: null, 'contact_name' => self::c($r->name ?? '') ?: null,
                    'contact_email' => self::c($r->email ?? '') ?: null, 'contact_phone' => self::c($r->telefon ?? '') ?: null,
                    'status' => $status, 'notes' => self::c($r->comments ?? '') ?: null,
                ]);
            }
        }
    }

    /** ko_news → Infoseiten (HTML bereinigt). */
    private function news(): void
    {
        foreach ($this->kool->table('ko_news')->orderBy('id')->get() as $n) {
            $this->upsert('portal_news', (string) $n->id, [
                'title' => self::c($n->title ?? $n->name ?? '') ?: "Info {$n->id}", 'subtitle' => self::c($n->subtitle ?? '') ?: null,
                'body_html' => \App\Support\SafeHtml::clean((string) ($n->text ?? $n->body ?? '')),
                'author' => self::c($n->author ?? '') ?: null, 'published_on' => KoolPeopleMigration::isoDate($n->cdate ?? $n->date ?? null), 'is_visible' => true, 'sort_order' => (int) $n->id,
            ]);
        }
    }

    /** ko_kleingruppen (eigenes kOOL-Modul; Leiter siehe smallGroupLeaders) → people_small_groups mit allen Feldern (Wochentag, Zeit, Rhythmus, Ort, Region, Alter, Geschlecht, freie Plätze). */
    private function smallGroups(): void
    {
        $gender = ['m' => 'male', 'male' => 'male', 'f' => 'female', 'female' => 'female', 'w' => 'female', 'mixed' => 'mixed'];
        $rhythm = ['weekly' => 'weekly', 'biweekly' => 'biweekly', 'monthly' => 'monthly'];
        $weekdays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
        foreach ($this->kool->table('ko_kleingruppen')->orderBy('name')->get() as $k) {
            $wd = strtolower(trim((string) $k->wochentag));
            $rh = strtolower(trim((string) $k->treffen));
            $url = self::c($k->url ?? '');
            $this->upsert('people_small_groups', 'kg'.$k->id, [
                'name' => self::c($k->name) ?: "Kleingruppe {$k->id}",
                'type' => self::c($k->type ?? '') ?: null,
                'weekday' => in_array($wd, $weekdays, true) ? $wd : null,
                'meeting_time' => self::c($k->zeit ?? '') ?: null,
                'rhythm' => $rhythm[$rh] ?? ($rh !== '' ? 'irregular' : null),
                'location' => self::c($k->ort ?? '') ?: null,
                'region' => self::c($k->region ?? '') ?: null,
                'age_range' => self::c($k->alter ?? '') ?: null,
                'gender' => $gender[strtolower(trim((string) $k->geschlecht))] ?? null,
                'free_places' => isset($k->anz_frei) && (int) $k->anz_frei >= 0 ? (int) $k->anz_frei : null,
                'url' => preg_match('#^https?://#i', $url) ? $url : null,
                'description' => self::c($k->comments ?? '') ?: null,
                'sort_order' => 1000 + (int) $k->id,
            ]);
        }
    }
    /**
     * Status der Personen aus den Gruppen (nach Gruppennamen, Vorrang in dieser Reihenfolge):
     * Mitglied = Gruppe «Mitglieder»; Ehemalig = «Mitglied Ehemalig» oder «Weggezogen» (und nicht Mitglied);
     * Kontakt = «Mieter», «Untermieter», «Handwerker» oder «Externe» (und weder Mitglied noch Ehemalig). Alle anderen bleiben beim Standard «Interessent».
     * Nur Personen mit dem Standardstatus werden angefasst; was von Hand anders gesetzt wurde (Freund, …), bleibt.
     */
    private function personStatus(): void
    {
        $rules = ['member' => ['mitglieder'], 'former' => ['mitglied ehemalig', 'weggezogen'], 'contact' => ['mieter', 'untermieter', 'handwerker', 'externe']];
        $taken = [];
        foreach ($rules as $status => $names) {
            $groups = DB::table('people_groups')->whereIn(DB::raw('lower(name)'), $names)->pluck('id')->all();
            $ids = $groups ? DB::table('people_group_members')->whereIn('group_id', $groups)->pluck('person_id')->unique()->diff(array_keys($taken))->values()->all() : [];
            $this->stats['people_status_'.$status] ??= ['created' => 0, 'updated' => 0];
            foreach (array_chunk($ids, 500) as $chunk) {
                $this->stats['people_status_'.$status]['updated'] += DB::table('people_persons')->whereIn('id', $chunk)->where('status', 'prospect')->update(['status' => $status, 'updated_at' => now()]);
            }
            foreach ($ids as $id) {
                $taken[$id] = true;
            }
        }
    }

    /**
     * Leiter der Kleingruppen aus ko_leute.smallgroups («0031:L,0059:L»: Kleingruppe:Rolle, L = Leiter). Die Mitglieder (M) wurden in kOOL nie gepflegt und werden nicht übernommen.
     * Wer eine Kleingruppe leitet, ist laut Regeln Mitarbeiter und darf genau diese Kleingruppe bearbeiten.
     */
    private function smallGroupLeaders(): void
    {
        $this->stats['people_small_group_members'] ??= ['created' => 0, 'updated' => 0];
        foreach ($this->kool->table('ko_leute')->where('smallgroups', '<>', '')->get(['id', 'smallgroups']) as $p) {
            $person = $this->local('people_persons', (string) $p->id, KoolPeopleMigration::ENTITY['people_persons']);
            if (! $person) {
                continue;
            }
            foreach (array_filter(array_map('trim', explode(',', (string) $p->smallgroups))) as $entry) {
                [$kg, $role] = array_pad(explode(':', $entry, 2), 2, '');
                $group = $this->local('people_small_groups', 'kg'.$kg);
                if ($group && strtoupper(trim($role)) === 'L') {
                    DB::table('people_small_group_members')->updateOrInsert(['small_group_id' => $group, 'person_id' => $person], ['role' => 'leader', 'updated_at' => now(), 'created_at' => now()]);
                    $this->stats['people_small_group_members']['created']++;
                }
            }
        }
    }

    /** ko_groups → people_groups (Hierarchie über pid), Mitglieder aus ko_leute.groups («g000001:g000018:r000001»: letzter Gruppen-Teil, Rolle Leiter nur bei der Rolle «Leiter», Stellvertreter nur bei «Leiter-Stv»; alle anderen Rollen = Mitglied). */
    private function peopleGroups(): void
    {
        $teamGroups = [];
        foreach ($this->kool->table('ko_rota_teams')->pluck('group_id') as $v) {
            foreach (explode(',', (string) $v) as $g) {
                $teamGroups[ltrim(trim($g), 'g')] = true;
            }
        }
        $rows = $this->kool->table('ko_groups')->orderBy('id')->get();
        $leaderGroups = [];
        foreach ($rows as $g) {
            $values = [
                'name' => self::c($g->name) ?: "Gruppe {$g->id}", 'description' => self::c($g->description ?? '') ?: null,
                'is_team' => isset($teamGroups[(string) $g->id]), 'sort_order' => (int) $g->id,
            ];
            if (mb_strtolower(trim(self::c($g->name))) === SmallGroupLeaderGroup::KOOL_NAME) {   // «HK-Leiter» → «Kleingruppen-Leiter»
                $values = ['name' => SmallGroupLeaderGroup::NAME, 'description' => SmallGroupLeaderGroup::DESCRIPTION, 'purpose' => SmallGroupLeaderGroup::PURPOSE] + $values;
                $leaderGroups[] = (string) $g->id;
            }
            $this->upsert('people_groups', (string) $g->id, $values);
        }
        $leaderGroupIds = array_map(fn ($id) => $this->local('people_groups', $id), $leaderGroups);
        foreach ($rows as $g) {
            $pid = $this->local('people_groups', trim((string) $g->pid));
            DB::table('people_groups')->where('id', $this->local('people_groups', (string) $g->id))->update(['parent_id' => $pid]);
        }
        $roleNames = $this->kool->table('ko_grouproles')->get(['id', 'name']);
        // Nur die beiden Rollen «Leiter» und «Leiter-Stv» machen zum Leiter bzw. Stellvertreter. Andere Rollen (Gemeindeleitung, Leiter-Bereich, L, ML, …) sind gewöhnliche Mitgliedschaft:
        // sonst würde z. B. die Rolle «Gemeindeleitung» in der Gruppe «Mitarbeiter» die ganze Gruppenhierarchie darunter freigeben.
        $isDeputy = fn ($r) => preg_match('/^leiter[\s_-]*(stv\.?|stellv\w*)$/i', trim((string) $r->name)) === 1;
        $deputyRoles = $roleNames->filter($isDeputy)->pluck('id')->map(fn ($i) => (string) $i)->all();   // «Leiter-Stv»
        $leaderRoles = $roleNames->filter(fn ($r) => mb_strtolower(trim((string) $r->name)) === 'leiter')->pluck('id')->map(fn ($i) => (string) $i)->all();
        $this->stats['people_group_members'] ??= ['created' => 0, 'updated' => 0];
        foreach ($this->kool->table('ko_leute')->where('groups', '<>', '')->get(['id', 'groups']) as $p) {
            $person = $this->local('people_persons', (string) $p->id, KoolPeopleMigration::ENTITY['people_persons']);
            if (! $person) {
                continue;
            }
            foreach (array_filter(array_map('trim', explode(',', (string) $p->groups))) as $path) {
                $parts = explode(':', $path);
                $role = 'member';
                if (str_starts_with((string) end($parts), 'r')) {
                    $rid = ltrim((string) array_pop($parts), 'r');
                    $role = in_array($rid, $deputyRoles, true) ? 'deputy' : (in_array($rid, $leaderRoles, true) ? 'leader' : 'member');
                }
                $group = $this->local('people_groups', ltrim((string) end($parts), 'g'));
                if ($group && in_array($group, $leaderGroupIds, true)) {
                    // Alle sind Mitglieder; die Leitung bleibt leer (wird von Hand bestimmt und nicht überschrieben)
                    DB::table('people_group_members')->insertOrIgnore(['group_id' => $group, 'person_id' => $person, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
                    $this->stats['people_group_members']['created']++;
                } elseif ($group) {
                    DB::table('people_group_members')->updateOrInsert(['group_id' => $group, 'person_id' => $person], ['role' => $role, 'updated_at' => now(), 'created_at' => now()]);
                    $this->stats['people_group_members']['created']++;
                }
            }
        }
    }

    private function rota(): void
    {
        foreach ($this->kool->table('ko_rota_teams')->orderBy('sort')->orderBy('id')->get() as $t) {
            $d0 = $this->upsert('rota_duties', (string) $t->id, ['name' => self::c($t->name) ?: "Dienst {$t->id}", 'sort_order' => (int) $t->sort, 'allow_consensus' => (int) $t->allow_consensus > 0, 'consensus_description' => self::c(stripslashes((string) $t->consensus_description)) ?: null]);
            $duty = $d0;
            DB::table('rota_duty_groups')->where('duty_id', $duty)->delete();
            DB::table('rota_duty_event_groups')->where('duty_id', $duty)->delete();
            foreach (array_filter(array_map(fn ($g) => $this->local('people_groups', ltrim(trim($g), 'g')), explode(',', (string) $t->group_id))) as $gid) {
                DB::table('rota_duty_groups')->insertOrIgnore(['duty_id' => $duty, 'group_id' => $gid]);
            }
            foreach (array_filter(array_map(fn ($g) => $this->local('events_groups', trim($g)), explode(',', (string) $t->eg_id))) as $eid) {
                DB::table('rota_duty_event_groups')->insertOrIgnore(['duty_id' => $duty, 'event_group_id' => $eid]);
            }
        }
        $groupNames = $this->kool->table('ko_groups')->pluck('name', 'id');
        foreach ($this->kool->table('ko_rota_schedulling')->get() as $row) {
            $team = $this->local('rota_duties', (string) $row->team_id);
            $event = $this->local('events_events', (string) $row->event_id);
            if (! $team || ! $event) {
                continue;
            }
            foreach (array_filter(array_map('trim', explode(',', (string) $row->schedule))) as $who) {
                $key = "{$row->team_id}:{$row->event_id}:{$who}";
                if (str_starts_with($who, 'g')) {
                    $name = (string) ($groupNames[$who] ?? $groupNames[ltrim($who, 'g0')] ?? 'Gruppe '.$who);
                    $this->upsert('rota_slots', $key, ['event_id' => $event, 'duty_id' => $team, 'person_id' => null, 'assignee_name' => $name]);

                    continue;
                }
                $pid = $this->local('people_persons', $who, KoolPeopleMigration::ENTITY['people_persons']);
                $name = $pid ? DB::table('people_persons')->where('id', $pid)->selectRaw("trim(concat_ws(' ', first_name, last_name)) n")->value('n') : "Person {$who}";
                $this->upsert('rota_slots', $key, ['event_id' => $event, 'duty_id' => $team, 'person_id' => $pid, 'assignee_name' => $name]);
            }
        }
    }

    /** ko_rota_consensus (1 ja, 2 vielleicht, 3 nein) und ko_rota_consensus_comment → rota_consensus(_comments). */
    private function consensus(): void
    {
        $this->stats['rota_consensus'] ??= ['created' => 0, 'updated' => 0];
        $answers = [1 => 'yes', 2 => 'maybe', 3 => 'no'];
        $now = now();
        foreach ($this->kool->table('ko_rota_consensus')->get() as $r) {
            $duty = $this->local('rota_duties', (string) $r->team_id);
            $event = $this->local('events_events', (string) $r->event_id);
            $person = $this->local('people_persons', (string) $r->person_id, KoolPeopleMigration::ENTITY['people_persons']);
            if ($duty && $event && $person && isset($answers[(int) $r->answer])) {
                DB::table('rota_consensus')->updateOrInsert(['event_id' => $event, 'duty_id' => $duty, 'person_id' => $person], ['answer' => $answers[(int) $r->answer], 'updated_at' => $now, 'created_at' => $now]);
                $this->stats['rota_consensus']['created']++;
            }
        }
        foreach ($this->kool->table('ko_rota_consensus_comment')->get() as $r) {
            $duty = $this->local('rota_duties', (string) $r->team_id);
            $person = $this->local('people_persons', (string) $r->person_id, KoolPeopleMigration::ENTITY['people_persons']);
            if ($duty && $person && self::c($r->comment) !== '') {
                DB::table('rota_consensus_comments')->updateOrInsert(['duty_id' => $duty, 'person_id' => $person], ['comment' => self::c($r->comment), 'updated_at' => $now, 'created_at' => $now]);
            }
        }
    }

    /** Neu anlegen oder aktualisieren; Zuordnung in core_external_ids. */
    private function upsert(string $table, string $externalId, array $values, array $onCreate = []): string
    {
        $this->stats[$table] ??= ['created' => 0, 'updated' => 0];
        $now = now();
        $entity = self::ENTITY[$table];
        $local = $this->local($table, $externalId);
        if ($local !== null && DB::table($table)->where('id', $local)->exists()) {
            DB::table($table)->where('id', $local)->update($values + ['updated_at' => $now]);
            $this->stats[$table]['updated']++;

            return $local;
        }
        $local ??= (string) Str::uuid7();   // bekannte kOOL-ID ohne Zeile (nach dem Leeren): gleiche ID wie vorher
        DB::table($table)->insert(['id' => $local] + $values + $onCreate + ['created_at' => $now, 'updated_at' => $now]);
        DB::table('core_external_ids')->updateOrInsert(['source' => KoolPeopleMigration::SOURCE, 'entity' => $entity, 'external_id' => $externalId], ['local_id' => $local, 'updated_at' => $now, 'created_at' => $now]);
        $this->ids["{$entity}:{$externalId}"] = $local;
        $this->stats[$table]['created']++;

        return $local;
    }

    private function local(string $table, string $externalId, ?string $entity = null): ?string
    {
        $entity ??= self::ENTITY[$table];
        $k = "{$entity}:{$externalId}";
        if ($externalId === '' || $externalId === '0') {
            return null;
        }

        return $this->ids[$k] ??= DB::table('core_external_ids')->where(['source' => KoolPeopleMigration::SOURCE, 'entity' => $entity, 'external_id' => $externalId])->value('local_id');
    }
}
