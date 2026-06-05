<?php

namespace App\Helpers;

class BestPracticeRecommendationMapper
{
    public static function fromMonitoringEvent(object $event): array
    {
        $category = self::monitoringCategory($event);
        $priority = self::priorityFromSeverity($event->severity ?? 'low');
        $issue = trim(sprintf('%s %s requires review', strtoupper((string) $event->parameter), (string) $event->status));
        $steps = self::stepsForCategory($category, (string) $event->parameter);

        return [
            'source_type' => 'monitoring_event',
            'source_id' => (string) $event->id,
            'recommendation_key' => self::recommendationKey('monitoring_event', $event->id, $category, $event),
            'area' => $event->area ?? null,
            'asset' => null,
            'parameter' => $event->parameter ?? null,
            'category' => $category,
            'priority' => $priority,
            'issue' => $issue,
            'reason' => (string) ($event->message ?? 'Monitoring event requires operational review.'),
            'recommended_action' => $steps[0],
            'recommendation_steps_json' => $steps,
            'evidence_json' => [
                'status' => $event->status ?? null,
                'severity' => $event->severity ?? null,
                'value' => $event->value ?? null,
                'standard_min' => $event->standard_min ?? null,
                'standard_max' => $event->standard_max ?? null,
                'detected_by' => $event->detected_by ?? null,
            ],
            'ai_context_json' => self::aiContext('monitoring_event', $category, $issue, (string) ($event->message ?? '')),
            'requires_human_confirmation' => true,
        ];
    }

    public static function fromRecommendationResult(object $result): array
    {
        $steps = self::decodeJson($result->recommendation_steps ?? '[]');

        if ($steps === []) {
            $steps = [(string) $result->recommended_action];
        }

        return [
            'source_type' => 'recommendation_result',
            'source_id' => (string) $result->id,
            'recommendation_key' => 'recommendation_result:'.$result->id,
            'area' => $result->area ?? null,
            'asset' => null,
            'parameter' => $result->parameter ?? null,
            'category' => 'best_practice',
            'priority' => self::priorityFromSeverity($result->priority ?? 'low'),
            'issue' => (string) $result->issue,
            'reason' => (string) $result->reason,
            'recommended_action' => (string) $result->recommended_action,
            'recommendation_steps_json' => $steps,
            'evidence_json' => [
                'rule_id' => $result->rule_id ?? null,
                'status' => $result->status ?? null,
            ],
            'ai_context_json' => self::aiContext('recommendation_result', 'best_practice', (string) $result->issue, (string) $result->reason),
            'requires_human_confirmation' => (bool) ($result->requires_human_confirmation ?? true),
        ];
    }

    public static function fromMlPrediction(object $prediction): array
    {
        $predictionJson = self::decodeJson($prediction->prediction_json ?? '{}');
        $actionJson = self::decodeJson($prediction->recommended_action_json ?? '{}');
        $category = self::mlCategory($prediction, $predictionJson);
        $steps = $actionJson['steps'] ?? self::stepsForCategory($category, (string) $prediction->parameter);
        $summary = $actionJson['summary'] ?? $steps[0];

        return [
            'source_type' => 'ml_prediction',
            'source_id' => (string) $prediction->id,
            'recommendation_key' => self::recommendationKey('ml_prediction', $prediction->id, $category, $prediction),
            'area' => $prediction->area ?? null,
            'asset' => $prediction->asset ?? null,
            'parameter' => $prediction->parameter ?? null,
            'category' => $category,
            'priority' => self::priorityFromSeverity($prediction->risk_level ?? 'low'),
            'issue' => self::mlIssue($prediction, $predictionJson, $category),
            'reason' => self::mlReason($predictionJson),
            'recommended_action' => (string) $summary,
            'recommendation_steps_json' => $steps,
            'evidence_json' => [
                'model_key' => $prediction->model_key ?? null,
                'model_version' => $prediction->model_version ?? null,
                'prediction_type' => $prediction->prediction_type ?? null,
                'risk_level' => $prediction->risk_level ?? null,
                'confidence' => $prediction->confidence ?? null,
                'signals' => $predictionJson['signals'] ?? null,
                'health_score' => $predictionJson['health_score'] ?? null,
                'estimated_condition' => $predictionJson['estimated_condition'] ?? null,
            ],
            'ai_context_json' => self::aiContext('ml_prediction', $category, self::mlIssue($prediction, $predictionJson, $category), self::mlReason($predictionJson)),
            'requires_human_confirmation' => (bool) ($prediction->requires_human_confirmation ?? true),
        ];
    }

    private static function monitoringCategory(object $event): string
    {
        if (in_array($event->status ?? '', ['missing', 'outlier'], true)) {
            return 'data_quality';
        }

        return 'compliance';
    }

    private static function mlCategory(object $prediction, array $predictionJson): string
    {
        if (($prediction->prediction_type ?? '') === 'predictive_alert') {
            return 'predictive_alert';
        }

        if (($prediction->prediction_type ?? '') === 'process_correlation_optimizer') {
            return 'process_correlation';
        }

        if (($prediction->prediction_type ?? '') === 'predictive_maintenance_health') {
            return 'maintenance_health';
        }

        $value = $predictionJson['value'] ?? null;

        if (is_numeric($value) && (float) $value === 0.0 && in_array($prediction->parameter ?? '', ['ph', 'cond', 'turbidity'], true)) {
            return 'data_quality';
        }

        return 'process_anomaly';
    }

    private static function mlIssue(object $prediction, array $predictionJson, string $category): string
    {
        if ($category === 'maintenance_health') {
            return sprintf('%s health needs review', (string) ($prediction->asset ?? 'Asset'));
        }

        if ($category === 'process_correlation') {
            return sprintf('%s correlation insight needs review', (string) ($predictionJson['scenario'] ?? 'Process'));
        }

        return sprintf('%s %s detected at %s', strtoupper((string) $prediction->parameter), str_replace('_', ' ', $category), (string) $prediction->area);
    }

    private static function mlReason(array $predictionJson): string
    {
        if (isset($predictionJson['reason'])) {
            return (string) $predictionJson['reason'];
        }

        if (isset($predictionJson['estimated_condition'])) {
            return (string) $predictionJson['estimated_condition'];
        }

        return 'Machine learning result requires operational review.';
    }

    private static function priorityFromSeverity(string $severity): string
    {
        return match ($severity) {
            'critical' => 'critical',
            'high' => 'high',
            'medium' => 'medium',
            default => 'low',
        };
    }

    private static function stepsForCategory(string $category, string $parameter): array
    {
        return match ($category) {
            'data_quality' => [
                'Check original manual or PDF source value.',
                'Repeat sampling for the same area and parameter.',
                'Verify instrument condition and calibration.',
                'Compare previous and next shift values before process adjustment.',
            ],
            'predictive_alert' => [
                "Monitor {$parameter} on the next shift or next manual input cycle.",
                'Compare projected risk with SOP Rule Engine compliance status.',
                'Prepare preventive review if trend continues toward the limit.',
            ],
            'maintenance_health' => [
                'Compare delta pressure trend with flow or permeate trend.',
                'Verify pressure and flow instrument readings.',
                'Prepare cleaning or inspection review if trend continues.',
            ],
            default => [
                'Review process condition and validate source data.',
                'Compare with SOP Rule Engine and historical trend.',
                'Escalate to chemist or supervisor if condition persists.',
            ],
        };
    }

    private static function recommendationKey(string $sourceType, int|string $sourceId, string $category, object $source): string
    {
        $parts = [
            $sourceType,
            $sourceId,
            $category,
            $source->area ?? '',
            $source->asset ?? '',
            $source->parameter ?? '',
        ];

        return strtolower(hash('sha256', implode('|', array_map('strval', $parts))));
    }

    private static function aiContext(string $sourceType, string $category, string $issue, string $reason): array
    {
        return [
            'source_type' => $sourceType,
            'category' => $category,
            'issue' => $issue,
            'evidence_summary' => $reason,
            'operator_language_goal' => 'Explain the recommendation in practical operator language.',
            'safety_instruction' => 'Do not recommend automatic dosing or equipment adjustment without human confirmation.',
        ];
    }

    private static function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
