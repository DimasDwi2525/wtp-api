<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ml_prediction_results', function (Blueprint $table) {
            $table->id();
            $table->string('model_key', 100);
            $table->string('model_version', 50)->default('v1');
            $table->string('prediction_type', 100);
            $table->string('source_table', 100)->nullable();
            $table->string('source_id', 100)->nullable();
            $table->string('area', 150)->nullable();
            $table->string('asset', 150)->nullable();
            $table->string('parameter', 100)->nullable();
            $table->string('risk_level', 50);
            $table->decimal('confidence', 5, 4)->nullable();
            $table->json('prediction_json')->nullable();
            $table->json('recommended_action_json')->nullable();
            $table->boolean('requires_human_confirmation')->default(true);
            $table->timestamp('predicted_at')->nullable();
            $table->timestamps();

            $table->index(['model_key', 'prediction_type']);
            $table->index(['source_table', 'source_id']);
            $table->index(['risk_level', 'predicted_at']);
            $table->index(['area', 'parameter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ml_prediction_results');
    }
};
