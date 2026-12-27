<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deployments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('template');
            $table->string('type');
            $table->text('content');
            $table->text('output')->nullable();
            $table->boolean('success');
            $table->timestamps();
        });

        DB::table('resource_templates')->where('type', 'terraform')->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('deployments');
    }
};
