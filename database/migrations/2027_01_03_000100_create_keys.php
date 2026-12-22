<?php

use App\Modules\Keys\Keys;
use App\Support\LevelMatrix;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Schlüsselverwaltung statt Freitextfeld «Schlüssel» bei der Person. Die bestehenden Texte werden zerlegt, die Schlüssel angelegt und den Personen
 * zugewiesen; der ursprüngliche Text bleibt an der Ausgabe stehen (source_text), danach fällt die Spalte weg.
 * Bewusst ohne Fremdschlüssel: Die Tabellen überleben das Leeren vor einer kOOL-Migration, Personen behalten dabei ihre ID.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('keys_keys')) {
            Schema::create('keys_keys', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('name', 190);
                $table->string('description', 500)->nullable();
                $table->unsignedInteger('quantity')->nullable();   // Exemplare, leer = nicht bekannt
                $table->boolean('is_active')->default(true);
                $table->string('origin', 10)->nullable();          // kool = nur aus kOOL, noch nie von Hand geändert
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('keys_aliases')) {
            Schema::create('keys_aliases', function (Blueprint $table) {
                $table->string('alias', 190)->collation('utf8mb4_bin')->primary();   // Keys::norm()
                $table->uuid('key_id')->nullable()->index();                         // null = gelöscht, beim Einlesen übergehen
            });
        }
        if (! Schema::hasTable('keys_assignments')) {
            Schema::create('keys_assignments', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('key_id')->index();
                $table->uuid('person_id')->index();
                $table->string('person_name', 190);                // falls es die Person später nicht mehr gibt
                $table->date('issued_on')->nullable();
                $table->date('returned_on')->nullable();
                $table->string('note', 500)->nullable();
                $table->string('source_text', 255)->nullable();    // früherer Freitext
                $table->string('origin', 10)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('returned_by')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasColumn('people_persons', 'key_codes')) {
            // In easychurch von Hand geändert: gehört nicht mehr allein kOOL, die Migration lässt es stehen
            $kool = DB::table('core_external_ids')->where(['source' => Keys::KOOL, 'entity' => 'people.person'])->pluck('local_id')->flip();
            $edited = DB::table('core_audit_log')->where('entity', 'people_person')->where('diff', 'like', '%"key_codes"%')->distinct()->pluck('entity_id')->flip();
            foreach (DB::table('people_persons')->whereNotNull('key_codes')->where('key_codes', '<>', '')->pluck('key_codes', 'id') as $id => $text) {
                Keys::assignText($id, $text, isset($kool[$id]) && ! isset($edited[$id]) ? Keys::KOOL : null);
            }
            Schema::table('people_persons', fn (Blueprint $table) => $table->dropColumn('key_codes'));
        }

        $this->rights();
    }

    /** Wer das Feld «Schlüssel» sah, sieht die Schlüssel weiterhin; wer es ändern konnte, darf ausgeben und zurücknehmen. */
    private function rights(): void
    {
        $read = ['people.fields.sensitive', 'field.people.person.key_codes.read', 'field.people.person.key_codes.write'];
        $write = ['people.fields.sensitive', 'field.people.person.key_codes.write'];

        // Standardrollen: je Recht die niedrigste Stufe
        $low = LevelMatrix::lowest();
        $min = function (array $keys) use ($low) {
            $levels = array_values(array_intersect_key($low, array_flip($keys)));
            usort($levels, fn ($a, $b) => LevelMatrix::rank($a) <=> LevelMatrix::rank($b));

            return $levels[0] ?? null;
        };
        $assign = $min($write);
        if ($assign && isset($low['people.write'])) {
            $assign = LevelMatrix::rank($assign) > LevelMatrix::rank($low['people.write']) ? $assign : $low['people.write'];
        } else {
            $assign = null;
        }
        $levels = ['keys.view' => $min($read), 'keys.assign' => $assign, 'menu.keys' => LevelMatrix::menuDefaultLevel('menu.keys'), 'menu.admin.keys' => $low['menu.admin.resources'] ?? null];
        foreach ($levels as $key => $level) {
            if ($level && ! isset($low[$key])) {
                DB::table('core_level_grants')->insert(['level' => $level, 'key' => $key]);
            }
        }

        // Spezialrechte der Gruppen und Rollen
        $base = DB::table('people_groups')->pluck('grants_level', 'id');
        foreach (DB::table('people_group_grants')->get()->groupBy('group_id') as $id => $rows) {
            $keys = $rows->pluck('key')->all();
            $inherited = ! empty($base[$id]) ? LevelMatrix::inheritedKeys($base[$id]) : [];
            $new = array_filter([
                'keys.view' => (bool) array_intersect($read, $keys),
                'keys.assign' => array_intersect($write, $keys) && (in_array('people.write', $keys, true) || isset($inherited['people.write'])),
                'menu.admin.keys' => in_array('menu.admin.resources', $keys, true),
            ]);
            foreach (array_diff(array_keys($new), $keys) as $key) {
                DB::table('people_group_grants')->insert(['group_id' => $id, 'key' => $key]);
            }
        }
        foreach (DB::table('core_role_permissions')->whereNull('scope_type')->get()->groupBy('role_id') as $id => $rows) {
            $keys = $rows->pluck('permission_key')->all();
            $new = array_filter(['keys.view' => (bool) array_intersect($read, $keys), 'keys.assign' => array_intersect($write, $keys) && in_array('people.write', $keys, true)]);
            foreach (array_diff(array_keys($new), $keys) as $key) {
                DB::table('core_role_permissions')->insert(['role_id' => $id, 'permission_key' => $key]);
            }
        }
        foreach (['core_level_grants', 'people_group_grants'] as $table) {
            DB::table($table)->where('key', 'like', 'field.people.person.key\_codes.%')->delete();
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
