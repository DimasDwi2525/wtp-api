<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('best_practice_recommendations', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 100);
            $table->string('source_id', 150);
            $table->string('recommendation_key', 200);
            $table->string('area', 150)->nullable();
            $table->string('asset', 150)->nullable();
            $table->string('parameter', 100)->nullable();
            $table->string('category', 100);
            $table->string('priority', 50);
            $table->string('issue', 300);
            $table->text('reason');
            $table->text('recommended_action');
            $table->json('recommendation_steps_json');
            $table->json('evidence_json')->nullable();
            $table->json('ai_context_json')->nullable();
            $table->string('status', 50)->default('open');
            $table->boolean('requires_human_confirmation')->default(true);
            $table->string('generated_by', 100)->default('best_practice_engine');
            $table->unsignedBigInteger('acknowledged_by')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['recommendation_key']);
            $table->index(['source_type', 'source_id']);
            $table->index(['status', 'priority']);
            $table->index(['category', 'area', 'parameter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('best_practice_recommendations');
    }
};
