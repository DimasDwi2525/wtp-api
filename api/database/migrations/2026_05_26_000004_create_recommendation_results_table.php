<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendation_results', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 50);
            $table->string('source_id', 100);
            $table->foreignId('rule_id')->constrained('recommendation_rules')->cascadeOnDelete();
            $table->string('area', 100)->nullable();
            $table->string('parameter', 100)->nullable();
            $table->string('priority', 50);
            $table->string('issue', 300);
            $table->text('reason');
            $table->text('recommended_action');
            $table->json('recommendation_steps');
            $table->boolean('requires_human_confirmation')->default(true);
            $table->string('status', 50)->default('open');
            $table->unsignedBigInteger('acknowledged_by')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['source_type', 'source_id', 'rule_id']);
            $table->index(['status', 'priority']);
            $table->index(['area', 'parameter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendation_results');
    }
};
