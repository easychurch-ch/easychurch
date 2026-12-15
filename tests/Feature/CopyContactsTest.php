<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Kontakte kopieren: Drei-Punkte-Menü und Export als E-Mail-Adressliste. */
class CopyContactsTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $tier = 'admin', string $level = 'leadership'): User
    {
        $u = new User;
        $u->forceFill(['username' => 'cp-'.Str::random(8), 'name' => 'Test', 'tier' => $tier, 'level' => $level, 'email_verified_at' => now()])->save();

        return $u;
    }

    private function person(string $family, array $contacts): string
    {
        $id = Person::create(['first_name' => 'Kopi', 'last_name' => $family, 'status' => 'member'])->id;
        foreach ($contacts as [$type, $value]) {
            DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $id, 'type' => $type, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public function test_list_has_row_menu_and_email_list_follows_filter(): void
    {
        $tag = 'Zzcp'.Str::random(6);
        $this->person($tag.'a', [['email', 'a@example.test'], ['mobile', '079 000 00 01']]);
        $this->person($tag.'b', [['email', 'b@example.test']]);
        $this->person($tag.'c', [['email', 'A@example.test']]);   // gemeinsame Adresse nur einmal
        $this->person($tag.'d', []);
        $admin = $this->user();

        $html = $this->actingAs($admin)->get('/people?q='.$tag)->assertOk()->getContent();
        $this->assertStringContainsString('E-Mail-Adresse kopieren', $html);
        $this->assertStringContainsString('Handynummer kopieren', $html);
        $this->assertStringContainsString('Als E-Mail-Adressliste', $html);

        $r = $this->actingAs($admin)->getJson('/people/export/emails?q='.$tag)->assertOk()->json();
        $this->assertSame(2, $r['count']);
        $this->assertEqualsCanonicalizing(['a@example.test', 'b@example.test'], explode(';', mb_strtolower($r['text'])));
    }

    public function test_email_list_needs_export_right(): void
    {
        $this->actingAs($this->user('community', 'member'))->getJson('/people/export/emails')->assertForbidden();
    }
}
