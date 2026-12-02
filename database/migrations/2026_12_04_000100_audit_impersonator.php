<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Protokoll: Hat ein Administrator mit angenommener Identität gehandelt, steht er hier (user_id = der Benutzer, in dessen Namen). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_audit_log', function (Blueprint $table) {
            $table->unsignedBigInteger('impersonator_id')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('core_audit_log', fn (Blueprint $table) => $table->dropColumn('impersonator_id'));
    }
};
