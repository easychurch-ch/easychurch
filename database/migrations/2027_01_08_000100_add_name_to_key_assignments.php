<?php

use App\Modules\Keys\Keys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Schlüssel im Schliesssystem = Name nach der Namenschablone + Nummer (Bezeichnung des Schlüssels). Der Name steht darum an jeder Ausgabe. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('keys_assignments', 'key_name')) {
            Schema::table('keys_assignments', function (Blueprint $table) {
                $table->string('key_name', 190)->nullable()->after('key_id');
                $table->index(['key_name', 'key_id']);
            });
        }
        Keys::refreshNames();
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
