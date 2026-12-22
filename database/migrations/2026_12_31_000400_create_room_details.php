<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Räume und Material: Verantwortliche sowie Raumordnung und Pläne (siehe App\Modules\Reservations\Rooms).
 * Bewusst ohne Fremdschlüssel: Die Angaben überleben das Leeren vor einer kOOL-Migration, Räume und Personen behalten dabei ihre ID.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reservations_resource_owners')) {
            // Verantwortlich ist entweder eine Person (mit oder ohne Stellvertretung) oder eine Gruppe
            Schema::create('reservations_resource_owners', function (Blueprint $table) {
                $table->uuid('resource_id')->primary();
                $table->uuid('person_id')->nullable()->index();
                $table->uuid('deputy_id')->nullable()->index();
                $table->uuid('group_id')->nullable()->index();
                $table->timestamps();
            });
            // Wer bei Buchungen keine E-Mail will: entscheidet jede verantwortliche Person selber
            Schema::create('reservations_resource_muted', function (Blueprint $table) {
                $table->uuid('resource_id');
                $table->uuid('person_id')->index();
                $table->primary(['resource_id', 'person_id']);
            });
        }
        if (! Schema::hasTable('reservations_resource_files')) {
            Schema::create('reservations_resource_files', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('resource_id')->index();
                $table->string('kind', 16);            // rules = Raumordnung, plan = Situations- oder Gebäudeplan
                $table->string('title', 160);
                $table->string('mime', 60);
                $table->unsignedInteger('size');
                $table->longText('content');           // Base64, damit die Datenbank-Sicherung es mitnimmt
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
