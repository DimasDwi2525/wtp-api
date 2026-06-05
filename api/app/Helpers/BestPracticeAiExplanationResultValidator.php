<?php

namespace App\Helpers;

use InvalidArgumentException;

class BestPracticeAiExplanationResultValidator
{
    private const REQUIRED_STRING_KEYS = [
        'risk_summary',
        'explanation',
        'suggested_action',
        'safety_note',
    ];

    public static function validate(array $payload): array
    {
        foreach (self::REQUIRED_STRING_KEYS as $key) {
            if (! isset($payload[$key]) || ! is_string($payload[$key]) || trim($payload[$key]) === '') {
                throw new InvalidArgumentException(sprintf('AI explanation %s is required.', $key));
            }
        }

        if (! isset($payload['operator_steps']) || ! is_array($payload['operator_steps']) || $payload['operator_steps'] === []) {
            throw new InvalidArgumentException('AI explanation operator_steps must be a non-empty array.');
        }

        foreach ($payload['operator_steps'] as $index => $step) {
            if (! is_string($step) || trim($step) === '') {
                throw new InvalidArgumentException(sprintf('AI explanation operator_steps.%s must be a non-empty string.', $index));
            }
        }

        return $payload;
    }

    public static function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['risk_summary', 'explanation', 'suggested_action', 'operator_steps', 'safety_note'],
            'properties' => [
                'risk_summary' => ['type' => 'string'],
                'explanation' => ['type' => 'string'],
                'suggested_action' => ['type' => 'string'],
                'operator_steps' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'items' => ['type' => 'string'],
                ],
                'safety_note' => ['type' => 'string'],
            ],
        ];
    }
}
