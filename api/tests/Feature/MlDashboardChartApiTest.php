<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MlDashboardChartApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_chart_data_requires_jwt(): void
    {
        $this->getJson('/api/ml/dashboard/chart-data')
            ->assertStatus(401);
    }

    public function test_chart_data_rejects_invalid_filters(): void
    {
        $this->withJwt()
            ->getJson('/api/ml/dashboard/chart-data?priority=urgent')
            ->assertStatus(400)
            ->assertJsonPath('success', false);
    }

    public function test_chart_data_returns_all_ml_chart_panels(): void
    {
        $this->createPrediction('anomaly_detection', [
            'value' => 0,
            'log_date' => '2026-05-26',
            'signals' => ['triggered' => ['robust_z_score']],
        ], riskLevel: 'high', parameter: 'ph');
        $this->createPrediction('predictive_alert', [
            'value' => 7.8,
            'projected_value' => 8.6,
            'log_date' => '2026-05-26',
            'standard_min' => 6.5,
            'standard_max' => 8.5,
            'signals' => ['triggered' => ['projected_above_max']],
        ], riskLevel: 'medium', parameter: 'ph');
        $this->createPrediction('process_correlation_optimizer', [
            'scenario' => 'wwtp_inlet_ph_to_outlet_ph',
            'source_area' => 'WWTP INLET',
            'source_parameter' => 'ph',
            'target_area' => 'WWTP outlet',
            'target_parameter' => 'ph',
            'correlation_score' => 0.82,
            'sample_count' => 45,
            'lag_steps' => 1,
        ], riskLevel: 'medium', parameter: 'ph');
        $this->createPrediction('predictive_maintenance_health', [
            'health_score' => 35,
            'period_end' => '2026-05-26',
            'estimated_condition' => 'possible early fouling or clogging',
            'signals' => ['triggered' => ['delta_p_increasing']],
        ], riskLevel: 'high', area: 'SWRO_UF', asset: 'SWRO1', parameter: 'health_score');
        $recommendationId = $this->createRecommendation();
        $this->createExplanation($recommendationId);

        $this->withJwt()
            ->getJson('/api/ml/dashboard/chart-data?date_from=2026-05-01&date_to=2026-05-31')
            ->assertOk()
            ->assertJsonPath('data.summary.total_ml_predictions', 4)
            ->assertJsonPath('data.summary.total_recommendations', 1)
            ->assertJsonPath('data.charts.anomaly_detection.chart_type', 'line_anomaly')
            ->assertJsonPath('data.charts.predictive_alert.chart_type', 'forecast_threshold')
            ->assertJsonPath('data.charts.process_correlation.chart_type', 'scatter_correlation')
            ->assertJsonPath('data.charts.maintenance_health.chart_type', 'maintenance_health')
            ->assertJsonPath('data.charts.anomaly_detection.series.0.data.0.is_anomaly', true)
            ->assertJsonPath('data.charts.predictive_alert.series.1.data.0.y', 8.6)
            ->assertJsonPath('data.charts.process_correlation.series.0.data.0.y', 0.82)
            ->assertJsonPath('data.charts.maintenance_health.series.0.data.0.y', 35)
            ->assertJsonPath('data.recommendations.0.suggestion', 'Ulangi sampling sebelum adjustment.')
            ->assertJsonPath('data.recommendations.0.safety_note', 'Jangan lakukan adjustment otomatis.');
    }

    public function test_chart_data_can_filter_by_category(): void
    {
        $this->createPrediction('anomaly_detection', [
            'value' => 0,
            'log_date' => '2026-05-26',
        ], riskLevel: 'high', parameter: 'ph');
        $this->createPrediction('predictive_alert', [
            'value' => 7.8,
            'projected_value' => 8.6,
            'log_date' => '2026-05-26',
        ], riskLevel: 'medium', parameter: 'ph');

        $this->withJwt()
            ->getJson('/api/ml/dashboard/chart-data?category=predictive_alert')
            ->assertOk()
            ->assertJsonPath('data.summary.total_ml_predictions', 1)
            ->assertJsonPath('data.summary.predictive_alert_count', 1)
            ->assertJsonPath('data.summary.anomaly_count', 0);
    }

    private function createPrediction(
        string $predictionType,
        array $predictionJson,
        string $riskLevel = 'high',
        string $area = 'WWTP INLET',
        string $asset = 'PROC05',
        string $parameter = 'ph',
    ): int {
        return DB::table('ml_prediction_results')->insertGetId([
            'model_key' => 'test_model',
            'model_version' => 'v1',
            'prediction_type' => $predictionType,
            'source_table' => 'log_sheet_ro_process',
            'source_id' => '1',
            'area' => $area,
            'asset' => $asset,
            'parameter' => $parameter,
            'risk_level' => $riskLevel,
            'confidence' => 0.95,
            'prediction_json' => json_encode($predictionJson),
            'recommended_action_json' => json_encode(['summary' => 'Review condition.']),
            'requires_human_confirmation' => true,
            'predicted_at' => '2026-05-26 08:00:00',
            'created_at' => '2026-05-26 08:00:00',
            'updated_at' => '2026-05-26 08:00:00',
        ]);
    }

    private function createRecommendation(): int
    {
        return DB::table('best_practice_recommendations')->insertGetId([
            'source_type' => 'ml_prediction',
            'source_id' => '1',
            'recommendation_key' => 'ml-dashboard-key',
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
            'created_at' => '2026-05-26 08:00:00',
            'updated_at' => '2026-05-26 08:00:00',
        ]);
    }

    private function createExplanation(int $recommendationId): void
    {
        DB::table('best_practice_ai_explanations')->insert([
            'recommendation_id' => $recommendationId,
            'status' => 'completed',
            'model' => 'template-provider-v1',
            'language' => 'id',
            'audience' => 'operator',
            'risk_summary' => 'Nilai pH perlu validasi ulang.',
            'explanation' => 'Nilai pH terlihat tidak wajar.',
            'suggested_action' => 'Ulangi sampling sebelum adjustment.',
            'operator_steps_json' => json_encode(['Cek nilai asli.', 'Ulangi sampling.']),
            'source_context_json' => json_encode(['source' => 'test']),
            'ai_response_json' => json_encode([
                'provider' => 'template',
                'payload' => [
                    'safety_note' => 'Jangan lakukan adjustment otomatis.',
                ],
            ]),
            'generated_at' => '2026-05-26 08:01:00',
            'created_at' => '2026-05-26 08:01:00',
            'updated_at' => '2026-05-26 08:01:00',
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
