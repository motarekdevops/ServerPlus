<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('namespace');
            $table->string('name');
            $table->string('uid');
            $table->string('phase');
            $table->unsignedInteger('restarts')->default(0);
            $table->string('node')->nullable();
            $table->timestamp('k8s_created_at')->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['server_id', 'uid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pods');
    }
};
