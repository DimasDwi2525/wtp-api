<?php

namespace Tests\Feature;

use App\Helpers\BestPracticeAiExplanationPromptBuilder;
use App\Helpers\BestPracticeAiExplanationResultValidator;
use App\Helpers\BestPracticeTemplateExplanationProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class BestPracticeAiExplanationTest extends TestCase
{
    use RefreshDatabase;

    public function test_prompt_builder_contains_safety_instruction(): void
    {
        $prompt = BestPracticeAiExplanationPromptBuilder::systemPrompt();

        $this->assertStringContainsString('Never recommend automatic dosing changes', $prompt);
        $this->assertStringContainsString('human confirmation', $prompt);
    }

    public function test_validator_accepts_valid_payload(): void
    {
        $payload = BestPracticeAiExplanationResultValidator::validate($this->validPayload());

        $this->assertSame('Ulangi sampling.', $payload['suggested_action']);
    }

    public function test_validator_rejects_missing_required_payload(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BestPracticeAiExplanationResultValidator::validate(['risk_summary' => 'Missing fields']);
    }

    public function test_request_ai_explanation_requires_jwt(): void
    {
        config(['best_practice.ai_agent_enabled' => true]);
        $id = $this->createRecommendation();

        $this->postJson('/api/best-practice-recommendations/'.$id.'/ai-explanations/run')
            ->assertStatus(401);
    }

    public function test_request_ai_explanation_is_disabled_until_ai_agent_is_enabled(): void
    {
        $id = $this->createRecommendation();

        $this->withJwt()->postJson('/api/best-practice-recommendations/'.$id.'/ai-explanations/run')
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'AI agent analysis is not enabled');
    }

    public function test_can_request_and_list_ai_explanations(): void
    {
        config(['best_practice.ai_agent_enabled' => true]);
        $id = $this->createRecommendation();

        $this->withJwt()->postJson('/api/best-practice-recommendations/'.$id.'/ai-explanations/run', [
            'language' => 'id',
            'audience' => 'operator',
        ])->assertCreated()
            ->assertJsonPath('data.request_created', true)
            ->assertJsonPath('data.ai_explanation.status', 'pending');

        $this->withJwt()->getJson('/api/best-practice-recommendations/'.$id.'/ai-explanations')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'pending');
    }

    public function test_request_ai_explanation_does_not_duplicate_without_force(): void
    {
        config(['best_practice.ai_agent_enabled' => true]);
        $id = $this->createRecommendation();

        $this->withJwt()->postJson('/api/best-practice-recommendations/'.$id.'/ai-explanations/run')
            ->assertCreated();
        $this->withJwt()->postJson('/api/best-practice-recommendations/'.$id.'/ai-explanations/run')
            ->assertOk()
            ->assertJsonPath('data.request_created', false);

        $this->assertDatabaseCount('best_practice_ai_explanations', 1);
    }

    public function test_worker_processes_pending_ai_explanation(): void
    {
        config(['best_practice.ai_agent_enabled' => true]);
        config(['openai.api_key' => 'test-key']);
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'id' => 'resp_bp',
                'output_text' => json_encode($this->validPayload()),
                'usage' => [
                    'input_tokens' => 20,
                    'output_tokens' => 30,
                ],
            ], 200),
        ]);

        $recommendationId = $this->createRecommendation();
        DB::table('best_practice_ai_explanations')->insert([
            'recommendation_id' => $recommendationId,
            'status' => 'pending',
            'language' => 'id',
            'audience' => 'operator',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('best-practice:process-ai-explanations')
            ->assertExitCode(0);

        $this->assertDatabaseHas('best_practice_ai_explanations', [
            'recommendation_id' => $recommendationId,
            'status' => 'completed',
            'model' => 'gpt-5.4-mini',
            'risk_summary' => 'Nilai pH perlu validasi ulang.',
            'suggested_action' => 'Ulangi sampling.',
        ]);
    }

    public function test_worker_marks_failed_when_openai_fails(): void
    {
        config(['best_practice.ai_agent_enabled' => true]);
        config(['openai.api_key' => 'test-key']);
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response(['error' => 'failed'], 500),
        ]);

        $recommendationId = $this->createRecommendation();
        DB::table('best_practice_ai_explanations')->insert([
            'recommendation_id' => $recommendationId,
            'status' => 'pending',
            'language' => 'id',
            'audience' => 'operator',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('best-practice:process-ai-explanations')
            ->assertExitCode(0);

        $this->assertDatabaseHas('best_practice_ai_explanations', [
            'recommendation_id' => $recommendationId,
            'status' => 'failed',
            'model' => 'gpt-5.4-mini',
        ]);
    }

    public function test_template_provider_generates_operator_guidance_payload(): void
    {
        $recommendationId = $this->createRecommendation();
        $recommendation = DB::table('best_practice_recommendations')->where('id', $recommendationId)->first();

        $payload = BestPracticeTemplateExplanationProvider::makePayload($recommendation);

        $this->assertStringContainsString('kualitas data', $payload['risk_summary']);
        $this->assertStringContainsString('Validasi ulang', $payload['suggested_action']);
        $this->assertNotEmpty($payload['operator_steps']);
        $this->assertStringContainsString('belum tervalidasi', $payload['safety_note']);
    }

    private function validPayload(): array
    {
        return [
            'risk_summary' => 'Nilai pH perlu validasi ulang.',
            'explanation' => 'Nilai pH terlihat tidak wajar untuk kondisi proses.',
            'suggested_action' => 'Ulangi sampling.',
            'operator_steps' => [
                'Cek nilai asli.',
                'Ulangi sampling.',
                'Cek kalibrasi alat.',
            ],
            'safety_note' => 'Jangan lakukan adjustment sebelum hasil dikonfirmasi.',
        ];
    }

    private function createRecommendation(): int
    {
        return DB::table('best_practice_recommendations')->insertGetId([
            'source_type' => 'ml_prediction',
            'source_id' => '1',
            'recommendation_key' => 'key-ai',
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
