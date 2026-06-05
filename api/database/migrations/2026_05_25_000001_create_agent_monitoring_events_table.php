<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_monitoring_events', function (Blueprint $table) {
            $table->id();
            $table->string('source_table', 100);
            $table->string('source_id', 100);
            $table->timestamp('log_date')->nullable();
            $table->string('shift', 50)->nullable();
            $table->string('area', 100)->nullable();
            $table->string('parameter', 100);
            $table->decimal('value', 18, 6)->nullable();
            $table->decimal('standard_min', 18, 6)->nullable();
            $table->decimal('standard_max', 18, 6)->nullable();
            $table->string('status', 50);
            $table->string('severity', 50);
            $table->text('message');
            $table->string('detected_by', 50)->default('rule_engine');
            $table->boolean('is_acknowledged')->default(false);
            $table->unsignedBigInteger('acknowledged_by')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->index(['source_table', 'source_id']);
            $table->index(['status', 'severity']);
            $table->index(['log_date', 'area']);
            $table->index('is_acknowledged');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_monitoring_events');
    }
};
