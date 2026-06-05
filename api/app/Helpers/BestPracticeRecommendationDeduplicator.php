<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;

class BestPracticeRecommendationDeduplicator
{
    public static function save(array $payload, bool $force = false): bool
    {
        $existing = DB::table('best_practice_recommendations')
            ->where('recommendation_key', $payload['recommendation_key'])
            ->first();

        if ($existing && ! $force) {
            return false;
        }

        DB::table('best_practice_recommendations')->updateOrInsert(
            ['recommendation_key' => $payload['recommendation_key']],
            [
                'source_type' => $payload['source_type'],
                'source_id' => $payload['source_id'],
                'area' => $payload['area'],
                'asset' => $payload['asset'],
                'parameter' => $payload['parameter'],
                'category' => $payload['category'],
                'priority' => $payload['priority'],
                'issue' => $payload['issue'],
                'reason' => $payload['reason'],
                'recommended_action' => $payload['recommended_action'],
                'recommendation_steps_json' => json_encode($payload['recommendation_steps_json']),
                'evidence_json' => json_encode($payload['evidence_json']),
                'ai_context_json' => json_encode($payload['ai_context_json']),
                'status' => $existing->status ?? 'open',
                'requires_human_confirmation' => $payload['requires_human_confirmation'],
                'generated_by' => 'best_practice_engine',
                'updated_at' => now(),
                'created_at' => $existing->created_at ?? now(),
            ]
        );

        return true;
    }
}
