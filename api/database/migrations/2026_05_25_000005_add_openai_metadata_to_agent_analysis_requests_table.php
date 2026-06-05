<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_analysis_requests', function (Blueprint $table) {
            $table->string('model', 100)->nullable()->after('data_hash');
            $table->string('openai_response_id', 255)->nullable()->after('model');
            $table->unsignedInteger('input_tokens')->nullable()->after('openai_response_id');
            $table->unsignedInteger('output_tokens')->nullable()->after('input_tokens');
            $table->decimal('cost_estimate', 12, 6)->nullable()->after('output_tokens');
            $table->timestamp('started_at')->nullable()->after('requested_at');
            $table->timestamp('finished_at')->nullable()->after('processed_at');
            $table->unsignedInteger('retry_count')->default(0)->after('finished_at');
        });
    }

    public function down(): void
    {
        Schema::table('agent_analysis_requests', function (Blueprint $table) {
            $table->dropColumn([
                'model',
                'openai_response_id',
                'input_tokens',
                'output_tokens',
                'cost_estimate',
                'started_at',
                'finished_at',
                'retry_count',
            ]);
        });
    }
};
