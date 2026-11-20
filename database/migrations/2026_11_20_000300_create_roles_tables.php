<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rollen und Rechte (wie myChurchPortal): Rollen tragen Rechte (optional auf ein Objekt eingeschränkt),
 * Benutzer bekommen Rollen direkt oder über Plattform-Gruppen. Stufe admin hat alle Rechte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Gruppen aus der Plattform (z. B. DSM), Grundlage für Stufe und Gruppen-Rollen
            $table->json('platform_groups')->nullable()->after('tier');
            $table->timestamp('locked_at')->nullable()->after('last_login_at');
        });

        Schema::create('core_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 80)->unique();
            $table->string('description')->nullable();
            $table->boolean('system')->default(false);
            $table->timestamps();
        });

        Schema::create('core_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('role_id')->constrained('core_roles')->cascadeOnDelete();
            $table->string('permission_key', 80);
            $table->string('scope_type', 40)->nullable();
            $table->string('scope_id', 64)->nullable();
        });

        Schema::create('core_user_roles', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained('core_roles')->cascadeOnDelete();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('core_group_roles', function (Blueprint $table) {
            $table->string('platform_group', 120);
            $table->foreignUuid('role_id')->constrained('core_roles')->cascadeOnDelete();
            $table->primary(['platform_group', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_group_roles');
        Schema::dropIfExists('core_user_roles');
        Schema::dropIfExists('core_role_permissions');
        Schema::dropIfExists('core_roles');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['platform_groups', 'locked_at']));
    }
};
