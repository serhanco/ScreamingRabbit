<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->json('ai_visibility')->nullable();
        });

        Schema::create('ai_queries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('query', 300);
            $table->boolean('active')->default(true);
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_query_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_query_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('engine', 30);
            $table->string('model', 100)->nullable();
            $table->boolean('cited')->default(false);
            $table->boolean('mentioned')->default(false);
            $table->unsignedSmallInteger('position')->nullable();
            $table->json('sources')->nullable();
            $table->json('competitors')->nullable();
            $table->text('answer')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('checked_at')->index();
            $table->index(['project_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_query_checks');
        Schema::dropIfExists('ai_queries');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('ai_visibility');
        });
    }
};
