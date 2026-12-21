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
        $this->postJson("/chat/privat/{$thread->id}", ['body' => 'Ja, bis 21 Uhr.'])->assertOk()->assertJsonPath('messages.1.body', 'Ja, bis 21 Uhr.');

        // Unbeteiligte – auch die Administration – sehen nichts
        $this->actingAs($this->user())->get("/chat/privat/{$thread->id}")->assertNotFound();
        $this->actingAs($this->user('leadership', [], 'admin'))->get("/chat/privat/{$thread->id}")->assertNotFound();

        // Erledigt und wieder offen durch neue Nachricht
        $this->actingAs($asker)->put("/chat/privat/{$thread->id}/status", ['status' => 'done'])->assertRedirect();
        $this->assertSame('done', DB::table('chat_private_threads')->where('id', $thread->id)->value('status'));
        $this->post("/chat/privat/{$thread->id}", ['body' => 'Doch noch eine Frage'])->assertRedirect();
        $this->assertSame('open', DB::table('chat_private_threads')->where('id', $thread->id)->value('status'));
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
}
