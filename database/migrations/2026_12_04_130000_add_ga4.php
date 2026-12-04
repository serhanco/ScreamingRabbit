<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('ga4_property', 64)->nullable();
            $table->foreignId('ga4_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('ga4_synced_on')->nullable();
            $table->string('ga4_error', 500)->nullable();
        });

        Schema::create('ga4_source_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('source', 191);
            $table->unsignedInteger('sessions')->default(0);
            $table->unsignedInteger('engaged')->default(0);
            $table->unsignedInteger('key_events')->default(0);
            $table->index(['project_id', 'day']);
        });

        Schema::create('ga4_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->text('page');
            $table->char('page_hash', 40);
            $table->unsignedInteger('sessions')->default(0);
            $table->unsignedInteger('engaged')->default(0);
            $table->unsignedInteger('key_events')->default(0);
            $table->unsignedInteger('ai_sessions')->default(0);
            $table->index(['project_id', 'page_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ga4_pages');
        Schema::dropIfExists('ga4_source_days');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ga4_user_id');
            $table->dropColumn(['ga4_property', 'ga4_synced_on', 'ga4_error']);
        });
    }
};
