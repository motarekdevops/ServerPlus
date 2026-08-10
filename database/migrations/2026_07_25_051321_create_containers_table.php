<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('containers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('container_id');
            $table->string('name');
            $table->string('image');
            $table->string('status');
            $table->string('state');
            $table->string('ports')->nullable();
            $table->timestamp('docker_created_at')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['server_id', 'container_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('containers');
    }
};
