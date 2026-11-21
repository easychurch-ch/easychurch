<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Infoseiten (Markdown) und externe Links (Homepage, Ordner …) im Portal – wie myChurchPortal (portal_page, portal_link).
 * Sichtbarkeit: public (alle), community (angemeldet), staff (ab Stufe staff).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_pages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 80)->unique();
            $table->string('title');
            $table->longText('content_markdown')->nullable();
            $table->string('visibility', 12)->default('community');
            $table->integer('sort_order')->default(100);
            $table->boolean('published')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['visibility', 'published']);
        });
        Schema::create('portal_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->string('url', 500);
            $table->string('description')->nullable();
            $table->string('visibility', 12)->default('community');
            $table->integer('sort_order')->default(100);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_links');
        Schema::dropIfExists('portal_pages');
    }
};
