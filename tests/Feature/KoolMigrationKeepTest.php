<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Keys\Keys;
use App\Modules\Kool\KoolMigrationRunner;
use App\Support\Audit;
use App\Support\PrivateChat;
use App\Support\UserLinkKeeper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Ganze Migration gegen eine nachgebaute kOOL-Datenbank (temporäre Tabellen, erfundene Personen):
 * Verknüpfte Konten, Spezialrechte und Handänderungen an Rollen-Gruppen und Teams bleiben, mit und ohne Leeren.
 */
class KoolMigrationKeepTest extends TestCase
{
    use DatabaseTransactions;

    private const TABLES = [
        'ko_familie' => 'famid famlastname famfirstname famanrede nachname adresse adresse_zusatz plz ort land',
        'ko_leute' => 'id famid nachname vorname firm deleted anrede geburtsdatum geschlecht zivilstand ZusatzFeld01 ZusatzFeld06 ZusatzFeld09 ZusatzFeld10 ZusatzFeld13 ZusatzFeld14 famfunction versandtype memo1 memo2 department givenkeys versand versandobj lastchange email natel telp fax telg email2 web spouse father mother adresse adresse_zusatz plz ort land smallgroups groups',
        'ko_groups' => 'id pid name description',
        'ko_grouproles' => 'id name',
        'ko_rota_teams' => 'id group_id eg_id name sort allow_consensus consensus_description',
        'ko_event_calendar' => 'id name', 'ko_eventgruppen' => 'id name', 'ko_event' => 'id', 'ko_resgruppen' => 'id name', 'ko_resitem' => 'id gruppen_id name farbe beschreibung', 'ko_reservation' => 'id item_id startdatum', 'ko_reservation_mod' => 'id',
        'ko_news' => 'id', 'ko_kleingruppen' => 'id name wochentag treffen geschlecht', 'ko_rota_schedulling' => 'team_id', 'ko_rota_consensus' => 'team_id', 'ko_rota_consensus_comment' => 'team_id',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.kool' => config('database.connections.'.config('database.default'))]);
        DB::purge('kool');
        foreach (self::TABLES as $table => $columns) {
            $cols = implode(', ', array_map(fn ($c) => "`$c` text null", explode(' ', $columns)));
            DB::connection('kool')->statement("create temporary table `$table` ($cols)");
        }
        $this->person('1', 'Anna', 'Muster', 'anna@example.org', 'g10:r1');
        $this->person('2', 'Beat', 'Beispiel', 'beat@example.org', 'g10');
        $this->person('3', 'Carla', 'Test', 'carla@example.org', 'g10');
        $this->kool('ko_grouproles', ['id' => '1', 'name' => 'Leiter']);
        $this->kool('ko_groups', ['id' => '10', 'name' => 'Technik']);
        $this->kool('ko_groups', ['id' => '11', 'name' => 'Lobpreis']);
        $this->migrate(true);
    }

    protected function tearDown(): void
    {
        DB::purge('kool');   // temporäre Tabellen verschwinden mit der Verbindung
        parent::tearDown();
    }

    private function kool(string $table, array $values): void
    {
        DB::connection('kool')->table($table)->insert($values);
    }

    private function person(string $id, string $first, string $last, string $email, string $groups = ''): void
    {
        $this->kool('ko_leute', ['id' => $id, 'vorname' => $first, 'nachname' => $last, 'email' => $email, 'groups' => $groups, 'deleted' => '0']);
    }

    private function migrate(bool $reset, array $clear = []): array
    {
        $r = app(KoolMigrationRunner::class)->run(false, $reset, null, $clear);
        $this->assertTrue($r['ok'], (string) $r['error']);

        return $r['stats'];
    }

    private function user(string $name, array $values = []): User
    {
        $u = new User;
        $u->forceFill($values + ['username' => $name.'-'.Str::random(6), 'name' => $name, 'email' => "$name@example.org", 'tier' => 'community', 'level' => 'visitor', 'email_verified_at' => now(), 'password' => Str::random(20)])->save();

        return $u;
    }

    private function personId(string $first): ?string
    {
        return DB::table('people_persons')->where('first_name', $first)->value('id');
    }

    private function groupId(string $name): ?string
    {
        return DB::table('people_groups')->where('name', $name)->value('id');
    }

    private function link(User $u, string $personId): void
    {
        DB::table('people_persons')->where('id', $personId)->update(['user_id' => $u->id]);
    }

    private function linked(User $u): ?string
    {
        return DB::table('people_persons')->where('user_id', $u->id)->value('first_name');
    }

    private function member(string $group, string $person): ?string
    {
        return DB::table('people_group_members')->where(['group_id' => $this->groupId($group), 'person_id' => $this->personId($person)])->value('role');
    }

    private function newGroup(string $name, array $values = []): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert($values + ['id' => $id, 'name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function addByHand(string $group, string $person): void
    {
        DB::table('people_group_members')->insert(['group_id' => $this->groupId($group), 'person_id' => $this->personId($person), 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('people_group', $this->groupId($group), 'member_added', ['person' => ['from' => null, 'to' => $this->personId($person)]]);
    }

    public function test_konten_finden_ihre_person_nach_dem_leeren_wieder(): void
    {
        $anna = $this->user('anna');
        $eingeladen = $this->user('beat', ['password' => null, 'auto_created' => true]);
        $this->link($anna, $id = $this->personId('Anna'));
        $this->link($eingeladen, $this->personId('Beat'));
        DB::table('people_persons')->where('first_name', 'Carla')->update(['level' => 'leader']);
        // Name und Adresse in kOOL geändert: die kOOL-ID entscheidet
        DB::connection('kool')->table('ko_leute')->where('id', '1')->update(['nachname' => 'Neu', 'email' => 'neu@example.org']);

        $stats = $this->migrate(true);

        $this->assertSame(['restored' => 2, 'kept' => 0], $stats['user_links']);
        $this->assertSame('Anna', $this->linked($anna));
        $this->assertSame('Beat', $this->linked($eingeladen));
        $this->assertSame($id, $this->personId('Anna'));
        $this->assertSame('leader', DB::table('people_persons')->where('first_name', 'Carla')->value('level'));
        $this->assertSame(1, DB::table('people_contacts')->where('person_id', $id)->where('type', 'email')->count());
    }

    public function test_nur_in_easychurch_erfasste_person_kommt_mit_ihrem_konto_zurueck(): void
    {
        $dora = $this->user('dora');
        $pid = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $pid, 'first_name' => 'Dora', 'last_name' => 'Lokal', 'user_id' => $dora->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $pid, 'type' => 'email', 'value' => 'dora@example.org', 'created_at' => now(), 'updated_at' => now()]);

        $this->migrate(true);
        $this->assertSame('Dora', $this->linked($dora));
        $this->assertSame('dora@example.org', DB::table('people_contacts')->where('person_id', $pid)->value('value'));

        // Inzwischen auch in kOOL erfasst: verknüpft wird mit dieser Person, nicht doppelt angelegt
        $this->person('4', 'Dora', 'Lokal', 'dora@example.org');
        $this->migrate(true);
        $this->assertSame('Dora', $this->linked($dora));
        $this->assertSame(1, DB::table('people_persons')->where('last_name', 'Lokal')->count());
    }

    public function test_konto_ohne_person_bleibt_offen_und_wird_erneut_versucht(): void
    {
        $anna = $this->user('anna');
        $this->link($anna, $this->personId('Anna'));
        DB::connection('kool')->table('ko_leute')->where('id', '1')->delete();

        $this->assertSame(['restored' => 0, 'kept' => 1], $this->migrate(true)['user_links']);
        $this->assertSame($anna->id, UserLinkKeeper::kept()->first()->user_id);
        $admin = $this->user('chef', ['tier' => 'admin', 'level' => 'leadership']);
        $this->actingAs($admin)->get(route('admin.users'))->assertOk()->assertSee('Konten ohne passende Person')->assertSee('Anna Muster');

        $this->person('1', 'Anna', 'Muster', 'anna@example.org');
        $this->assertSame(['restored' => 1, 'kept' => 0], $this->migrate(true)['user_links']);
        $this->assertSame('Anna', $this->linked($anna));
        $this->assertSame(0, DB::table('core_user_links_kept')->count());
    }

    /** @return array<string, array{bool}> */
    public static function modes(): array
    {
        return ['mit Leeren' => [true], 'ohne Leeren' => [false]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modes')]
    public function test_spezialrechte_und_handaenderungen_an_gruppen_bleiben(bool $reset): void
    {
        $technik = $this->groupId('Technik');
        DB::table('people_groups')->where('id', $technik)->update(['is_role' => true, 'is_team' => true, 'grants_level' => 'staff']);
        DB::table('people_group_grants')->insert(['group_id' => $technik, 'key' => 'people.view']);
        DB::table('people_groups')->where('name', 'Lobpreis')->update(['is_team' => true]);
        // von Hand: Carla entfernt, Beat Leiter, Anna im Lobpreis
        DB::table('people_group_members')->where(['group_id' => $technik, 'person_id' => $this->personId('Carla')])->delete();
        Audit::log('people_group', $technik, 'member_removed', ['person' => ['from' => $this->personId('Carla'), 'to' => null]]);
        DB::table('people_group_members')->where(['group_id' => $technik, 'person_id' => $this->personId('Beat')])->update(['role' => 'leader', 'updated_at' => now()->addMinute()]);
        $this->addByHand('Lobpreis', 'Anna');
        // von Hand angelegte, stillgelegte Rolle unter «Technik», zugleich Moderation im Support
        $eigene = $this->newGroup('Eigene Rolle', ['parent_id' => $technik, 'is_role' => true, 'grants_level' => 'leader', 'is_active' => false]);
        DB::table('people_group_grants')->insert(['group_id' => $eigene, 'key' => 'admin.users']);
        $this->addByHand('Eigene Rolle', 'Anna');
        $channel = DB::table('chat_channels')->value('id');
        $category = (string) Str::uuid7();
        DB::table('chat_categories')->insert(['id' => $category, 'channel_id' => $channel, 'name' => 'Test '.Str::random(5), 'moderator_group_id' => $eigene, 'created_at' => now(), 'updated_at' => now()]);

        foreach ([1, 2] as $lauf) {   // auch die übernächste Migration behält alles
            $stats = $this->migrate($reset);
            $this->assertSame(['restored' => 2, 'kept' => 0], $stats['role_rights']);
            $g = DB::table('people_groups')->where('id', $technik)->first();
            $this->assertSame(['Technik', 1, 1, 'staff'], [$g->name, (int) $g->is_role, (int) $g->is_team, $g->grants_level]);
            $this->assertSame(['people.view'], DB::table('people_group_grants')->where('group_id', $technik)->pluck('key')->all());
            $this->assertSame(1, (int) DB::table('people_groups')->where('name', 'Lobpreis')->value('is_team'));
            $this->assertSame('leader', $this->member('Technik', 'Anna'));
            $this->assertSame('leader', $this->member('Technik', 'Beat'));
            $this->assertNull($this->member('Technik', 'Carla'));
            $this->assertSame('member', $this->member('Lobpreis', 'Anna'));
            $e = DB::table('people_groups')->where('id', $eigene)->first();
            $this->assertSame([$technik, 1, 0, 'leader'], [$e->parent_id, (int) $e->is_role, (int) $e->is_active, $e->grants_level]);
            $this->assertSame(['admin.users'], DB::table('people_group_grants')->where('group_id', $eigene)->pluck('key')->all());
            $this->assertSame('member', $this->member('Eigene Rolle', 'Anna'));
            $this->assertSame($eigene, DB::table('chat_categories')->where('id', $category)->value('moderator_group_id'));
        }
    }

    public function test_in_kool_entfernte_mitglieder_kommen_nach_dem_leeren_nicht_zurueck(): void
    {
        DB::table('people_groups')->where('name', 'Technik')->update(['is_role' => true, 'grants_level' => 'staff']);
        DB::connection('kool')->table('ko_leute')->where('id', '2')->update(['groups' => '']);
        $this->migrate(true);
        $this->assertNull($this->member('Technik', 'Beat'));
        $this->assertSame('member', $this->member('Technik', 'Carla'));
    }

    /** Beitrag im eigenen Kanal, Ticketzähler und private Unterhaltung zu einer Reservation aus kOOL. */
    private function chat(): array
    {
        $u = $this->user('anna');
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->kool('ko_resitem', ['id' => '5', 'name' => 'Saal']);
        $this->kool('ko_reservation', ['id' => '7', 'item_id' => '5', 'startdatum' => '2026-12-24']);
        $this->migrate(false);
        DB::table('chat_channels')->insert(['id' => $channel = (string) Str::uuid7(), 'name' => 'Eigener Kanal', 'slug' => 'eigener-kanal', 'type' => 'chat', 'sort_order' => 9] + $now);
        DB::table('chat_messages')->insert(['id' => $message = (string) Str::uuid7(), 'channel_id' => $channel, 'user_id' => $u->id, 'body' => 'Hallo'] + $now);
        DB::table('chat_votes')->insert(['message_id' => $message, 'user_id' => $u->id, 'value' => 1] + $now);
        DB::table('chat_ticket_counters')->updateOrInsert(['year' => 2026], ['last_number' => 12]);
        $reservation = DB::table('reservations_reservations')->value('id');
        DB::table('chat_private_threads')->insert(['id' => $thread = (string) Str::uuid7(), 'subject' => 'Saal', 'reservation_id' => $reservation, 'created_by' => $u->id] + $now);
        DB::table('chat_private_members')->insert(['thread_id' => $thread, 'user_id' => $u->id]);
        DB::table('chat_private_messages')->insert(['id' => (string) Str::uuid7(), 'thread_id' => $thread, 'user_id' => $u->id, 'body' => 'Frei?'] + $now);

        return [$message, $thread, $reservation];
    }

    public function test_angaben_zu_raeumen_bleiben_beim_leeren(): void
    {
        $this->kool('ko_resitem', ['id' => '7', 'name' => 'Arche', 'beschreibung' => 'aus kOOL']);
        $this->migrate(true);
        $id = DB::table('reservations_resources')->where('name', 'Arche')->value('id');
        $this->assertSame('material', DB::table('reservations_resources')->where('id', $id)->value('kind'));
        DB::table('reservations_resources')->where('id', $id)->update(['kind' => 'room', 'floor' => 'Dachgeschoss', 'capacity' => 25, 'description' => 'von Hand']);
        \App\Modules\Reservations\Rooms::setOwner($id, ['person_id' => $this->personId('Anna')]);
        foreach ([true, false] as $reset) {
            $this->migrate($reset);
            $r = DB::table('reservations_resources')->where('name', 'Arche')->first();
            $this->assertSame([$id, 'room', 'Dachgeschoss', 25, 'von Hand'], [$r->id, $r->kind, $r->floor, (int) $r->capacity, $r->description]);
            $this->assertSame('Anna Muster', \App\Modules\Reservations\Rooms::owner($id)?->person);
        }
        // In kOOL gelöscht: Buchungseinheit und Raum bleiben mit ihren Angaben
        DB::connection('kool')->table('ko_resitem')->delete();
        $this->migrate(true);
        $this->assertTrue(DB::table('reservations_resources')->where('id', $id)->exists());
        $this->assertTrue(DB::table('reservations_resource_rooms')->where('resource_id', $id)->exists());
        $this->assertTrue(DB::table('reservations_rooms')->where('id', $id)->exists());
        $this->assertTrue(DB::table('reservations_resource_owners')->where('resource_id', $id)->exists());
    }

    public function test_raeume_und_buchungseinheiten_bleiben_beim_leeren(): void
    {
        $this->kool('ko_resitem', ['id' => '7', 'name' => 'O71+4 Kooltest', 'beschreibung' => 'aus kOOL']);
        $this->migrate(false);
        $unit = DB::table('reservations_resources')->where('name', 'O71+4 Kooltest')->value('id');
        $rooms = fn () => DB::table('reservations_resource_rooms as x')->join('reservations_rooms as m', 'm.id', '=', 'x.room_id')->where('x.resource_id', $unit)->orderBy('m.name')->pluck('m.id', 'm.name')->all();
        $this->assertSame(['O04', 'O71'], array_keys($rooms()));
        DB::table('reservations_rooms')->where('id', $rooms()['O71'])->update(['name' => 'O71 Cafeteria', 'name_from' => null]);
        DB::table('reservations_rooms')->insert(['id' => $boiler = (string) Str::uuid7(), 'name' => 'U79 Heizung', 'created_at' => now(), 'updated_at' => now()]);   // nicht buchbar
        $before = $rooms();
        foreach ([true, false, true] as $reset) {
            $this->migrate($reset);
            $this->assertSame($unit, DB::table('reservations_resources')->where('name', 'O71+4 Kooltest')->value('id'));
            $this->assertSame($before, $rooms());
            $this->assertTrue(DB::table('reservations_rooms')->where('id', $boiler)->exists());
        }
    }

    /** René 25.12.2026: Leeren löscht die Raumverwaltung nie, es ergänzt fehlende Einträge und aktualisiert die bestehenden aus kOOL. */
    #[\PHPUnit\Framework\Attributes\DataProvider('modes')]
    public function test_raumverwaltung_wird_nur_ergaenzt_und_aktualisiert(bool $reset): void
    {
        $this->kool('ko_resgruppen', ['id' => '3', 'name' => 'Kooltechnik']);
        $this->kool('ko_resitem', ['id' => '7', 'gruppen_id' => '3', 'name' => 'Arche', 'farbe' => 'aa0000']);
        $this->kool('ko_resitem', ['id' => '8', 'gruppen_id' => '3', 'name' => 'Altes Gerät']);
        $this->migrate(false);
        $id = DB::table('reservations_resources')->where('name', 'Arche')->value('id');
        DB::table('reservations_resources')->where('name', 'Altes Gerät')->update(['is_active' => false]);
        // von Hand erfasst, kOOL kennt sie nicht
        $now = ['created_at' => now(), 'updated_at' => now()];
        DB::table('reservations_groups')->insert(['id' => $group = (string) Str::uuid7(), 'name' => 'Eigene Gruppe'] + $now);
        DB::table('reservations_resources')->insert(['id' => $own = (string) Str::uuid7(), 'group_id' => $group, 'name' => 'Eigener Beamer', 'kind' => 'material'] + $now);
        DB::table('reservations_resources')->insert(['id' => $unit = (string) Str::uuid7(), 'name' => 'Eigene Einheit', 'kind' => 'room'] + $now);
        DB::table('reservations_rooms')->insert(['id' => $room = (string) Str::uuid7(), 'name' => 'Eigener Raum'] + $now);
        DB::table('reservations_resource_rooms')->insert(['resource_id' => $unit, 'room_id' => $room]);
        $count = DB::table('reservations_resources')->count();
        // in kOOL geändert und neu dazugekommen
        DB::connection('kool')->table('ko_resitem')->where('id', '7')->update(['name' => 'Arche neu', 'farbe' => '00bb00']);
        $this->kool('ko_resitem', ['id' => '9', 'gruppen_id' => '3', 'name' => 'Neues Gerät']);

        foreach ([1, 2] as $lauf) {
            $this->migrate($reset);
            $this->assertSame(['Arche neu', '#00bb00'], array_values((array) DB::table('reservations_resources')->where('id', $id)->first(['name', 'color'])));
            $this->assertSame(0, (int) DB::table('reservations_resources')->where('name', 'Altes Gerät')->value('is_active'));
            $this->assertSame($group, DB::table('reservations_resources')->where('id', $own)->value('group_id'));
            $this->assertSame([$room], DB::table('reservations_resource_rooms')->where('resource_id', $unit)->pluck('room_id')->all());
            $this->assertSame($count + 1, DB::table('reservations_resources')->count());
            $this->assertSame(1, DB::table('reservations_groups')->where('name', 'Kooltechnik')->count());
        }
    }

    public function test_austausch_bleibt_beim_leeren(): void
    {
        [$message, $thread, $reservation] = $this->chat();
        $this->migrate(true);
        $this->assertTrue(DB::table('chat_messages')->where('id', $message)->exists());
        $this->assertSame(1, DB::table('chat_votes')->where('message_id', $message)->count());
        $this->assertSame(12, (int) DB::table('chat_ticket_counters')->where('year', 2026)->value('last_number'));
        $this->assertTrue(DB::table('chat_channels')->where('slug', 'eigener-kanal')->exists());
        $this->assertSame(1, DB::table('chat_private_messages')->where('thread_id', $thread)->count());
        $this->assertSame($reservation, DB::table('chat_private_threads')->where('id', $thread)->value('reservation_id'));
        $this->assertTrue(DB::table('reservations_reservations')->where('id', $reservation)->exists());

        // Reservation in kOOL gelöscht: die Unterhaltung bleibt, ohne Verweis
        DB::connection('kool')->table('ko_reservation')->delete();
        $this->migrate(true);
        $this->assertNull(DB::table('chat_private_threads')->where('id', $thread)->first()->reservation_id);
    }

    /** Freie Chats mit Beteiligten, Namen, Archiv, späterem Einstieg und Verweisen, obwohl Personen, Gruppen und Räume neu eingelesen werden. */
    #[\PHPUnit\Framework\Attributes\DataProvider('modes')]
    public function test_private_chats_bleiben_vollstaendig(bool $reset): void
    {
        $this->kool('ko_resitem', ['id' => '5', 'name' => 'Theatersaal']);
        $this->kool('ko_kleingruppen', ['id' => '3', 'name' => 'Hauskreis Ost']);
        $this->migrate(false);
        $anna = $this->user('anna', ['level' => 'employee', 'tier' => 'admin']);
        $beat = $this->user('beat', ['level' => 'member']);
        $carla = $this->user('carla', ['level' => 'member']);
        $neu = $this->user('unbenutzt', ['password' => null, 'auto_created' => true]);   // ohne Person und nie angemeldet
        $this->link($anna, $this->personId('Anna'));
        $this->link($beat, $this->personId('Beat'));

        $refs = ['group:'.$this->groupId('Technik'), 'small:'.DB::table('people_small_groups')->where('name', 'Hauskreis Ost')->value('id'), 'room:'.DB::table('reservations_rooms')->where('name', 'Theatersaal')->value('id')];
        $id = PrivateChat::start($anna, '', [$beat->id, $neu->id], '#Technik und #Hauskreis Ost im #Theatersaal', null, [], $refs);
        PrivateChat::rename($id, $anna, 'Planung');
        PrivateChat::reply($id, $anna, '@carla hilf bitte', [$carla->id]);
        PrivateChat::archive($id, $beat->id, true);

        $tables = ['chat_private_threads' => 'id', 'chat_private_members' => 'user_id', 'chat_private_messages' => 'id'];
        $rows = fn () => array_map(fn ($t, $o) => DB::table($t)->orderBy($o)->get()->map(fn ($r) => (array) $r)->all(), array_keys($tables), $tables);
        $before = $rows();
        $links = PrivateChat::messages($id, $anna)[0]['links'];
        $this->assertSame(['Technik', 'Hauskreis Ost', 'Theatersaal'], array_column($links, 'name'));
        $this->assertNotContains(null, array_column($links, 'url'));

        foreach ([1, 2] as $lauf) {
            $this->migrate($reset);
            $this->assertSame($before, $rows());
            $this->assertSame($links, PrivateChat::messages($id, $anna)[0]['links']);   // Verweise führen zum gleichen Ziel
            $this->assertCount(2, PrivateChat::messages($id, $carla));
            $this->assertNotNull(PrivateChat::threadsFor($beat)->first()->archived_at);
        }
    }

    public function test_angekreuzte_beitraege_werden_geleert_kanaele_bleiben(): void
    {
        $this->chat();
        $this->migrate(true, ['chat']);
        foreach (\App\Support\DataReset::CHAT_TABLES as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->assertTrue(DB::table('chat_channels')->where('slug', 'eigener-kanal')->exists());
    }

    public function test_angekreuzte_kanaele_gehen_auf_den_standard_samt_beitraegen(): void
    {
        $this->chat();
        $this->migrate(true, ['channels']);
        $this->assertSame(['feedback', 'ideen', 'support'], DB::table('chat_channels')->orderBy('sort_order')->pluck('slug')->all());
        $this->assertSame(['easychurch'], DB::table('chat_categories')->pluck('name')->all());
        $this->assertSame(0, DB::table('chat_messages')->count());
    }

    public function test_angekreuzte_spezialrechte_werden_geleert_aber_nur_mit_leeren(): void
    {
        DB::table('people_groups')->where('name', 'Technik')->update(['is_role' => true, 'grants_level' => 'staff']);
        $eigene = $this->newGroup('Eigene Rolle', ['is_role' => true, 'grants_level' => 'leader']);
        DB::table('chat_categories')->update(['moderator_group_id' => $eigene]);
        $this->migrate(false, ['rights']);   // ohne Leeren wirkungslos
        $this->assertSame(1, (int) DB::table('people_groups')->where('name', 'Technik')->value('is_role'));

        $this->migrate(true, ['rights']);
        $this->assertSame(0, (int) DB::table('people_groups')->where('name', 'Technik')->value('is_role'));
        $this->assertNull($this->groupId('Eigene Rolle'));
        $this->assertSame(0, DB::table('people_role_rights_kept')->count());
        $this->assertSame(0, DB::table('chat_categories')->whereNotNull('moderator_group_id')->count());
    }

    public function test_kaestchen_sind_standardmaessig_leer(): void
    {
        $html = $this->actingAs($this->user('chef', ['tier' => 'admin', 'level' => 'leadership']))->get(route('admin.migration'))->assertOk()->getContent();
        preg_match_all('/<input type="checkbox" name="clear\[\]"[^>]*>/', $html, $m);
        $this->assertCount(3, $m[0]);
        $this->assertStringNotContainsString('checked', implode($m[0]));
    }

    public function test_schliessgruppen_zuordnung_gilt_fuer_jede_migration(): void
    {
        DB::table('access_groups')->delete();
        $rows = [['Technik', '10_Test'], ['Technik', '20_Test'], ['Lobpreis', '20_Test'], ['Spaeter', '30_Test']];
        $r = \App\Modules\Access\AccessGroups::importFile($rows, 'zuordnung.csv');
        $this->assertSame(['created' => 3, 'linked' => 3, 'known' => 0, 'open' => 1], $r);
        $state = fn () => DB::table('access_group_grants as a')->join('access_groups as z', 'z.id', '=', 'a.access_group_id')->leftJoin('people_groups as g', 'g.id', '=', 'a.group_id')
            ->orderBy('z.name')->orderBy('a.group_name')->get()->map(fn ($x) => $x->name === null ? null : DB::table('access_groups')->where('id', $x->access_group_id)->value('name').':'.$x->name)->all();
        $this->assertSame(['10_Test:Technik', '20_Test:Lobpreis', '20_Test:Technik', null], $state());

        // Von Hand: eine entfernt, eine eigene Gruppe (kein Team) mit Mitglied berechtigt
        $grant = DB::table('access_group_grants')->where('group_name', 'Lobpreis')->first();
        \App\Modules\Access\AccessGroups::revoke($grant);
        $own = $this->newGroup('Eigene');
        $this->addByHand('Eigene', 'Beat');
        $access = DB::table('access_groups')->where('name', '10_Test')->value('id');
        \App\Modules\Access\AccessGroups::grant($access, (object) ['id' => $own, 'name' => 'Eigene']);
        $this->kool('ko_groups', ['id' => '12', 'name' => 'Spaeter']);

        $this->assertSame(['linked' => 1, 'open' => 0], $this->migrate(true)['access_groups']);
        $want = ['10_Test:Eigene', '10_Test:Technik', '20_Test:Technik', '30_Test:Spaeter'];
        $this->assertSame($want, $state());
        $this->assertSame(['Anna', 'Beat', 'Carla'], \App\Modules\Access\AccessGroups::people($access)->pluck('first_name')->sort()->values()->all());

        $this->assertSame(['linked' => 0, 'open' => 0], $this->migrate(false)['access_groups']);
        $this->assertSame($want, $state());
        // Eigene Gruppen auf Wunsch mitgeleert: ihre Berechtigung wartet, die übrigen bleiben
        $this->assertSame(['linked' => 0, 'open' => 1], $this->migrate(true, ['rights'])['access_groups']);
    }

    /** @return array<string, list<string>> Vorname → ausgegebene Schlüssel */
    private function keys(): array
    {
        return DB::table('keys_assignments as a')->join('keys_keys as k', 'k.id', '=', 'a.key_id')->join('people_persons as p', 'p.id', '=', 'a.person_id')->whereNull('a.returned_on')
            ->orderBy('p.first_name')->orderBy('k.name')->get(['p.first_name', 'k.name'])->groupBy('first_name')->map(fn ($r) => $r->pluck('name')->all())->all();
    }

    private function koolKeys(string $id, string $text): void
    {
        DB::connection('kool')->table('ko_leute')->where('id', $id)->update(['givenkeys' => $text]);
    }

    public function test_schluesselfeld_wird_in_die_schluesselverwaltung_ueberfuehrt(): void
    {
        $this->koolKeys('1', 'T-A12, T-Büro 3');
        $this->koolKeys('2', 't-a12; T-Schrank/Keller');
        $this->koolKeys('3', '-');
        DB::connection('kool')->table('ko_leute')->where('id', '2')->update(['deleted' => '1']);   // auch eine gelöschte Person kann noch einen Schlüssel haben

        $stats = $this->migrate(false);

        $this->assertSame(['Anna' => ['T-A12', 'T-Büro 3'], 'Beat' => ['T-A12', 'T-Schrank/Keller']], $this->keys());
        $this->assertSame([3, 4], [$stats['keys_keys']['created'], $stats['keys_assignments']['created']]);
        // zweiter Lauf: nichts doppelt, mit und ohne Leeren
        foreach ([false, true] as $reset) {
            $stats = $this->migrate($reset);
            $this->assertSame([0, 3, 0, 4], [$stats['keys_keys']['created'], $stats['keys_keys']['updated'], $stats['keys_assignments']['created'], $stats['keys_assignments']['updated']]);
            $this->assertSame(['Anna' => ['T-A12', 'T-Büro 3'], 'Beat' => ['T-A12', 'T-Schrank/Keller']], $this->keys());
        }
    }

    public function test_migration_ueberschreibt_die_schluesselverwaltung_nicht(): void
    {
        $this->koolKeys('1', 'T-A12, T-B1, T-Tippfehler, T-Unsinn');
        $this->koolKeys('2', 'T-A 12, T-A12b');
        $this->migrate(false);
        $id = fn (string $name) => Keys::findByName($name)->id;
        // von Hand: umbenannt, zurückgenommen, ausgegeben, zusammengelegt, gelöscht
        DB::table('keys_keys')->where('id', $a12 = $id('T-A12'))->update(['name' => 'T-Haupteingang', 'origin' => null]);
        Keys::takeBack(DB::table('keys_assignments')->where(['key_id' => $id('T-B1')])->first());
        $this->assertNull(Keys::issue($id('T-B1'), $this->personId('Carla'), null, null));
        Keys::merge($id('T-A12b'), $a12);
        Keys::delete(Keys::findByName('T-Unsinn'));
        $this->koolKeys('1', 'T-A12, T-B1, T-Richtig, T-Unsinn');   // Tippfehler in kOOL korrigiert

        foreach ([false, true] as $reset) {
            $this->migrate($reset);
            $this->assertSame(['Anna' => ['T-Haupteingang', 'T-Richtig'], 'Beat' => ['T-Haupteingang'], 'Carla' => ['T-B1']], $this->keys());
            $this->assertNull(Keys::findByName('T-Tippfehler'));
            $this->assertNull(Keys::findByName('T-Unsinn'));
        }
    }

    public function test_schluessel_einer_nur_in_easychurch_erfassten_person_geht_beim_leeren_nicht_vergessen(): void
    {
        $pid = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $pid, 'first_name' => 'Dora', 'last_name' => 'Lokal', 'created_at' => now(), 'updated_at' => now()]);
        $key = Keys::create('T-Lokal');
        $this->assertNull(Keys::issue($key, $pid, null, null));
        $this->migrate(true);
        $a = Keys::assignments(['key_id' => $key])->sole();
        $this->assertSame(['Dora Lokal', 1], [$a->person, (int) $a->gone]);
    }
}
