<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_memories', function (Blueprint $table) {
            $table->id();
            $table->string('memory_key', 150);
            $table->string('memory_type', 50);
            $table->text('content');
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['memory_type', 'memory_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_memories');
    }
};
