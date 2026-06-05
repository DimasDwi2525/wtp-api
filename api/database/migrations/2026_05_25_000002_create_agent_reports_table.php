<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_reports', function (Blueprint $table) {
            $table->id();
            $table->string('report_type', 50);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 50);
            $table->string('summary', 1000);
            $table->json('payload_json')->nullable();
            $table->string('data_hash', 128)->nullable();
            $table->string('generated_by', 50);
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['report_type', 'period_start', 'period_end']);
            $table->index(['status', 'generated_at']);
            $table->index('data_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_reports');
    }
};
