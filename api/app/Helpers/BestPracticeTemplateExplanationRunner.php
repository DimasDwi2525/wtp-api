<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BestPracticeTemplateExplanationRunner
{
    public static function createForRecommendation(object $recommendation, bool $force = false): ?int
    {
        if (! Schema::hasTable('best_practice_ai_explanations')) {
            return null;
        }

        $model = (string) config('best_practice.template_model', 'template-provider-v1');
        $existing = DB::table('best_practice_ai_explanations')
            ->where('recommendation_id', $recommendation->id)
            ->where('model', $model)
            ->orderByDesc('id')
            ->first();

        if ($existing && ! $force) {
            return (int) $existing->id;
        }

        try {
            $explanation = $existing ?: self::insertPending($recommendation);
            DB::table('best_practice_ai_explanations')
                ->where('id', $explanation->id)
                ->update([
                    'status' => 'running',
                    'model' => $model,
                    'updated_at' => now(),
                ]);

            $freshExplanation = DB::table('best_practice_ai_explanations')->where('id', $explanation->id)->first();
            $context = BestPracticeAiExplanationContextBuilder::build($recommendation, $freshExplanation);
            $payload = BestPracticeAiExplanationResultValidator::validate(
                BestPracticeTemplateExplanationProvider::makePayload($recommendation)
            );

            BestPracticeAiExplanationSaver::saveCompleted($freshExplanation, $recommendation, $payload, [
                'provider' => 'template',
                'response_id' => null,
                'usage' => [],
                'raw' => null,
            ], $model, $context);

            return (int) $freshExplanation->id;
        } catch (Throwable $exception) {
            report($exception);

            if (isset($explanation)) {
                BestPracticeAiExplanationSaver::saveFailed($explanation, $model, $exception->getMessage());
            }

            return null;
        }
    }

    private static function insertPending(object $recommendation): object
    {
        $id = DB::table('best_practice_ai_explanations')->insertGetId([
            'recommendation_id' => $recommendation->id,
            'status' => 'pending',
            'language' => 'id',
            'audience' => 'operator',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('best_practice_ai_explanations')->where('id', $id)->first();
    }
}
