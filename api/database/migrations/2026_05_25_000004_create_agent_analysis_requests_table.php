<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_analysis_requests', function (Blueprint $table) {
            $table->id();
            $table->string('report_type', 50);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('mode', 50);
            $table->string('status', 50)->default('pending');
            $table->string('data_hash', 128)->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['report_type', 'period_start', 'period_end']);
            $table->index(['status', 'mode']);
            $table->index('data_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_analysis_requests');
    }
};
