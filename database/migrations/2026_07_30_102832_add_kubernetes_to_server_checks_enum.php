<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_checks_new', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['cpu', 'ram', 'disk', 'uptime', 'updates', 'ssl', 'docker', 'kubernetes']);
            $table->float('warning_threshold')->default(70);
            $table->float('critical_threshold')->default(90);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_alerted_at')->nullable();
            $table->string('domain')->nullable();
            $table->timestamp('ssl_issued_at')->nullable();
            $table->timestamp('ssl_expires_at')->nullable();
            $table->timestamp('ssl_last_renewed_at')->nullable();
            $table->date('domain_registration_expires_at')->nullable();
            $table->integer('alert_days_before')->default(15);
            $table->timestamps();
        });

        DB::statement('
            INSERT INTO server_checks_new
                (id, server_id, type, warning_threshold, critical_threshold, is_active, last_alerted_at,
                 domain, ssl_issued_at, ssl_expires_at, ssl_last_renewed_at, domain_registration_expires_at,
                 alert_days_before, created_at, updated_at)
            SELECT
                id, server_id, type, warning_threshold, critical_threshold, is_active, last_alerted_at,
                domain, ssl_issued_at, ssl_expires_at, ssl_last_renewed_at, domain_registration_expires_at,
                alert_days_before, created_at, updated_at
            FROM server_checks
        ');

        Schema::drop('server_checks');

        Schema::rename('server_checks_new', 'server_checks');
    }

    public function down(): void
    {
        Schema::create('server_checks_old', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['cpu', 'ram', 'disk', 'uptime', 'updates', 'ssl', 'docker']);
            $table->float('warning_threshold')->default(70);
            $table->float('critical_threshold')->default(90);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_alerted_at')->nullable();
            $table->string('domain')->nullable();
            $table->timestamp('ssl_issued_at')->nullable();
            $table->timestamp('ssl_expires_at')->nullable();
            $table->timestamp('ssl_last_renewed_at')->nullable();
            $table->date('domain_registration_expires_at')->nullable();
            $table->integer('alert_days_before')->default(15);
            $table->timestamps();
        });

        DB::statement("
            INSERT INTO server_checks_old
                (id, server_id, type, warning_threshold, critical_threshold, is_active, last_alerted_at,
                 domain, ssl_issued_at, ssl_expires_at, ssl_last_renewed_at, domain_registration_expires_at,
                 alert_days_before, created_at, updated_at)
            SELECT
                id, server_id, type, warning_threshold, critical_threshold, is_active, last_alerted_at,
                domain, ssl_issued_at, ssl_expires_at, ssl_last_renewed_at, domain_registration_expires_at,
                alert_days_before, created_at, updated_at
            FROM server_checks WHERE type != 'kubernetes'
        ");

        Schema::drop('server_checks');

        Schema::rename('server_checks_old', 'server_checks');
    }
};
