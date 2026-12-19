<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plugins: eigene kleine Apps (eigenes Repository, eigener Ordner unter plugins/<id>), eingebettet unter /apps/<id>.
 * core_plugins: installierte Plugins mit Manifest, Quelle, freigegebenen Scopes, Schlüssel (nur Hash) und Geheimnis (verschlüsselt).
 * core_plugin_todos: offene Aufgaben, die ein Plugin über die Plugin-API meldet (Ampel).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_plugins', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('name', 120);
            $table->string('version', 40);
            $table->text('description')->nullable();
            $table->json('manifest');
            $table->string('source_type', 10);            // git | zip
            $table->string('source_repo', 200)->nullable(); // besitzer/name auf GitHub
            $table->string('source_ref', 120)->nullable();  // Tag oder Branch; leer = neuestes Release
            $table->string('url', 500)->nullable();         // abweichende Adresse des Plugins (sonst plugins/<id>/)
            $table->boolean('active')->default(true);
            $table->json('scopes');                          // von der Systemadministration freigegebene Scopes
            $table->string('api_key_hash', 64)->unique();
            $table->text('secret');                          // verschlüsselt (Crypt): signiert Start-Tickets und Hook-Aufrufe
            $table->string('latest_version', 40)->nullable();
            $table->timestamp('latest_checked_at')->nullable();
            $table->string('latest_error', 255)->nullable();
            $table->foreignId('installed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('core_plugin_todos', function (Blueprint $table) {
            $table->string('plugin_id', 64);
            $table->string('key', 64);
            $table->string('permission', 64)->nullable();   // Recht innerhalb des Plugins (z. B. admin → plugin.<id>.admin)
            $table->string('level', 10)->default('orange');
            $table->string('text', 200);
            $table->unsignedInteger('count')->default(1);
            $table->string('path', 200)->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->primary(['plugin_id', 'key']);
            $table->foreign('plugin_id')->references('id')->on('core_plugins')->cascadeOnDelete();
        });

        // Menüpunkt «Plugins» der Systemadministration: wie die übrigen Seiten dort ab Gemeindeleitung sichtbar (ändern nur mit admin.plugins)
        if (DB::table('core_level_grants')->exists() && ! DB::table('core_level_grants')->where('key', 'menu.admin.plugins')->exists()) {
            DB::table('core_level_grants')->insert(['level' => 'leadership', 'key' => 'menu.admin.plugins']);
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
