<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgentAnalysisWorkerTest extends TestCase
{
    use RefreshDatabase;

    public function test_worker_processes_pending_request_and_saves_report(): void
    {
        config(['openai.api_key' => 'test-key']);
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response($this->openAiResponse(), 200),
        ]);

        DB::table('agent_analysis_requests')->insert([
            'report_type' => 'daily',
            'period_start' => '2025-01-01',
            'period_end' => '2025-01-01',
            'mode' => 'manual',
            'status' => 'pending',
            'data_hash' => 'hash-1',
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('agent:process-analysis-requests')
            ->assertExitCode(0);

        $this->assertDatabaseHas('agent_analysis_requests', [
            'status' => 'completed',
            'model' => 'gpt-5.4-mini',
            'openai_response_id' => 'resp_test',
            'input_tokens' => 100,
            'output_tokens' => 50,
        ]);
        $this->assertDatabaseHas('agent_reports', [
            'report_type' => 'daily',
            'status' => 'warning',
            'summary' => 'Daily water quality needs review.',
            'data_hash' => 'hash-1',
        ]);
    }

    public function test_worker_marks_request_failed_when_openai_fails(): void
    {
        config(['openai.api_key' => 'test-key']);
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response(['error' => ['message' => 'bad request']], 500),
        ]);

        DB::table('agent_analysis_requests')->insert([
            'report_type' => 'daily',
            'period_start' => '2025-01-01',
            'period_end' => '2025-01-01',
            'mode' => 'manual',
            'status' => 'pending',
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('agent:process-analysis-requests')
            ->assertExitCode(0);

        $this->assertDatabaseHas('agent_analysis_requests', [
            'status' => 'failed',
            'model' => 'gpt-5.4-mini',
        ]);
        $this->assertDatabaseCount('agent_reports', 0);
    }

    public function test_worker_skips_openai_when_matching_data_hash_report_exists(): void
    {
        config(['openai.api_key' => 'test-key']);
        Http::preventStrayRequests();

        DB::table('agent_reports')->insert([
            'report_type' => 'daily',
            'period_start' => '2025-01-01',
            'period_end' => '2025-01-01',
            'status' => 'normal',
            'summary' => 'Already current.',
            'payload_json' => json_encode($this->validPayload('normal')),
            'data_hash' => 'hash-same',
            'generated_by' => 'manual',
            'generated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('agent_analysis_requests')->insert([
            'report_type' => 'daily',
            'period_start' => '2025-01-01',
            'period_end' => '2025-01-01',
            'mode' => 'manual',
            'status' => 'pending',
            'data_hash' => 'hash-same',
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('agent:process-analysis-requests')
            ->assertExitCode(0);

        $this->assertDatabaseHas('agent_analysis_requests', [
            'status' => 'completed',
            'data_hash' => 'hash-same',
        ]);
        $this->assertDatabaseCount('agent_reports', 1);
    }

    public function test_worker_uses_critical_model_for_critical_incident(): void
    {
        config(['openai.api_key' => 'test-key']);
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response($this->openAiResponse('critical'), 200),
        ]);

        DB::table('agent_analysis_requests')->insert([
            'report_type' => 'critical_incident',
            'period_start' => '2025-01-01',
            'period_end' => '2025-01-01',
            'mode' => 'critical_trigger',
            'status' => 'pending',
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('agent:process-analysis-requests')
            ->assertExitCode(0);

        $this->assertDatabaseHas('agent_analysis_requests', [
            'status' => 'completed',
            'model' => 'gpt-5.4',
        ]);
        Http::assertSent(fn ($request) => $request['model'] === 'gpt-5.4');
    }

    private function openAiResponse(string $status = 'warning'): array
    {
        return [
            'id' => 'resp_test',
            'output_text' => json_encode($this->validPayload($status)),
            'usage' => [
                'input_tokens' => 100,
                'output_tokens' => 50,
            ],
        ];
    }

    private function validPayload(string $status): array
    {
        return [
            'overall_status' => $status,
            'summary' => $status === 'critical' ? 'Critical incident needs immediate review.' : 'Daily water quality needs review.',
            'findings' => [],
            'compliance' => [],
            'outliers' => [],
            'shift_analysis' => [],
            'trend_analysis' => [],
            'process_performance' => [],
            'boiler_steam_risk' => [],
            'data_quality' => [],
            'recommended_actions' => [
                [
                    'priority' => 'high',
                    'area' => 'DM Water',
                    'issue' => 'pH needs review',
                    'reason' => 'pH is close to standard limit.',
                    'recommended_action' => 'Repeat sampling and review chemical dosing.',
                    'assigned_to_role' => 'chemist',
                    'status' => 'open',
                ],
            ],
        ];
    }
}
