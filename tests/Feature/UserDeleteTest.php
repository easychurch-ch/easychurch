<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Konten löschen: Administratoren jedes, Angestellte nur unterhalb Administration und nur bei gelöschter/inaktiver Person. */
class UserDeleteTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function user(string $tier, string $level = 'member'): User
    {
        $u = new User;
        $u->forceFill(['username' => 'ud-'.Str::random(8), 'name' => 'Ud', 'tier' => $tier, 'level' => $level, 'email_verified_at' => now()])->save();

        return $u;
    }

    private function personFor(User $u, string $status = 'member', bool $deleted = false): Person
    {
        $p = Person::create(['first_name' => 'Pia', 'last_name' => 'Del'.Str::random(5), 'status' => $status, 'user_id' => $u->id]);
        if ($deleted) {
            $p->delete();
        }

        return $p;
    }

    public function test_angestellte_loeschen_nur_bei_inaktiver_oder_geloeschter_person(): void
    {
        $clerk = $this->user('staff', 'employee');
        $active = $this->user('community');
        $this->personFor($active);
        $this->actingAs($clerk)->delete('/admin/users/'.$active->id)->assertForbidden();   // Person noch aktiv
        $this->assertNotNull(User::find($active->id));

        $former = $this->user('community');
        $pf = $this->personFor($former, 'former');
        $this->delete('/admin/users/'.$former->id)->assertRedirect(route('admin.users'));
        $this->assertNull(User::find($former->id));
        $this->assertNull($pf->refresh()->user_id);                                          // Person bleibt, Verknüpfung gelöst

        $gone = $this->user('community');
        $this->personFor($gone, 'member', deleted: true);
        $this->delete('/admin/users/'.$gone->id)->assertRedirect();
        $this->assertNull(User::find($gone->id));

        $orphan = $this->user('community');                                                  // ohne Person
        $this->delete('/admin/users/'.$orphan->id)->assertRedirect();
        $this->assertNull(User::find($orphan->id));
    }

    public function test_angestellte_koennen_keine_administratoren_loeschen_administratoren_schon(): void
    {
        $target = $this->user('admin');
        $clerk = $this->user('staff', 'employee');
        $this->actingAs($clerk)->delete('/admin/users/'.$target->id)->assertForbidden();
        $this->assertNotNull(User::find($target->id));

        $admin = $this->user('admin');
        $active = $this->user('staff');
        $this->personFor($active);                                                           // aktive Person: Administrator darf trotzdem
        $this->actingAs($admin)->delete('/admin/users/'.$active->id)->assertRedirect();
        $this->assertNull(User::find($active->id));
        $this->delete('/admin/users/'.$target->id)->assertRedirect();
        $this->delete('/admin/users/'.$admin->id)->assertForbidden();                        // nicht das eigene Konto
    }
}
