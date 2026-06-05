<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendation_rules', function (Blueprint $table) {
            $table->id();
            $table->string('rule_key', 100)->unique();
            $table->string('title', 200);
            $table->string('area', 100)->nullable();
            $table->string('parameter', 100)->nullable();
            $table->string('condition_type', 100);
            $table->string('severity', 50)->nullable();
            $table->string('source_type', 50)->default('best_practice');
            $table->string('recommendation_type', 50)->default('review_action');
            $table->json('recommendation_steps');
            $table->boolean('requires_human_confirmation')->default(true);
            $table->string('status', 50)->default('draft');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['parameter', 'condition_type']);
            $table->index(['severity', 'is_active']);
            $table->index(['source_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendation_rules');
    }
};
