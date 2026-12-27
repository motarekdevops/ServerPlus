<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Encrypted payloads (e.g. a Telegram bot token) can be longer than 255 chars.
        Schema::table('settings', function (Blueprint $table) {
            $table->text('telegram_bot_token')->nullable()->change();
        });

        Schema::table('check_results', function (Blueprint $table) {
            $table->index('created_at');
        });

        Schema::table('alerts', function (Blueprint $table) {
            $table->index(['is_resolved', 'created_at']);
        });

        Schema::table('server_commands', function (Blueprint $table) {
            $table->index('executed_at');
        });
    }

    public function down(): void
    {
        Schema::table('check_results', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });

        Schema::table('alerts', function (Blueprint $table) {
            $table->dropIndex(['is_resolved', 'created_at']);
        });

        Schema::table('server_commands', function (Blueprint $table) {
            $table->dropIndex(['executed_at']);
        });
    }
};
