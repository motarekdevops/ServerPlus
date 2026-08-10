<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('container_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('container_id')->constrained()->cascadeOnDelete();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('event_type');
            $table->string('from_state')->nullable();
            $table->string('to_state');
            $table->string('triggered_by')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['container_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('container_events');
    }
};
