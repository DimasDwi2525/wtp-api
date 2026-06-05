<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;

class BestPracticeAiExplanationSaver
{
    public static function saveCompleted(object $explanation, object $recommendation, array $payload, array $result, string $model, array $context): void
    {
        DB::table('best_practice_ai_explanations')
            ->where('id', $explanation->id)
            ->update([
                'status' => 'completed',
                'model' => $model,
                'risk_summary' => $payload['risk_summary'],
                'explanation' => $payload['explanation'],
                'suggested_action' => $payload['suggested_action'],
                'operator_steps_json' => json_encode($payload['operator_steps']),
                'source_context_json' => json_encode($context),
                'ai_response_json' => json_encode([
                    'payload' => $payload,
                    'provider' => $result['provider'] ?? 'openai',
                    'response_id' => $result['response_id'] ?? null,
                    'usage' => $result['usage'] ?? [],
                    'raw' => $result['raw'] ?? null,
                ]),
                'error_message' => null,
                'generated_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public static function saveFailed(object $explanation, string $model, string $message): void
    {
        DB::table('best_practice_ai_explanations')
            ->where('id', $explanation->id)
            ->update([
                'status' => 'failed',
                'model' => $model,
                'error_message' => $message,
                'updated_at' => now(),
            ]);
    }
}
