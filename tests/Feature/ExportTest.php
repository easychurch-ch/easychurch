<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Listen-Export als Excel/CSV mit Export-Spalten und Protokoll. */
class ExportTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        Permissions::flush();

        return User::create(['username' => 'exp-'.uniqid(), 'name' => 'Export', 'tier' => 'admin']);
    }

    public function test_xlsx_is_a_valid_zip_with_sheet_and_audited(): void
    {
        $r = $this->actingAs($this->admin())->get('/people/export?format=xlsx&exp=name,status');
        $r->assertOk();
        $bin = $r->streamedContent();
        $this->assertStringStartsWith('PK', $bin);
        $this->assertStringContainsString('xl/worksheets/sheet1.xml', $bin);
        $this->assertGreaterThan(0, DB::table('core_audit_log')->where('entity', 'export')->count());
    }

    public function test_csv_uses_export_columns_only(): void
    {
        $csv = $this->actingAs($this->admin())->get('/people/export?format=csv&exp=name')->streamedContent();
        $first = strtok(ltrim($csv, "\xEF\xBB\xBF"), "\n");
        $this->assertSame('Name', trim($first));
    }

    public function test_module_lists_open_and_export(): void
    {
        $u = $this->admin();
        foreach (['events', 'reservations', 'rota'] as $k) {
            $this->actingAs($u)->get("/$k/list")->assertOk()->assertSee('Filter');
            $this->actingAs($u)->get("/$k/list/export?format=xlsx")->assertOk();
            $this->actingAs($u)->get("/$k/list/export?format=csv")->assertOk();
        }
    }

    public function test_module_lists_need_login(): void
    {
        $this->get('/events/list')->assertRedirect();
    }

    public function test_rota_names_hidden_without_permission(): void
    {
        $u = User::create(['username' => 'c-'.uniqid(), 'name' => 'Gast', 'tier' => 'community']);
        Permissions::flush();
        $this->actingAs($u)->get('/rota/list')->assertOk()->assertDontSee('Eingeteilt');
    }
}
