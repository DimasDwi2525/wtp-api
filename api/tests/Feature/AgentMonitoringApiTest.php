<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AgentMonitoringApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitoring_events_requires_jwt(): void
    {
        $this->getJson('/api/agent/monitoring/events')
            ->assertStatus(401)
            ->assertJsonPath('errors.token.0', 'Bearer token is required.');
    }

    public function test_can_list_monitoring_events_with_pagination(): void
    {
        DB::table('agent_monitoring_events')->insert([
            [
                'source_table' => 'log_sheet_wtp',
                'source_id' => '1',
                'parameter' => 'ph',
                'value' => 9.1,
                'status' => 'critical',
                'severity' => 'high',
                'message' => 'pH needs review.',
                'detected_by' => 'rule_engine',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'source_table' => 'log_sheet_wtp',
                'source_id' => '2',
                'parameter' => 'cond',
                'value' => 95,
                'status' => 'warning',
                'severity' => 'medium',
                'message' => 'cond needs review.',
                'detected_by' => 'rule_engine',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->withJwt()->getJson('/api/agent/monitoring/events?per_page=1&status=critical')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'critical')
            ->assertJsonPath('data.0.parameter', 'ph');
    }

    public function test_rule_engine_creates_critical_event_after_logsheet_create(): void
    {
        $this->createMasterLocation();

        $this->withJwt()->postJson('/api/log-sheets/wtp', [
            'lokasi' => 'LOC001',
            'shift' => 'Shift 1',
            'ph' => 9.2,
        ])->assertCreated();

        $this->assertDatabaseHas('agent_monitoring_events', [
            'source_table' => 'log_sheet_wtp',
            'parameter' => 'ph',
            'status' => 'critical',
            'severity' => 'high',
        ]);
    }

    public function test_rule_engine_does_not_create_event_for_normal_value(): void
    {
        $this->createMasterLocation();

        $this->withJwt()->postJson('/api/log-sheets/wtp', [
            'lokasi' => 'LOC001',
            'shift' => 'Shift 1',
            'ph' => 7.3,
        ])->assertCreated();

        $this->assertDatabaseCount('agent_monitoring_events', 0);
    }

    public function test_rule_engine_creates_critical_event_after_logsheet_update(): void
    {
        $this->createMasterLocation();
        $id = DB::table('log_sheet_wtp')->insertGetId([
            'lokasi' => 'LOC001',
            'operator_name' => 'Operator A',
            'ph' => 7.3,
        ], 'log_id');

        $this->withJwt()->putJson('/api/log-sheets/wtp/'.$id, [
            'ph' => 9.4,
        ])->assertOk();

        $this->assertDatabaseHas('agent_monitoring_events', [
            'source_table' => 'log_sheet_wtp',
            'source_id' => (string) $id,
            'parameter' => 'ph',
            'status' => 'critical',
        ]);
    }

    public function test_can_get_monitoring_summary_and_acknowledge_event(): void
    {
        $id = DB::table('agent_monitoring_events')->insertGetId([
            'source_table' => 'log_sheet_wtp',
            'source_id' => '1',
            'parameter' => 'ph',
            'value' => 9.1,
            'status' => 'critical',
            'severity' => 'high',
            'message' => 'pH needs review.',
            'detected_by' => 'rule_engine',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withJwt()->getJson('/api/agent/monitoring/events/summary')
            ->assertOk()
            ->assertJsonPath('data.critical', 1)
            ->assertJsonPath('data.unacknowledged', 1);

        $this->withJwt()->putJson('/api/agent/monitoring/events/'.$id.'/acknowledge')
            ->assertOk()
            ->assertJsonPath('data.is_acknowledged', 1);
    }

    public function test_can_create_list_and_get_latest_report(): void
    {
        $this->withJwt()->postJson('/api/agent/reports', [
            'report_type' => 'daily',
            'period_start' => '2025-01-01',
            'period_end' => '2025-01-01',
            'status' => 'warning',
            'summary' => 'Daily analysis needs review.',
            'payload_json' => ['findings' => []],
            'generated_by' => 'codex',
            'generated_at' => '2026-05-25 14:00:00',
        ])
            ->assertCreated()
            ->assertJsonPath('data.report_type', 'daily');

        $this->withJwt()->getJson('/api/agent/reports?per_page=1&report_type=daily')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'warning');

        $this->withJwt()->getJson('/api/agent/reports/latest')
            ->assertOk()
            ->assertJsonPath('data.summary', 'Daily analysis needs review.');
    }

    public function test_report_detail_returns_not_found(): void
    {
        $this->withJwt()->getJson('/api/agent/reports/999')
            ->assertStatus(404)
            ->assertJsonPath('errors.id.0', 'The selected report was not found.');
    }

    public function test_create_report_returns_validation_error(): void
    {
        $this->withJwt()->postJson('/api/agent/reports', [
            'report_type' => 'daily',
        ])
            ->assertStatus(400)
            ->assertJsonValidationErrors(['period_start', 'period_end', 'status', 'summary', 'generated_by']);
    }

    public function test_can_create_and_list_memory(): void
    {
        $this->withJwt()->postJson('/api/agent/memories', [
            'memory_key' => 'boiler_silica_watch',
            'memory_type' => 'observation',
            'content' => 'Watch silica trend for boiler risk analysis.',
            'metadata_json' => ['area' => 'Boiler'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.memory_key', 'boiler_silica_watch');

        $this->withJwt()->getJson('/api/agent/memories?memory_type=observation')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.memory_type', 'observation');
    }

    public function test_can_request_manual_ai_analysis(): void
    {
        $this->withJwt()->postJson('/api/agent/analysis/run', [
            'report_type' => 'daily',
            'period_start' => '2025-01-01',
            'period_end' => '2025-01-01',
            'mode' => 'manual',
        ])
            ->assertCreated()
            ->assertJsonPath('data.request_created', true)
            ->assertJsonPath('data.analysis_request.status', 'pending');
    }

    public function test_can_list_and_show_analysis_requests(): void
    {
        $id = DB::table('agent_analysis_requests')->insertGetId([
            'report_type' => 'daily',
            'period_start' => '2025-01-01',
            'period_end' => '2025-01-01',
            'mode' => 'manual',
            'status' => 'pending',
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withJwt()->getJson('/api/agent/analysis/requests?status=pending')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.report_type', 'daily');

        $this->withJwt()->getJson('/api/agent/analysis/requests/'.$id)
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_manual_ai_analysis_validates_payload(): void
    {
        $this->withJwt()->postJson('/api/agent/analysis/run', [
            'report_type' => 'daily',
            'period_start' => '2025-01-02',
            'period_end' => '2025-01-01',
        ])
            ->assertStatus(400)
            ->assertJsonValidationErrors(['period_end']);
    }

    public function test_health_summary_returns_dashboard_data(): void
    {
        DB::table('agent_monitoring_events')->insert([
            'source_table' => 'log_sheet_wtp',
            'source_id' => '1',
            'parameter' => 'ph',
            'value' => 9.1,
            'status' => 'critical',
            'severity' => 'critical',
            'message' => 'pH needs review.',
            'detected_by' => 'rule_engine',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withJwt()->getJson('/api/agent/health-summary')
            ->assertOk()
            ->assertJsonPath('data.events.critical', 1)
            ->assertJsonCount(1, 'data.latest_critical_events');
    }

    private function createMasterLocation(): void
    {
        DB::table('master_locations')->insert([
            'location_code' => 'LOC001',
            'location_name' => 'DM WATER',
            'ph_min' => 6.5,
            'ph_max' => 8.5,
            'cond_max' => 100,
        ]);
    }

    private function withJwt(): self
    {
        $this->createUser();

        $token = $this->postJson('/api/auth/login', [
            'username' => 'operator',
            'password' => 'secret-password',
        ])->json('data.token.access_token');

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    private function createUser(): void
    {
        if (DB::table('wtp_users')->where('username', 'operator')->exists()) {
            return;
        }

        $userId = DB::table('wtp_users')->insertGetId([
            'username' => 'operator',
            'email' => 'operator@example.com',
            'full_name' => 'Operator A',
            'role_id' => null,
        ], 'user_id');

        DB::table('user_auth')->insert([
            'user_id' => $userId,
            'password_hash' => Hash::make('secret-password'),
        ]);
    }
}
