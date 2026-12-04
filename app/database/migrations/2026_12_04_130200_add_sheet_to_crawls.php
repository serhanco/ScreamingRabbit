<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crawls', function (Blueprint $table) {
            $table->string('sheet_url', 255)->nullable();
            $table->string('sheet_state', 16)->nullable();
            $table->string('sheet_error', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('crawls', function (Blueprint $table) {
            $table->dropColumn(['sheet_url', 'sheet_state', 'sheet_error']);
        });
    }
};
