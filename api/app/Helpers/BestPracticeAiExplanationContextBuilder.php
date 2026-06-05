<?php

namespace App\Helpers;

class BestPracticeAiExplanationContextBuilder
{
    public static function build(object $recommendation, object $explanation): array
    {
        return [
            'language' => $explanation->language ?? 'id',
            'audience' => $explanation->audience ?? 'operator',
            'recommendation' => [
                'id' => $recommendation->id,
                'priority' => $recommendation->priority,
                'category' => $recommendation->category,
                'area' => $recommendation->area,
                'asset' => $recommendation->asset,
                'parameter' => $recommendation->parameter,
                'issue' => $recommendation->issue,
                'reason' => $recommendation->reason,
                'recommended_action' => $recommendation->recommended_action,
                'recommendation_steps' => self::decodeJson($recommendation->recommendation_steps_json),
                'evidence' => self::decodeJson($recommendation->evidence_json),
                'ai_context' => self::decodeJson($recommendation->ai_context_json),
                'requires_human_confirmation' => (bool) $recommendation->requires_human_confirmation,
            ],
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
