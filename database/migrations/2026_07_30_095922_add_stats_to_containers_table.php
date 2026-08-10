<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->float('cpu_percent')->nullable()->after('status');
            $table->string('mem_usage')->nullable()->after('cpu_percent');
            $table->float('mem_percent')->nullable()->after('mem_usage');
            $table->timestamp('stats_updated_at')->nullable()->after('mem_percent');
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropColumn(['cpu_percent', 'mem_usage', 'mem_percent', 'stats_updated_at']);
        });
    }
};
