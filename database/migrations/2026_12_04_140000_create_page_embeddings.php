<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_embeddings', function (Blueprint $table) {
            $table->foreignId('page_id')->primary()->constrained('crawl_pages')->cascadeOnDelete();
            $table->foreignId('crawl_id')->constrained()->cascadeOnDelete();
            $table->text('vector');
        });

        Schema::table('crawls', function (Blueprint $table) {
            $table->string('semantic_state', 16)->nullable();
            $table->json('semantic')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_embeddings');
        Schema::table('crawls', function (Blueprint $table) {
            $table->dropColumn(['semantic_state', 'semantic']);
        });
    }
};
