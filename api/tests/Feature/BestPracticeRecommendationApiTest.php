<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BestPracticeRecommendationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_best_practice_list_requires_jwt(): void
    {
        $this->getJson('/api/best-practice-recommendations')
            ->assertStatus(401);
    }

    public function test_can_list_best_practice_recommendations_with_pagination(): void
    {
        $this->createRecommendation(['priority' => 'high']);
        $this->createRecommendation(['priority' => 'low', 'recommendation_key' => 'key-2']);

        $this->withJwt()->getJson('/api/best-practice-recommendations?per_page=1')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2);
    }

    public function test_can_filter_by_status_priority_and_category(): void
    {
        $this->createRecommendation([
            'status' => 'open',
            'priority' => 'high',
            'category' => 'data_quality',
        ]);
        $this->createRecommendation([
            'recommendation_key' => 'key-2',
            'status' => 'resolved',
            'priority' => 'low',
            'category' => 'maintenance_health',
        ]);

        $this->withJwt()->getJson('/api/best-practice-recommendations?status=open&priority=high&category=data_quality')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.category', 'data_quality');
    }

    public function test_can_get_latest_open_recommendations(): void
    {
        $this->createRecommendation(['status' => 'open']);
        $this->createRecommendation(['recommendation_key' => 'key-2', 'status' => 'resolved']);

        $this->withJwt()->getJson('/api/best-practice-recommendations/latest?limit=5')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'open');
    }

    public function test_can_get_summary(): void
    {
        $this->createRecommendation(['priority' => 'high', 'category' => 'data_quality']);
        $this->createRecommendation(['recommendation_key' => 'key-2', 'priority' => 'low', 'category' => 'maintenance_health', 'status' => 'resolved']);

        $this->withJwt()->getJson('/api/best-practice-recommendations/summary')
            ->assertOk()
            ->assertJsonPath('data.status.open', 1)
            ->assertJsonPath('data.status.resolved', 1)
            ->assertJsonPath('data.priority.high', 1)
            ->assertJsonPath('data.category.data_quality', 1);
    }

    public function test_can_show_recommendation_detail(): void
    {
        $id = $this->createRecommendation();

        $this->withJwt()->getJson('/api/best-practice-recommendations/'.$id)
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.issue', 'pH data quality review');
    }

    public function test_detail_returns_not_found(): void
    {
        $this->withJwt()->getJson('/api/best-practice-recommendations/999')
            ->assertStatus(404)
            ->assertJsonPath('errors.id.0', 'The selected best practice recommendation was not found.');
    }

    public function test_can_acknowledge_resolve_and_dismiss_recommendation(): void
    {
        $ackId = $this->createRecommendation();
        $resolveId = $this->createRecommendation(['recommendation_key' => 'key-2']);
        $dismissId = $this->createRecommendation(['recommendation_key' => 'key-3']);

        $this->withJwt()->putJson('/api/best-practice-recommendations/'.$ackId.'/acknowledge')
            ->assertOk()
            ->assertJsonPath('data.status', 'acknowledged');

        $this->withJwt()->putJson('/api/best-practice-recommendations/'.$resolveId.'/resolve')
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved');

        $this->withJwt()->putJson('/api/best-practice-recommendations/'.$dismissId.'/dismiss')
            ->assertOk()
            ->assertJsonPath('data.status', 'dismissed');
    }

    public function test_list_validates_query_params(): void
    {
        $this->withJwt()->getJson('/api/best-practice-recommendations?per_page=200&status=bad')
            ->assertStatus(400)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => ['per_page', 'status']]);
    }

    private function createRecommendation(array $overrides = []): int
    {
        return DB::table('best_practice_recommendations')->insertGetId(array_merge([
            'source_type' => 'ml_prediction',
            'source_id' => '1',
            'recommendation_key' => 'key-1',
            'area' => 'WWTP INLET',
            'asset' => 'PROC05',
            'parameter' => 'ph',
            'category' => 'data_quality',
            'priority' => 'high',
            'issue' => 'pH data quality review',
            'reason' => 'pH value is zero.',
            'recommended_action' => 'Repeat sampling.',
            'recommendation_steps_json' => json_encode(['Repeat sampling.']),
            'evidence_json' => json_encode(['value' => 0]),
            'ai_context_json' => json_encode(['category' => 'data_quality']),
            'status' => 'open',
            'requires_human_confirmation' => true,
            'generated_by' => 'best_practice_engine',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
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
