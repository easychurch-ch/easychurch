<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Infoseiten (News auf der Übersicht, aus dem Prototyp) und Registrierungsanfragen. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_news', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->mediumText('body_html')->nullable();   // einfaches, bereinigtes HTML
            $table->string('author', 120)->nullable();
            $table->date('published_on')->nullable();
            $table->boolean('is_visible')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('core_registrations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('first_name', 120);
            $table->string('last_name', 120);
            $table->string('email', 190);
            $table->string('username', 80)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 16)->default('pending');   // pending / approved / rejected
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_registrations');
        Schema::dropIfExists('portal_news');
    }
};
