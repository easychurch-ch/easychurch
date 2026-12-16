<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Der Entwurf merkt sich, für welche Dienste er geplant wurde (leer = alle). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rota_drafts', fn (Blueprint $t) => $t->text('duty_ids')->nullable()->after('to_date'));
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
