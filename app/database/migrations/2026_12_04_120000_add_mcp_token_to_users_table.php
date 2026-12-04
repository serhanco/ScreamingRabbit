<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('mcp_token', 64)->nullable()->unique();
            $table->timestamp('mcp_token_used_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['mcp_token']);
            $table->dropColumn(['mcp_token', 'mcp_token_used_at']);
        });
    }
};
