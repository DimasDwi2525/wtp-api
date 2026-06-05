<?php

namespace Tests\Feature;

use App\Helpers\RecommendationRuleEngine;
use Database\Seeders\RecommendationRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RecommendationRuleEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_rule_seed_creates_initial_best_practice_rules(): void
    {
        $this->seed(RecommendationRuleSeeder::class);

        $this->assertDatabaseHas('recommendation_rules', [
            'rule_key' => 'dm_water_ph_out_of_range',
            'area' => 'DM WATER (MIXED BED OUTLET)',
            'source_type' => 'best_practice',
            'status' => 'draft',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('recommendation_rules', [
            'rule_key' => 'missing_critical_parameter',
            'parameter' => null,
            'condition_type' => 'missing',
        ]);
    }

    public function test_recommendation_rule_matches_monitoring_event_after_logsheet_create(): void
    {
        $this->seed(RecommendationRuleSeeder::class);
        $this->createMasterLocation();

        $this->withJwt()->postJson('/api/log-sheets/wtp', [
            'lokasi' => 'LOC001',
            'shift' => 'Shift 1',
            'ph' => 9.2,
        ])->assertCreated();

        $this->assertDatabaseHas('agent_monitoring_events', [
            'parameter' => 'ph',
            'status' => 'critical',
        ]);
        $this->assertDatabaseHas('recommendation_results', [
            'source_type' => 'monitoring_event',
            'parameter' => 'ph',
            'priority' => 'high',
            'status' => 'open',
            'issue' => 'DM water pH out of range review',
        ]);
    }

    public function test_recommendation_rule_does_not_duplicate_result(): void
    {
        $this->seed(RecommendationRuleSeeder::class);
        $eventId = $this->createMonitoringEvent('ph', 'critical', 'high');

        RecommendationRuleEngine::createForMonitoringEvent($eventId);
        RecommendationRuleEngine::createForMonitoringEvent($eventId);

        $this->assertDatabaseCount('recommendation_results', 1);
    }

    public function test_inactive_rule_is_not_applied(): void
    {
        $this->seed(RecommendationRuleSeeder::class);
        DB::table('recommendation_rules')->where('rule_key', 'dm_water_ph_out_of_range')->update(['is_active' => false]);
        $eventId = $this->createMonitoringEvent('ph', 'critical', 'high');

        RecommendationRuleEngine::createForMonitoringEvent($eventId);

        $this->assertDatabaseCount('recommendation_results', 0);
    }

    public function test_can_list_acknowledge_and_resolve_recommendations(): void
    {
        $id = $this->createRecommendationResult();

        $this->withJwt()->getJson('/api/recommendations?per_page=1&status=open')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.issue', 'DM water pH out of range review');

        $this->withJwt()->getJson('/api/recommendations/summary')
            ->assertOk()
            ->assertJsonPath('data.status.open', 1)
            ->assertJsonPath('data.priority.high', 1);

        $this->withJwt()->putJson('/api/recommendations/'.$id.'/acknowledge')
            ->assertOk()
            ->assertJsonPath('data.status', 'acknowledged');

        $this->withJwt()->putJson('/api/recommendations/'.$id.'/resolve')
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved');
    }

    public function test_recommendation_detail_returns_not_found(): void
    {
        $this->withJwt()->getJson('/api/recommendations/999')
            ->assertStatus(404)
            ->assertJsonPath('errors.id.0', 'The selected recommendation was not found.');
    }

    private function createMonitoringEvent(string $parameter, string $status, string $severity): int
    {
        return DB::table('agent_monitoring_events')->insertGetId([
            'source_table' => 'log_sheet_wtp',
            'source_id' => '1',
            'area' => 'DM WATER (MIXED BED OUTLET)',
            'parameter' => $parameter,
            'value' => 9.2,
            'status' => $status,
            'severity' => $severity,
            'message' => 'pH needs review.',
            'detected_by' => 'rule_engine',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createRecommendationResult(): int
    {
        $this->seed(RecommendationRuleSeeder::class);
        $eventId = $this->createMonitoringEvent('ph', 'critical', 'high');
        RecommendationRuleEngine::createForMonitoringEvent($eventId);

        return DB::table('recommendation_results')->value('id');
    }

    private function createMasterLocation(): void
    {
        DB::table('master_locations')->insert([
            'location_code' => 'LOC001',
            'location_name' => 'DM WATER (MIXED BED OUTLET)',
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
