<?php

use App\Support\LevelRules;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aufnahme-Vorschläge von Gruppenleitern: Das Sekretariat (Recht people.groups.approve, ab Angestellte) bestätigt, erst dann ist die Person Mitglied
 * und die Leitung erhält Zugang auf ihre Daten. Dazu die Menü- und Rechte-Einträge in der Matrix für bestehende Installationen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people_member_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 8);                 // group | small
            $table->uuid('target_id');                 // people_groups.id bzw. people_small_groups.id
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->string('role', 8)->default('member');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10)->default('pending');   // pending | approved | rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['kind', 'target_id', 'status']);
        });

        foreach (['menu.mygroups' => 'member', 'people.groups.approve' => 'employee'] as $key => $level) {
            if (! DB::table('core_level_grants')->where('key', $key)->exists()) {
                DB::table('core_level_grants')->insert(['level' => $level, 'key' => $key]);
            }
        }
        // Kleingruppen-Leiter sind Mitarbeiter: Bedingung zur bestehenden Regel «Mitarbeiter» ergänzen
        $rule = DB::table('core_level_rules')->where('level', 'staff')->first();
        if ($rule) {
            $c = json_decode($rule->conditions, true) ?: [];
            if (! collect($c)->contains(fn ($x) => ($x['type'] ?? '') === 'small_group')) {
                $c[] = LevelRules::defaults()['staff']['conditions'][1];
                DB::table('core_level_rules')->where('level', 'staff')->update(['conditions' => json_encode($c), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('people_member_requests');
    }
};
