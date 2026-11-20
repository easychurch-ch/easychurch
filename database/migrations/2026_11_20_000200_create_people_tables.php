<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Personen: Haushalte, Personen, Adressen, Kontakte, Beziehungen.
 * Übernommen aus dem Konzept (9.1): Haushalt trägt die gemeinsame Adresse, Person bleibt schlank.
 * Gespeicherte Werte englisch (Status, Geschlecht …), Anzeige über Übersetzungen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people_households', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('addressee_override')->nullable();
            $table->uuid('main_contact_id')->nullable(); // Person, deren E-Mail für Post an den Haushalt gilt
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('people_persons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('salutation', 64)->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->date('birth_date')->nullable();
            $table->string('gender', 16)->nullable();              // female / male / diverse
            $table->string('status', 16)->default('prospect');      // prospect / friend / member / former / anonymized
            $table->foreignUuid('household_id')->nullable()->constrained('people_households')->nullOnDelete();
            $table->string('household_role', 16)->nullable();      // partner / child / other
            $table->string('marital_status', 16)->nullable();      // single / married / separated / divorced / widowed / partnership
            $table->string('letter_salutation')->nullable();
            $table->string('mailing_preference', 16)->nullable();  // email / letter / sms / whatsapp
            $table->text('notes')->nullable();                      // sensibel
            $table->foreignId('user_id')->nullable()->unique();    // verknüpftes Benutzerkonto
            $table->softDeletes();
            $table->timestamps();
            $table->index(['last_name', 'first_name']);
        });

        Schema::table('people_households', function (Blueprint $table) {
            $table->foreign('main_contact_id')->references('id')->on('people_persons')->nullOnDelete();
        });

        // Adresse am Haushalt oder (abweichend) an der Person; valid_to = null → aktuell
        Schema::create('people_addresses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id')->nullable()->constrained('people_households')->cascadeOnDelete();
            $table->foreignUuid('person_id')->nullable()->constrained('people_persons')->cascadeOnDelete();
            $table->string('street')->nullable();
            $table->string('street2')->nullable();
            $table->string('postal_code', 16)->nullable();
            $table->string('city')->nullable();
            $table->string('country', 2)->default('CH');
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->timestamps();
        });

        Schema::create('people_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->string('type', 16);                         // email / mobile / phone / fax / web / other
            $table->string('value');
            $table->string('label')->nullable();
            $table->boolean('preferred')->default(false);
            $table->string('sensitivity', 16)->default('internal'); // public / internal / sensitive
            $table->timestamps();
            $table->index(['type', 'value']);
        });

        // Ehepartner einmal gespeichert; parent = related_id ist Elternteil von person_id
        Schema::create('people_relationships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('people_persons')->cascadeOnDelete();
            $table->foreignUuid('related_id')->constrained('people_persons')->cascadeOnDelete();
            $table->string('type', 16); // spouse / parent
            $table->timestamps();
            $table->unique(['person_id', 'related_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('people_relationships');
        Schema::dropIfExists('people_contacts');
        Schema::dropIfExists('people_addresses');
        Schema::table('people_households', fn (Blueprint $t) => $t->dropForeign(['main_contact_id']));
        Schema::dropIfExists('people_persons');
        Schema::dropIfExists('people_households');
    }
};
