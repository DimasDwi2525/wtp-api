<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('best_practice_ai_explanations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recommendation_id')->constrained('best_practice_recommendations')->cascadeOnDelete();
            $table->string('status', 50)->default('pending');
            $table->string('model', 100)->nullable();
            $table->string('language', 10)->default('id');
            $table->string('audience', 50)->default('operator');
            $table->text('risk_summary')->nullable();
            $table->text('explanation')->nullable();
            $table->text('suggested_action')->nullable();
            $table->json('operator_steps_json')->nullable();
            $table->json('source_context_json')->nullable();
            $table->json('ai_response_json')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['recommendation_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('best_practice_ai_explanations');
    }
};
