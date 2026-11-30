<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kontaktanfragen an Personen ohne Konto gehen ans Sekretariat (via = office, Recht people.contact.approve, Standard ab «Angestellte»).
 * Neuer Menüpunkt Personen → Kontaktanfragen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people_contact_requests', function (Blueprint $table) {
            $table->string('via', 8)->default('person')->after('requested_by');   // person | office
            $table->foreignId('decided_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->index(['via', 'status']);
        });
        foreach (['people.contact.approve' => 'employee', 'menu.people.contacts' => 'member'] as $key => $level) {
            if (! DB::table('core_level_grants')->where('key', $key)->exists()) {
                DB::table('core_level_grants')->insert(['level' => $level, 'key' => $key]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('people_contact_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('decided_by');
            $table->dropIndex(['via', 'status']);
            $table->dropColumn('via');
        });
    }
};
