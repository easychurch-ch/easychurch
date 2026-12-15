<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Chat mit Kanälen (wie Microsoft Teams). Kanäle richtet nur ein, wer das Recht chat.manage hat (Administrator).
 * Ausgangskanäle: «Feedback und Ideen» und «Support». Menüpunkt und Recht «Chat nutzen» gelten ab Mitglied.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_channels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80);
            $table->string('slug', 90)->unique();
            $table->string('description', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['channel_id', 'created_at']);
        });

        $channels = [
            ['Feedback und Ideen', 'Was gefällt dir, was nicht, was soll easychurch können?'],
            ['Support', 'Etwas klappt nicht oder du brauchst Hilfe? Frag hier.'],
        ];
        foreach ($channels as $i => [$name, $desc]) {
            DB::table('chat_channels')->insert([
                'id' => (string) Str::uuid7(), 'name' => $name, 'slug' => Str::slug($name), 'description' => $desc, 'sort_order' => $i + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Menüpunkt und Recht für bestehende Installationen: ab Mitglied (Matrix wird sonst erst beim Speichern ergänzt)
        foreach (['menu.chat', 'chat.use'] as $key) {
            if (! DB::table('core_level_grants')->where('key', $key)->exists()) {
                DB::table('core_level_grants')->insert(['level' => 'member', 'key' => $key]);
            }
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
