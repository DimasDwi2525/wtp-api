<?php

namespace Tests\Unit;

use App\Helpers\AgentAnalysisResultValidator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AgentAnalysisResultValidatorTest extends TestCase
{
    public function test_result_validator_accepts_valid_payload(): void
    {
        $payload = $this->validPayload();

        $this->assertSame($payload, AgentAnalysisResultValidator::validate($payload));
    }

    public function test_result_validator_rejects_missing_required_keys(): void
    {
        $payload = $this->validPayload();
        unset($payload['recommended_actions']);

        $this->expectException(InvalidArgumentException::class);

        AgentAnalysisResultValidator::validate($payload);
    }

    public function test_result_validator_rejects_invalid_recommended_action(): void
    {
        $payload = $this->validPayload();
        unset($payload['recommended_actions'][0]['recommended_action']);

        $this->expectException(InvalidArgumentException::class);

        AgentAnalysisResultValidator::validate($payload);
    }

    private function validPayload(): array
    {
        return [
            'overall_status' => 'warning',
            'summary' => 'Needs review.',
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
                    'recommended_action' => 'Repeat sampling.',
                    'assigned_to_role' => 'chemist',
                    'status' => 'open',
                ],
            ],
        ];
    }
}
