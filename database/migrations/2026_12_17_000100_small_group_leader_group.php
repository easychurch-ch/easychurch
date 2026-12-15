<?php

use App\Support\SmallGroupLeaderGroup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «HK-Leiter» heisst jetzt «Kleingruppen-Leiter». Die bisherigen Einträge unter «Leitung» sind nur Mitglieder; die Leitung der Gruppe
 * (Leitungsteam der Kleingruppenleiter) bleibt leer und wird von Hand bestimmt. Die neue Spalte «purpose» kennzeichnet die Gruppe,
 * damit die Empfehlungen (+/−) auch nach einer Umbenennung funktionieren. Gleiches gilt beim Einlesen aus kOOL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people_groups', function (Blueprint $table) {
            $table->string('purpose', 30)->nullable()->after('name')->index();
        });

        foreach (DB::table('people_groups')->whereRaw('lower(name) = ?', [SmallGroupLeaderGroup::KOOL_NAME])->pluck('id') as $id) {
            DB::table('people_groups')->where('id', $id)->update([
                'name' => SmallGroupLeaderGroup::NAME, 'description' => SmallGroupLeaderGroup::DESCRIPTION, 'purpose' => SmallGroupLeaderGroup::PURPOSE, 'updated_at' => now(),
            ]);
            DB::table('people_group_members')->where('group_id', $id)->whereIn('role', ['leader', 'deputy'])->update(['role' => 'member', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
