<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BestPracticeRecommendationEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_generates_recommendation_from_ml_data_quality_anomaly(): void
    {
        $this->createMlPrediction('anomaly_detection', 'high', [
            'value' => 0.0,
            'reason' => 'Latest value is anomalous based on robust_z_score.',
            'signals' => ['triggered' => ['robust_z_score']],
        ], parameter: 'ph');

        Artisan::call('best-practice:generate-recommendations', ['--source' => 'ml']);

        $this->assertDatabaseHas('best_practice_recommendations', [
            'source_type' => 'ml_prediction',
            'category' => 'data_quality',
            'priority' => 'high',
            'parameter' => 'ph',
            'status' => 'open',
        ]);

        $this->assertDatabaseHas('best_practice_ai_explanations', [
            'status' => 'completed',
            'model' => 'template-provider-v1',
            'suggested_action' => 'Validasi ulang sumber data dan ulangi sampling sebelum melakukan perubahan proses.',
        ]);
    }

    public function test_command_generates_recommendation_from_predictive_alert(): void
    {
        $this->createMlPrediction('predictive_alert', 'medium', [
            'reason' => 'Predictive alert triggered by projected_above_max.',
            'signals' => ['triggered' => ['projected_above_max']],
        ], parameter: 'cond');

        Artisan::call('best-practice:generate-recommendations', ['--source' => 'ml']);

        $this->assertDatabaseHas('best_practice_recommendations', [
            'category' => 'predictive_alert',
            'priority' => 'medium',
            'parameter' => 'cond',
        ]);
    }

    public function test_command_generates_recommendation_from_maintenance_health(): void
    {
        $this->createMlPrediction('predictive_maintenance_health', 'high', [
            'health_score' => 30,
            'estimated_condition' => 'possible early fouling or clogging',
            'signals' => ['triggered' => ['delta_p_increasing', 'flow_decreasing']],
        ], area: 'SWRO_UF', asset: 'SWRO1', parameter: 'health_score');

        Artisan::call('best-practice:generate-recommendations', ['--source' => 'ml']);

        $this->assertDatabaseHas('best_practice_recommendations', [
            'category' => 'maintenance_health',
            'priority' => 'high',
            'asset' => 'SWRO1',
            'parameter' => 'health_score',
        ]);
    }

    public function test_command_generates_recommendation_from_monitoring_event(): void
    {
        DB::table('agent_monitoring_events')->insert([
            'source_table' => 'log_sheet_wtp',
            'source_id' => '1',
            'area' => 'DM WATER (MIXED BED OUTLET)',
            'parameter' => 'ph',
            'value' => 9.2,
            'status' => 'critical',
            'severity' => 'high',
            'message' => 'pH is outside standard range.',
            'detected_by' => 'rule_engine',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Artisan::call('best-practice:generate-recommendations', ['--source' => 'monitoring']);

        $this->assertDatabaseHas('best_practice_recommendations', [
            'source_type' => 'monitoring_event',
            'category' => 'compliance',
            'priority' => 'high',
            'parameter' => 'ph',
        ]);
    }

    public function test_command_does_not_duplicate_existing_recommendation(): void
    {
        $this->createMlPrediction('predictive_alert', 'medium', [
            'reason' => 'Predictive alert triggered by projected_above_max.',
        ]);

        Artisan::call('best-practice:generate-recommendations', ['--source' => 'ml']);
        Artisan::call('best-practice:generate-recommendations', ['--source' => 'ml']);

        $this->assertDatabaseCount('best_practice_recommendations', 1);
    }

    public function test_command_rejects_invalid_source(): void
    {
        $exitCode = Artisan::call('best-practice:generate-recommendations', ['--source' => 'bad-source']);

        $this->assertSame(1, $exitCode);
    }

    private function createMlPrediction(
        string $predictionType,
        string $riskLevel,
        array $predictionJson,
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
            'recommended_action_json' => json_encode([
                'summary' => 'Review condition before operational adjustment.',
                'steps' => ['Repeat sampling.', 'Verify instrument.'],
            ]),
            'requires_human_confirmation' => true,
            'predicted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
