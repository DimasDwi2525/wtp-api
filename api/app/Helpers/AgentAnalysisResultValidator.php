<?php

namespace App\Helpers;

use InvalidArgumentException;

class AgentAnalysisResultValidator
{
    private const REQUIRED_ARRAY_KEYS = [
        'findings',
        'compliance',
        'outliers',
        'shift_analysis',
        'trend_analysis',
        'process_performance',
        'boiler_steam_risk',
        'data_quality',
        'recommended_actions',
    ];

    public static function validate(array $payload): array
    {
        if (! in_array($payload['overall_status'] ?? null, ['normal', 'warning', 'critical'], true)) {
            throw new InvalidArgumentException('AI result overall_status must be normal, warning, or critical.');
        }

        if (! isset($payload['summary']) || ! is_string($payload['summary']) || trim($payload['summary']) === '') {
            throw new InvalidArgumentException('AI result summary is required.');
        }

        foreach (self::REQUIRED_ARRAY_KEYS as $key) {
            if (! isset($payload[$key]) || ! is_array($payload[$key])) {
                throw new InvalidArgumentException(sprintf('AI result %s must be an array.', $key));
            }
        }

        foreach ($payload['recommended_actions'] as $index => $action) {
            if (! is_array($action)) {
                throw new InvalidArgumentException(sprintf('Recommended action %s must be an object.', $index));
            }

            foreach (['priority', 'area', 'issue', 'recommended_action'] as $key) {
                if (! isset($action[$key]) || ! is_string($action[$key]) || trim($action[$key]) === '') {
                    throw new InvalidArgumentException(sprintf('Recommended action %s missing %s.', $index, $key));
                }
            }
        }

        return $payload;
    }

    public static function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => array_merge(['overall_status', 'summary'], self::REQUIRED_ARRAY_KEYS),
            'properties' => [
                'overall_status' => ['type' => 'string', 'enum' => ['normal', 'warning', 'critical']],
                'summary' => ['type' => 'string'],
                'findings' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                'compliance' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                'outliers' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                'shift_analysis' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                'trend_analysis' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                'process_performance' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                'boiler_steam_risk' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                'data_quality' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                'recommended_actions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['priority', 'area', 'issue', 'reason', 'recommended_action', 'assigned_to_role', 'status'],
                        'properties' => [
                            'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'critical']],
                            'area' => ['type' => 'string'],
                            'issue' => ['type' => 'string'],
                            'reason' => ['type' => 'string'],
                            'recommended_action' => ['type' => 'string'],
                            'assigned_to_role' => ['type' => 'string'],
                            'status' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
