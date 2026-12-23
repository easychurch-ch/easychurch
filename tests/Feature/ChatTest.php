<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Chat mit Kanälen: Unterhaltung, Ideen (Stimmen, Kommentare, Status), Support-Tickets (Kategorien, Moderatoren, Liste), Erwähnungen. */
class ChatTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $tier = 'community', string $level = 'member', ?string $name = null): User
    {
        $u = new User;
        $u->forceFill(['username' => 'ch-'.Str::random(8), 'name' => $name ?? 'Chat '.Str::random(4), 'tier' => $tier, 'level' => $level, 'email_verified_at' => now()])->save();

        return $u;
    }

    private function admin(): User
    {
        return $this->user('admin', 'leadership');
    }

    private function channel(string $slug): object
    {
        return DB::table('chat_channels')->where('slug', $slug)->first();
    }

    public function test_default_channels_exist(): void
    {
        $this->assertSame(['feedback' => 'chat', 'ideen' => 'ideas', 'support' => 'tickets'], DB::table('chat_channels')->orderBy('sort_order')->pluck('type', 'slug')->all());
        $this->assertSame(['easychurch'], DB::table('chat_categories')->where('channel_id', $this->channel('support')->id)->where('is_default', true)->pluck('name')->all());
    }

    public function test_member_reads_and_writes(): void
    {
        $me = $this->user();
        $this->actingAs($me)->get('/chat')->assertRedirect(route('chat.show', 'feedback'));
        $this->actingAs($me)->get('/chat/feedback')->assertOk()->assertSee('Feedback');
        $this->actingAs($me)->postJson('/chat/feedback', ['body' => '  Hallo Welt <b>  '])->assertOk()->assertJsonPath('messages.0.body', 'Hallo Welt <b>')->assertJsonPath('messages.0.mine', true);
        $this->actingAs($this->user())->getJson('/chat/feedback/messages')->assertOk()->assertJsonPath('messages.0.mine', false)->assertJsonPath('messages.0.can_delete', false);
    }

    public function test_empty_and_visitor_are_refused(): void
    {
        $this->actingAs($this->user())->postJson('/chat/feedback', ['body' => '   '])->assertStatus(422);
        $this->actingAs($this->user('community', 'visitor'))->get('/chat/feedback')->assertForbidden();
    }

    public function test_menu_and_tile(): void
    {
        $this->actingAs($this->user())->get('/')->assertSee('href="'.route('chat.index').'"', false);
        $this->actingAs($this->user('community', 'visitor'))->get('/')->assertDontSee('href="'.route('chat.index').'"', false);   // kein Menüpunkt; die Glocke führt nur zu /chat/privat
    }

    public function test_delete_own_but_not_foreign_messages(): void
    {
        [$a, $b] = [$this->user(), $this->user()];
        $id = $this->actingAs($a)->postJson('/chat/feedback', ['body' => 'Von A'])->json('messages.0.id');
        $this->actingAs($b)->delete('/chat/messages/'.$id)->assertForbidden();
        $this->assertDatabaseHas('chat_messages', ['id' => $id]);
        $this->actingAs($a)->delete('/chat/messages/'.$id)->assertRedirect();
        $this->assertDatabaseMissing('chat_messages', ['id' => $id]);
    }

    public function test_only_admin_manages_channels_and_deletes_foreign_messages(): void
    {
        $member = $this->user();
        $this->actingAs($member)->post('/chat/channels', ['name' => 'Neu'])->assertForbidden();
        $this->actingAs($this->user('staff', 'employee'))->post('/chat/channels', ['name' => 'Neu'])->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->post('/chat/channels', ['name' => 'Gebet & Dank', 'description' => 'Anliegen'])->assertRedirect(route('admin.support'));
        $this->actingAs($admin)->post('/chat/channels', ['name' => 'Gebet & Dank'])->assertRedirect(route('admin.support'));
        $this->actingAs($admin)->post('/chat/channels', ['name' => 'Mentions'])->assertRedirect(route('admin.support'));
        $this->actingAs($member)->get('/chat/gebet-dank')->assertOk()->assertSee('Gebet &amp; Dank', false);

        $id = $this->actingAs($member)->postJson('/chat/gebet-dank', ['body' => 'Hallo'])->json('messages.0.id');
        $this->actingAs($admin)->delete('/chat/messages/'.$id)->assertRedirect();
        $this->assertDatabaseMissing('chat_messages', ['id' => $id]);
        $this->assertDatabaseHas('core_audit_log', ['entity' => 'chat_message', 'entity_id' => $id, 'action' => 'deleted']);

        $cid = DB::table('chat_channels')->where('slug', 'gebet-dank')->value('id');
        $this->actingAs($admin)->put('/chat/channels/'.$cid, ['name' => 'Gebet', 'description' => ''])->assertRedirect(route('admin.support'));
        $this->assertSame('Gebet', DB::table('chat_channels')->where('id', $cid)->value('name'));
        $this->actingAs($admin)->delete('/chat/channels/'.$cid)->assertRedirect(route('admin.support'));
        $this->assertDatabaseMissing('chat_channels', ['id' => $cid]);
    }

    public function test_admin_creates_channel_with_type(): void
    {
        $this->actingAs($this->admin())->post('/chat/channels', ['name' => 'Wunschbox', 'type' => 'ideas'])->assertRedirect(route('admin.support'));
        $this->assertSame('ideas', $this->channel('wunschbox')->type);
        $this->actingAs($this->admin())->post('/chat/channels', ['name' => 'Hilfe', 'type' => 'tickets']);
        $this->assertSame(1, DB::table('chat_categories')->where('channel_id', $this->channel('hilfe')->id)->where('is_default', true)->count());
    }

    public function test_no_posting_while_impersonating(): void
    {
        $admin = $this->admin();
        $target = $this->user();
        $this->actingAs($admin)->post("/admin/users/{$target->id}/impersonate")->assertRedirect();
        $this->post('/chat/feedback', ['body' => 'Im Namen'])->assertForbidden();
    }

    public function test_mentions_search_and_storing(): void
    {
        $me = $this->user();
        $maria = $this->user('community', 'member', 'Maria Zuckerbaecker');
        $visitor = $this->user('community', 'visitor', 'Maria Besucher');
        $names = $this->actingAs($me)->getJson('/chat/mentions?q=Maria')->assertOk()->json();
        $this->assertContains($maria->id, array_column($names, 'id'));
        $this->assertNotContains($visitor->id, array_column($names, 'id'));

        $r = $this->actingAs($me)->postJson('/chat/feedback', ['body' => 'Hallo @Maria Zuckerbaecker, schau mal', 'mentions' => [$maria->id, $visitor->id]])->assertOk();
        $r->assertJsonPath('messages.0.mentions.0', 'Maria Zuckerbaecker');
        $this->assertSame(1, DB::table('chat_mentions')->where('message_id', $r->json('messages.0.id'))->count(), 'nur wer im Text steht');
    }

    public function test_ideas_vote_comment_and_status(): void
    {
        [$a, $b, $admin] = [$this->user(), $this->user(), $this->admin()];
        $this->actingAs($a)->post('/chat/ideen/items', ['title' => 'Dunkles Design', 'body' => 'Bitte <i>dunkel</i>'])->assertRedirect();
        $id = DB::table('chat_messages')->where('title', 'Dunkles Design')->value('id');
        $this->actingAs($b)->get('/chat/ideen')->assertOk()->assertSee('Dunkles Design')->assertSee('Bitte &lt;i&gt;dunkel&lt;/i&gt;', false);

        $this->actingAs($b)->postJson("/chat/items/$id/vote", ['value' => 1])->assertJson(['up' => 1, 'down' => 0, 'mine' => 1]);
        $this->actingAs($b)->postJson("/chat/items/$id/vote", ['value' => -1])->assertJson(['up' => 0, 'down' => 1, 'mine' => -1]);
        $this->actingAs($b)->postJson("/chat/items/$id/vote", ['value' => -1])->assertJson(['up' => 0, 'down' => 0, 'mine' => 0]);
        $this->actingAs($b)->postJson("/chat/items/$id/vote", ['value' => 5])->assertStatus(422);

        $this->actingAs($b)->post("/chat/items/$id/comments", ['body' => 'Unterstütze ich'])->assertRedirect();
        $this->actingAs($a)->get('/chat/ideen')->assertSee('Kommentare (1)')->assertSee('Unterstütze ich');

        $this->actingAs($b)->put("/chat/items/$id/status", ['status' => 'planned'])->assertForbidden();
        $this->actingAs($admin)->put("/chat/items/$id/status", ['status' => 'planned', 'status_note' => 'Kommt im Januar'])->assertRedirect();
        $this->actingAs($a)->get('/chat/ideen')->assertSee('Eingeplant')->assertSee('title="Kommt im Januar"', false);
        $this->assertDatabaseHas('core_audit_log', ['entity' => 'chat_idea', 'entity_id' => $id, 'action' => 'status_changed']);
        $this->actingAs($admin)->put("/chat/items/$id/status", ['status' => ''])->assertRedirect();
        $this->assertNull(DB::table('chat_messages')->where('id', $id)->value('status_note'));
    }

    public function test_ideas_sorted_by_votes(): void
    {
        [$a, $b] = [$this->user(), $this->user()];
        $this->actingAs($a)->post('/chat/ideen/items', ['title' => 'Aaa wenig']);
        $this->actingAs($a)->post('/chat/ideen/items', ['title' => 'Zzz beliebt']);
        $zzz = DB::table('chat_messages')->where('title', 'Zzz beliebt')->value('id');
        $this->actingAs($a)->postJson("/chat/items/$zzz/vote", ['value' => 1]);
        $this->actingAs($b)->postJson("/chat/items/$zzz/vote", ['value' => 1]);
        $html = $this->actingAs($b)->get('/chat/ideen')->getContent();
        $this->assertLessThan(strpos($html, 'Aaa wenig'), strpos($html, 'Zzz beliebt'));
    }

    public function test_ticket_lifecycle_and_visibility(): void
    {
        [$owner, $other, $admin] = [$this->user(), $this->user(), $this->admin()];
        $cat = DB::table('chat_categories')->where('channel_id', $this->channel('support')->id)->where('is_default', true)->value('id');
        $this->actingAs($owner)->post('/chat/support/items', ['title' => 'Login geht nicht', 'body' => 'Fehler 500', 'category_id' => $cat])->assertRedirect();
        $id = DB::table('chat_messages')->where('title', 'Login geht nicht')->value('id');
        $this->assertSame('open', DB::table('chat_messages')->where('id', $id)->value('status'));

        $this->actingAs($owner)->get("/chat/items/$id")->assertOk()->assertSee('Fehler 500');
        $this->actingAs($other)->get("/chat/items/$id")->assertForbidden();
        $this->actingAs($other)->post("/chat/items/$id/comments", ['body' => 'Fremd'])->assertForbidden();
        $this->actingAs($other)->get('/chat/support')->assertDontSee('Login geht nicht');
        $this->actingAs($admin)->get('/chat/support')->assertSee('Login geht nicht');

        $this->actingAs($owner)->put("/chat/items/$id/status", ['status' => 'done'])->assertForbidden();
        $this->actingAs($admin)->put("/chat/items/$id/status", ['status' => 'in_progress', 'status_note' => 'Wir schauen es an'])->assertRedirect();
        $this->actingAs($owner)->get("/chat/items/$id")->assertSee('In Arbeit')->assertSee('title="Wir schauen es an"', false);
        $this->actingAs($admin)->putJson("/chat/items/$id/move", ['status' => 'waiting'])->assertOk();
        $this->assertSame('waiting', DB::table('chat_messages')->where('id', $id)->value('status'));
        $this->actingAs($owner)->putJson("/chat/items/$id/move", ['status' => 'done'])->assertForbidden();

        $this->actingAs($owner)->post("/chat/items/$id/comments", ['body' => 'Danke'])->assertRedirect();
        $this->actingAs($admin)->get("/chat/items/$id")->assertSee('Danke');
    }

    public function test_ticket_moderators_from_group_and_categories_by_admin(): void
    {
        [$owner, $mod, $admin] = [$this->user(), $this->user(), $this->admin()];
        $groupId = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $groupId, 'name' => 'IT-Team '.Str::random(4), 'created_at' => now(), 'updated_at' => now()]);
        $person = Person::create(['first_name' => 'Mo', 'last_name' => 'Derator'.Str::random(4), 'status' => 'member', 'user_id' => $mod->id])->id;
        DB::table('people_group_members')->insert(['group_id' => $groupId, 'person_id' => $person, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($mod)->post('/chat/support/categories', ['name' => 'Technik'])->assertForbidden();
        $this->actingAs($admin)->post('/chat/support/categories', ['name' => 'Technik', 'moderator_group_id' => $groupId])->assertRedirect();
        $tech = DB::table('chat_categories')->where('name', 'Technik')->value('id');
        $easy = DB::table('chat_categories')->where('name', 'easychurch')->where('is_default', true)->value('id');
        $this->actingAs($admin)->get('/admin/support')->assertOk()->assertSee('Technik')->assertSee('Austausch-Kanäle');
        $this->actingAs($mod)->get('/admin/support')->assertForbidden();
        $this->actingAs($admin)->get('/chat/support')->assertDontSee('Kategorien und Moderatoren')->assertDontSee('Kanal einrichten')->assertDontSee('Kanal löschen');

        $this->actingAs($owner)->post('/chat/support/items', ['title' => 'Beamer', 'body' => 'Kein Bild', 'category_id' => $tech]);
        $this->actingAs($owner)->post('/chat/support/items', ['title' => 'Kalender', 'body' => 'Fehlt', 'category_id' => $easy]);
        $beamer = DB::table('chat_messages')->where('title', 'Beamer')->value('id');
        $kalender = DB::table('chat_messages')->where('title', 'Kalender')->value('id');

        $this->actingAs($mod)->get('/chat/support')->assertSee('Beamer')->assertDontSee('Kalender');
        $this->actingAs($mod)->get("/chat/items/$kalender")->assertForbidden();
        $this->actingAs($mod)->put("/chat/items/$beamer/status", ['status' => 'in_progress'])->assertRedirect();
        $this->assertSame('in_progress', DB::table('chat_messages')->where('id', $beamer)->value('status'));
        $this->actingAs($mod)->put("/chat/items/$beamer/status", ['status' => 'done', 'category_id' => $easy])->assertForbidden();   // nicht in eine Kategorie verschieben, die er nicht moderiert

        $this->actingAs($admin)->delete("/chat/categories/$tech")->assertRedirect();
        $this->assertSame($easy, DB::table('chat_messages')->where('id', $beamer)->value('category_id'));
        $this->actingAs($admin)->delete("/chat/categories/$easy")->assertSessionHas('error');
        $this->assertDatabaseHas('chat_categories', ['id' => $easy]);
    }

    public function test_ticket_list_has_filters_and_respects_visibility(): void
    {
        [$owner, $other, $admin] = [$this->user(), $this->user(), $this->admin()];
        $cat = DB::table('chat_categories')->where('name', 'easychurch')->value('id');
        $this->actingAs($owner)->post('/chat/support/items', ['title' => 'Mein Ticket', 'body' => 'x', 'category_id' => $cat]);
        $this->actingAs($owner)->get('/chat/support/tickets')->assertOk()->assertSee('Mein Ticket');
        $this->actingAs($other)->get('/chat/support/tickets')->assertOk()->assertDontSee('Mein Ticket');
        $this->actingAs($admin)->get('/chat/support/tickets?f[status]=open')->assertOk()->assertSee('Mein Ticket');
        $this->actingAs($admin)->get('/chat/support/tickets?f[status]=done')->assertOk()->assertDontSee('Mein Ticket');
        $this->actingAs($admin)->get('/chat/feedback/tickets')->assertNotFound();
    }

    public function test_mentions_in_tickets_and_comments_are_highlighted(): void
    {
        $owner = $this->user();
        $maria = $this->user('community', 'member', 'Maria Testfrau');
        $cat = DB::table('chat_categories')->where('name', 'easychurch')->value('id');
        $this->actingAs($owner)->post('/chat/support/items', ['title' => 'Hilfe', 'body' => 'Bitte @Maria Testfrau ansehen', 'category_id' => $cat, 'mentions' => [$maria->id]]);
        $id = DB::table('chat_messages')->where('title', 'Hilfe')->value('id');
        $this->actingAs($owner)->get("/chat/items/$id")->assertSee('<span class="chat-mention">@Maria Testfrau</span>', false);
    }
}
