<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pods', function (Blueprint $table) {
            $table->string('cpu_usage')->nullable()->after('restarts');
            $table->string('mem_usage')->nullable()->after('cpu_usage');
            $table->timestamp('stats_updated_at')->nullable()->after('mem_usage');
        });
    }

    public function down(): void
    {
        Schema::table('pods', function (Blueprint $table) {
            $table->dropColumn(['cpu_usage', 'mem_usage', 'stats_updated_at']);
        });
    }
};
