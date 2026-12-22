<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use App\Support\PrivateChat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Rückfragen zu Reservationen als private Unterhaltung im Austausch: Couvert, Glocke, Sammelmail, «Gebucht von». */
class PrivateChatTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $level = 'member', array $perms = [], string $tier = 'community'): User
    {
        $u = new User;
        $u->forceFill(['username' => 'pc-'.Str::random(8), 'name' => 'Privat '.Str::random(5), 'email' => 'pc-'.Str::random(8).'@example.test', 'tier' => $tier, 'level' => $level, 'email_verified_at' => now(), 'nda_accepted_at' => now()])->save();
        if ($perms) {
            $role = (string) Str::uuid7();
            DB::table('core_roles')->insert(['id' => $role, 'name' => 'R '.Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
            foreach ($perms as $p) {
                DB::table('core_role_permissions')->insert(['role_id' => $role, 'permission_key' => $p]);
            }
            DB::table('core_user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        }
        Permissions::flush();
        PrivateChat::flush();

        return $u;
    }

    /** @return array{0: string, 1: string} [Reservation, Raumname] */
    private function reservation(?User $by, string $contact = 'Anna Beispiel'): array
    {
        $rid = (string) Str::uuid7();
        $name = 'Testsaal '.Str::random(4);
        DB::table('reservations_resources')->insert(['id' => $rid, 'name' => $name, 'color' => '#336699', 'created_at' => now(), 'updated_at' => now()]);
        $id = (string) Str::uuid7();
        DB::table('reservations_reservations')->insert(['id' => $id, 'resource_id' => $rid, 'starts_at' => '2027-05-04 19:00:00', 'ends_at' => '2027-05-04 21:00:00',
            'purpose' => 'Probe Lobpreis', 'contact_name' => $contact, 'status' => 'confirmed', 'created_by' => $by?->id, 'created_at' => now(), 'updated_at' => now()]);

        return [$id, $name];
    }

    private function mails(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage())->all();
    }

    public function test_gebucht_von_ab_mitglied_und_couvert_auch_fuer_besucher(): void
    {
        $owner = $this->user();
        [$id] = $this->reservation($owner);

        $this->actingAs($this->user())->get('/reservations?view=week&d=2027-05-04')->assertOk()
            ->assertSee('Gebucht von: Anna Beispiel')->assertSee('class="res-ask"', false)->assertSee("/reservations/{$id}/inquiry");

        $visitor = $this->user('visitor');
        $this->actingAs($visitor)->get('/reservations?view=week&d=2027-05-04')->assertOk()
            ->assertDontSee('Gebucht von')->assertDontSee('Probe Lobpreis')->assertSee("/reservations/{$id}/inquiry");

        // eigene Reservation: kein Couvert
        $this->actingAs($owner)->get('/reservations?view=week&d=2027-05-04')->assertOk()->assertDontSee("/reservations/{$id}/inquiry");
    }

    public function test_rueckfrage_geht_an_die_person_und_nur_beteiligte_sehen_sie(): void
    {
        $owner = $this->user();
        [$id, $room] = $this->reservation($owner);
        $asker = $this->user('visitor');

        $res = $this->actingAs($asker)->post("/reservations/{$id}/inquiry", ['body' => 'Braucht ihr den Raum bis 21 Uhr?']);
        $thread = DB::table('chat_private_threads')->where('reservation_id', $id)->first();
        $res->assertRedirect("/chat/privat/{$thread->id}");
        $this->assertStringContainsString($room, $thread->subject);
        $this->assertEqualsCanonicalizing([$asker->id, $owner->id], DB::table('chat_private_members')->where('thread_id', $thread->id)->pluck('user_id')->map(fn ($v) => (int) $v)->all());

        // Besucher sieht die Unterhaltung, aber keine Kanäle
        $this->get("/chat/privat/{$thread->id}")->assertOk()->assertSee('Braucht ihr den Raum bis 21 Uhr?')->assertDontSee('/chat/feedback');
        $this->get('/chat')->assertRedirect('/chat/privat');

        // Empfänger: Glocke mit 1, nach dem Lesen ohne Zahl
        PrivateChat::flush();
        $this->actingAs($owner)->get('/events')->assertOk()->assertSee('id="bell-btn"', false)->assertSee('1 Unterhaltung mit neuen Nachrichten');
        $this->get("/chat/privat/{$thread->id}")->assertOk()->assertSee('Braucht ihr den Raum bis 21 Uhr?');
        PrivateChat::flush();
        $this->assertSame(0, PrivateChat::unreadCount($owner));
        Carbon::setTestNow(now()->addSeconds(2));   // Antwort später als das letzte Lesen, sonst hängt der Test an der Sekundengrenze
        $this->postJson("/chat/privat/{$thread->id}", ['body' => 'Ja, bis 21 Uhr.'])->assertOk()->assertJsonPath('messages.1.body', 'Ja, bis 21 Uhr.');

        // Unbeteiligte – auch die Administration – sehen nichts
        $this->actingAs($this->user())->get("/chat/privat/{$thread->id}")->assertNotFound();
        $this->actingAs($this->user('leadership', [], 'admin'))->get("/chat/privat/{$thread->id}")->assertNotFound();

        // Archivieren gilt nur für die Person selbst; eine neue Nachricht holt den Chat zurück
        $archived = fn (User $u) => PrivateChat::threadsFor($u)->firstWhere('id', $thread->id)->archived_at !== null;
        $this->actingAs($asker)->get("/chat/privat/{$thread->id}")->assertOk();   // archiviert wird im geöffneten, also gelesenen Chat
        $this->actingAs($asker)->put("/chat/privat/{$thread->id}/archive", ['archived' => 1])->assertRedirect('/chat/privat');
        $this->assertTrue($archived($asker));
        $this->assertFalse($archived($owner));
        $this->get('/chat/privat')->assertOk()->assertSee('Archiv (1)');
        $this->actingAs($owner)->post("/chat/privat/{$thread->id}", ['body' => 'Noch etwas'])->assertRedirect();
        $this->assertFalse($archived($asker));
    }

    public function test_ohne_konto_geht_die_rueckfrage_ans_sekretariat(): void
    {
        $office = $this->user('staff', ['reservations.manage']);
        [$id] = $this->reservation(null, 'Externe Gruppe');
        $asker = $this->user();

        $this->actingAs($asker)->post("/reservations/{$id}/inquiry", ['body' => 'Wer ist das?'])->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'Sekretariat'));
        $thread = DB::table('chat_private_threads')->where('reservation_id', $id)->value('id');
        $members = DB::table('chat_private_members')->where('thread_id', $thread)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        $this->assertContains($office->id, $members);
        $this->assertContains($asker->id, $members);

        $this->post("/reservations/{$id}/inquiry", ['body' => ''])->assertSessionHasErrors('body');
    }

    public function test_sammelmail_nach_eingestelltem_abstand_ohne_inhalt(): void
    {
        $owner = $this->user();
        $owner->forceFill(['notify_minutes' => 15])->save();
        [$id] = $this->reservation($owner);
        $this->actingAs($this->user())->post("/reservations/{$id}/inquiry", ['body' => 'Geheimer Inhalt der Frage'])->assertRedirect();
        $count = fn () => collect($this->mails())->filter(fn ($m) => $m->getTo()[0]->getAddress() === $owner->email)->count();

        PrivateChat::sendDigests();
        $this->assertSame(0, $count(), 'vor Ablauf der 15 Minuten wird noch gesammelt');

        Carbon::setTestNow(now()->addMinutes(16));
        PrivateChat::sendDigests();
        $this->assertSame(1, $count());
        $mail = collect($this->mails())->last(fn ($m) => $m->getTo()[0]->getAddress() === $owner->email);
        $this->assertStringContainsString('eine neue Nachricht', $mail->getTextBody());
        $this->assertStringContainsString('/chat/privat', $mail->getTextBody());
        $this->assertStringNotContainsString('Geheimer Inhalt', $mail->getTextBody());

        // kein zweites Mail für dieselbe Nachricht
        Carbon::setTestNow(now()->addMinutes(60));
        PrivateChat::sendDigests();
        $this->assertSame(1, $count());
    }

    public function test_gelesene_nachrichten_loesen_kein_mail_aus_und_profil_einstellung(): void
    {
        $owner = $this->user();
        [$id] = $this->reservation($owner);
        $this->actingAs($this->user())->post("/reservations/{$id}/inquiry", ['body' => 'Kurze Frage'])->assertRedirect();
        $thread = DB::table('chat_private_threads')->where('reservation_id', $id)->value('id');
        Carbon::setTestNow(now()->addSeconds(2));
        $this->actingAs($owner)->get("/chat/privat/{$thread}")->assertOk();

        Carbon::setTestNow(now()->addHours(4));
        PrivateChat::sendDigests();
        $this->assertSame(0, collect($this->mails())->filter(fn ($m) => $m->getTo()[0]->getAddress() === $owner->email)->count());

        $this->get('/account')->assertOk()->assertSee('Benachrichtigung per E-Mail')->assertSee('Mit 5 Minuten kannst du viele E-Mails bekommen');
        $this->put('/account/notify', ['notify_minutes' => 5])->assertRedirect();
        $this->assertSame(5, (int) $owner->fresh()->notify_minutes);
        $this->put('/account/notify', ['notify_minutes' => 1])->assertSessionHasErrors('notify_minutes');
    }

    public function test_glocke_ist_immer_da_und_sagt_wenn_nichts_neu_ist(): void
    {
        foreach (['member', 'visitor'] as $level) {
            $this->actingAs($this->user($level))->get('/events')->assertOk()->assertSee('id="bell-btn"', false)->assertSee('Keine neuen Meldungen');
        }
    }

    public function test_neuer_chat_mit_einer_person_wird_weitergefuehrt(): void
    {
        [$me, $other] = [$this->user('member', ['chat.use']), $this->user()];
        $this->actingAs($me)->get('/chat/privat')->assertOk()->assertSee('Du hast noch keine privaten Chats')->assertSee('/chat/privat/neu');
        $this->get('/chat/privat/neu')->assertOk()->assertSee('chat-to-box', false);

        $this->post('/chat/privat', ['recipients' => [$other->id], 'body' => 'Hallo du'])->assertRedirect();
        $thread = PrivateChat::direct($me->id, $other->id);
        $this->assertNotNull($thread);
        $this->get("/chat/privat/{$thread}")->assertOk()->assertSee($other->name)->assertDontSee('Erledigt</button>', false);

        // Glocke beim Gegenüber nennt den Chat; die Antwort in Gegenrichtung landet im selben Chat
        PrivateChat::flush();
        $this->actingAs($other)->get('/events')->assertOk()->assertSee('class="bell-item"', false)->assertSee($me->name);
        PrivateChat::start($other, 'Mit Thema', [$me->id], 'Eigenes Thema');
        PrivateChat::start($other, '', [$me->id, $this->user()->id], 'Zu dritt');
        $this->assertSame($thread, PrivateChat::direct($other->id, $me->id));

        $this->actingAs($me)->post('/chat/privat', ['recipients' => [$other->id], 'body' => 'Nochmals'])->assertRedirect("/chat/privat/{$thread}");
        $this->assertSame(2, DB::table('chat_private_messages')->where('thread_id', $thread)->count());
    }

    public function test_neuer_chat_mit_mehreren_personen_und_sammelmail_ohne_thema(): void
    {
        [$me, $a, $b] = [$this->user('member', ['chat.use']), $this->user(), $this->user()];
        $this->actingAs($me)->post('/chat/privat', ['recipients' => [$a->id, $b->id], 'subject' => '', 'body' => 'Hallo zusammen'])->assertRedirect();
        $thread = DB::table('chat_private_threads')->where('created_by', $me->id)->value('id');
        $this->assertEqualsCanonicalizing([$me->id, $a->id, $b->id], DB::table('chat_private_members')->where('thread_id', $thread)->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        $this->actingAs($a)->get("/chat/privat/{$thread}")->assertOk()->assertSee('Hallo zusammen')->assertSee('3 Personen');
        $this->actingAs($this->user())->get("/chat/privat/{$thread}")->assertNotFound();

        Carbon::setTestNow(now()->addMinutes(61));
        PrivateChat::sendDigests();
        $mail = collect($this->mails())->last(fn ($m) => $m->getTo()[0]->getAddress() === $b->email);
        $this->assertStringContainsString("Privater Chat (von {$me->name})", $mail->getTextBody());
    }

    public function test_wer_chats_beginnen_darf_und_wer_zur_auswahl_steht(): void
    {
        $me = $this->user('member', ['chat.use']);
        [$member, $visitor, $locked, $unused] = [$this->user(), $this->user('visitor'), $this->user(), $this->user()];
        $locked->forceFill(['locked_at' => now()])->save();
        $unused->forceFill(['auto_created' => true])->save();

        $this->actingAs($me);
        $this->getJson('/chat/privat/personen?q='.urlencode($member->name))->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $member->id);
        foreach ([$visitor, $locked, $unused, $me] as $no) {
            $this->getJson('/chat/privat/personen?q='.urlencode($no->name))->assertOk()->assertJsonCount(0);
            $this->post('/chat/privat', ['recipients' => [$member->id, $no->id], 'body' => 'x'])->assertSessionHasErrors('recipients');
        }
        $this->post('/chat/privat', ['body' => 'x'])->assertSessionHasErrors('recipients');
        $this->post('/chat/privat', ['recipients' => [$member->id], 'body' => ''])->assertSessionHasErrors('body');
        $this->assertSame(0, DB::table('chat_private_threads')->where('created_by', $me->id)->count());

        $this->actingAs($visitor)->get('/chat/privat')->assertOk()->assertDontSee('/chat/privat/neu');
        $this->get('/chat/privat/neu')->assertForbidden();
        $this->getJson('/chat/privat/personen?q=a')->assertForbidden();
        $this->post('/chat/privat', ['recipients' => [$member->id], 'body' => 'x'])->assertForbidden();
    }

    public function test_chat_umbenennen_ohne_neue_meldung(): void
    {
        [$me, $other] = [$this->user('member', ['chat.use']), $this->user()];
        $id = PrivateChat::start($me, '', [$other->id], 'Hallo');
        Carbon::setTestNow(now()->addMinute());
        $this->actingAs($other)->get("/chat/privat/{$id}")->assertOk();
        Carbon::setTestNow(now()->addMinute());

        $this->actingAs($me)->put("/chat/privat/{$id}/name", ['subject' => 'Sommerlager'])->assertRedirect("/chat/privat/{$id}");
        $this->get("/chat/privat/{$id}")->assertOk()->assertSee('Sommerlager');
        $this->assertSame('hat den Chat in «Sommerlager» umbenannt', PrivateChat::messages($id, $other)[1]['body']);
        PrivateChat::flush();
        $this->assertSame(0, PrivateChat::unreadCount($other));
        $this->actingAs($this->user())->put("/chat/privat/{$id}/name", ['subject' => 'Fremd'])->assertNotFound();
        $this->actingAs($me)->put("/chat/privat/{$id}/name", ['subject' => ''])->assertRedirect();
        $this->assertSame('', DB::table('chat_private_threads')->where('id', $id)->value('subject'));
    }

    public function test_mit_at_kommen_personen_dazu_und_sehen_den_frueheren_verlauf_nicht(): void
    {
        [$me, $other, $new, $visitor] = [$this->user('member', ['chat.use']), $this->user(), $this->user(), $this->user('visitor')];
        $id = PrivateChat::start($me, 'Planung', [$other->id, $visitor->id], 'Nur unter uns');

        $this->actingAs($me)->getJson("/chat/privat/{$id}/personen?q=".urlencode($new->name))->assertOk()->assertJsonPath('0.hint', 'wird hinzugefügt');
        $this->getJson("/chat/privat/{$id}/personen?q=".urlencode($other->name))->assertOk()->assertJsonPath('0.hint', '');

        // ohne @Name im Text und bei Unbekannten passiert nichts; Gäste holen niemanden dazu
        $this->postJson("/chat/privat/{$id}", ['body' => 'ohne', 'mentions' => [$new->id]])->assertOk()->assertJsonPath('reload', false);
        $this->actingAs($visitor)->postJson("/chat/privat/{$id}", ['body' => "@{$new->name} komm", 'mentions' => [$new->id]])->assertOk()->assertJsonPath('reload', false);
        $this->getJson("/chat/privat/{$id}/personen?q=".urlencode($new->name))->assertOk()->assertJsonCount(0);
        $this->assertFalse(PrivateChat::isMember($id, $new->id));

        $this->actingAs($me)->postJson("/chat/privat/{$id}", ['body' => "Hallo @{$new->name}, hilfst du?", 'mentions' => [$new->id]])->assertOk()->assertJsonPath('reload', true);
        $seen = PrivateChat::messages($id, $new);
        $this->assertSame(["hat {$new->name} hinzugefügt", "Hallo @{$new->name}, hilfst du?"], array_column($seen, 'body'));
        $this->assertSame([$new->name], $seen[1]['mentions']);
        $this->actingAs($new)->get("/chat/privat/{$id}")->assertOk()->assertDontSee('Nur unter uns');
        $this->assertCount(5, PrivateChat::messages($id, $other));

        // Sammelmail zählt nur, was die Person sieht
        DB::table('chat_private_members')->where('user_id', $new->id)->update(['last_read_at' => null]);
        Carbon::setTestNow(now()->addMinutes(61));
        PrivateChat::sendDigests();
        $mail = collect($this->mails())->last(fn ($m) => $m->getTo()[0]->getAddress() === $new->email);
        $this->assertStringContainsString('eine neue Nachricht', $mail->getTextBody());
    }

    public function test_verweise_mit_raute_nur_mit_zugang_als_link(): void
    {
        // Verlinkt wird der einzelne Raum, auch der zweite einer Buchungseinheit und ein nicht buchbarer, nie die Einheit selber
        $nr = 'O'.random_int(7000, 7999);
        [$uid, $rid] = [(string) Str::uuid7(), (string) Str::uuid7()];
        [$unit, $room] = ["{$nr}a Testsaal und {$nr}b Testfoyer", "{$nr}b Testfoyer"];
        DB::table('reservations_resources')->insert(['id' => $uid, 'name' => $unit, 'kind' => 'room', 'color' => '#336699', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$uid => "{$nr}a Testsaal", $rid => $room, (string) Str::uuid7() => "{$nr}c Testheizung"] as $roomId => $name) {
            DB::table('reservations_rooms')->insert(['id' => $roomId, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
        \App\Modules\Reservations\Units::setRooms($uid, [$uid, $rid]);
        $mid = (string) Str::uuid7();
        DB::table('reservations_resources')->insert(['id' => $mid, 'name' => "{$nr} Testbeamer", 'kind' => 'material', 'color' => '#336699', 'created_at' => now(), 'updated_at' => now()]);
        $gid = (string) Str::uuid7();
        $group = 'Technik '.Str::random(5);
        DB::table('people_groups')->insert(['id' => $gid, 'name' => $group, 'is_team' => true, 'created_at' => now(), 'updated_at' => now()]);
        $me = $this->user('employee', ['chat.use', 'people.read'], 'staff');
        $member = $this->user('member', ['chat.use']);
        $visitor = $this->user('visitor');

        $this->actingAs($me)->getJson('/chat/refs?q='.urlencode($group))->assertOk()->assertJsonPath('0.id', "group:{$gid}")->assertJsonPath('0.hint', 'Team');
        $this->getJson('/chat/refs?q='.urlencode($room))->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', "room:{$rid}")->assertJsonPath('0.hint', 'Raum');
        $this->assertEqualsCanonicalizing(["{$nr}a Testsaal", $room, "{$nr}c Testheizung", "{$nr} Testbeamer"], array_column($this->getJson("/chat/refs?q={$nr}")->json(), 'name'));
        $this->assertSame([], \App\Support\ChatRefs::clean($me, "#{$unit}", ["resource:{$uid}"]));
        $material = \App\Support\ChatRefs::clean($me, "#{$nr} Testbeamer", ["resource:{$mid}"]);
        $this->assertSame(['Material öffnen'], array_column(\App\Support\ChatRefs::links($me, ['x' => json_encode($material)])['x'], 'title'));
        $this->get("/rooms/{$rid}")->assertOk()->assertSee($room);
        $this->get("/rooms/{$mid}")->assertOk()->assertSee("{$nr} Testbeamer");
        $this->actingAs($member)->getJson('/chat/refs?q='.urlencode($group))->assertOk()->assertJsonCount(0);

        $thread = PrivateChat::start($me, '', [$member->id, $visitor->id], "#{$group} trifft sich in #{$room}", null, [], ["group:{$gid}", "room:{$rid}", 'group:gibt-es-nicht', 'user:1']);
        $urls = fn (User $u) => array_column(PrivateChat::messages($thread, $u)[0]['links'], 'url', 'name');
        $this->assertSame([$group => route('people.groups.show', $gid), $room => route('rooms.show', $rid)], $urls($me));
        $this->assertSame([$group => null, $room => route('rooms.show', $rid)], $urls($member));
        $this->assertSame([$group => null, $room => null], $urls($visitor));
        $this->assertSame(3, DB::table('chat_private_members')->where('thread_id', $thread)->count());

        // Wer eine Gruppe nicht sieht, kann sie auch nicht mitschicken; im Kanal gilt dasselbe
        $this->actingAs($member)->postJson('/chat/feedback', ['body' => "#{$group} und #{$room}", 'refs' => ["group:{$gid}", "room:{$rid}"]])->assertOk();
        $refs = json_decode(DB::table('chat_messages')->where('user_id', $member->id)->value('refs'), true);
        $this->assertSame([$room], array_column($refs, 'n'));

        DB::table('people_groups')->where('id', $gid)->delete();
        $this->assertNull($urls($me)[$group]);
    }

    public function test_text_mit_verweisen_ist_sicher(): void
    {
        $html = \App\Support\ChatText::html('<b> @Eva #A&B #A', ['Eva'], [['name' => 'A', 'url' => null, 'title' => 'x'], ['name' => 'A&B', 'url' => 'http://localhost/g', 'title' => 'Gruppe öffnen']]);
        $this->assertSame('&lt;b&gt; <span class="chat-mention">@Eva</span> <a class="chat-mention" href="http://localhost/g" title="Gruppe öffnen">#A&amp;B</a> <span class="chat-mention" title="x">#A</span>', $html);
    }

    public function test_datum_der_letzten_nachricht_und_des_starts(): void
    {
        [$me, $other] = [$this->user('member', ['chat.use']), $this->user()];
        Carbon::setTestNow(Carbon::parse('2027-03-01 09:00:00'));
        $id = PrivateChat::start($me, 'Planung', [$other->id], 'Hallo');
        Carbon::setTestNow(Carbon::parse('2027-03-04 10:00:00'));
        PrivateChat::reply($id, $other, 'Antwort');
        $time = dt('2027-03-04 10:00:00')->format('H:i');
        $this->actingAs($me)->get("/chat/privat/{$id}")->assertOk()->assertSee('Gestartet am 01.03.2027')->assertSee("Heute, {$time}");
        Carbon::setTestNow(Carbon::parse('2027-03-05 10:00:00'));
        $this->get("/chat/privat/{$id}")->assertSee("Gestern, {$time}");
        Carbon::setTestNow(Carbon::parse('2027-03-09 10:00:00'));
        PrivateChat::rename($id, $me, 'Neu');
        $this->assertSame('04.03.2027', PrivateChat::threadsFor($me)[0]->last);
    }

    public function test_personensuche_verbraucht_nicht_das_limit_zum_senden(): void
    {
        [$me, $other] = [$this->user('member', ['chat.use']), $this->user()];
        $this->actingAs($me);
        for ($i = 0; $i < 35; $i++) {   // jeder Buchstabe im Feld «An» ist eine Anfrage
            $this->getJson('/chat/privat/personen?q=a')->assertOk();
        }
        $this->post('/chat/privat', ['recipients' => [$other->id], 'body' => 'Hallo'])->assertRedirect();
        $id = PrivateChat::direct($me->id, $other->id);
        $this->assertNotNull($id);
        $this->postJson("/chat/privat/{$id}", ['body' => 'Nochmals'])->assertOk();

        // Das eigene Limit gilt weiterhin; der Text bleibt erhalten statt der Seite «429 Too Many Requests»
        for ($i = 0; $i < 19; $i++) {
            $this->post('/chat/privat', ['recipients' => [$other->id], 'body' => 'x'])->assertRedirect("/chat/privat/{$id}");
        }
        $this->from('/chat/privat/neu')->post('/chat/privat', ['recipients' => [$other->id], 'body' => 'Mein Text'])
            ->assertRedirect('/chat/privat/neu')->assertSessionHas('error', fn ($m) => str_contains($m, 'Sekunde'))->assertSessionHasInput('body', 'Mein Text');
        $this->get('/chat/privat/neu')->assertOk()->assertSee('Mein Text')->assertSee('Zu viele Anfragen');
        $this->postJson('/chat/privat', ['recipients' => [$other->id], 'body' => 'x'])->assertTooManyRequests();
    }
}
