<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BestPracticeRecommendationEngine
{
    public static function generate(array $options = []): array
    {
        if (! Schema::hasTable('best_practice_recommendations')) {
            return ['created' => 0, 'skipped' => 0, 'explanations' => 0, 'errors' => 0];
        }

        $source = $options['source'] ?? 'all';
        $force = (bool) ($options['force'] ?? false);
        $date = $options['date'] ?? null;
        $stats = ['created' => 0, 'skipped' => 0, 'explanations' => 0, 'errors' => 0];

        foreach (self::payloads($source, $date) as $payload) {
            try {
                if (BestPracticeRecommendationDeduplicator::save($payload, $force)) {
                    $stats['created']++;
                    $recommendation = DB::table('best_practice_recommendations')
                        ->where('recommendation_key', $payload['recommendation_key'])
                        ->first();

                    if ($recommendation && (bool) config('best_practice.template_explanation_enabled', true)) {
                        if (BestPracticeTemplateExplanationRunner::createForRecommendation($recommendation, $force)) {
                            $stats['explanations']++;
                        }
                    }
                } else {
                    $stats['skipped']++;
                }
            } catch (Throwable $exception) {
                report($exception);
                $stats['errors']++;
            }
        }

        return $stats;
    }

    private static function payloads(string $source, ?string $date): array
    {
        $payloads = [];

        if (in_array($source, ['all', 'monitoring'], true)) {
            foreach (self::monitoringEvents($date) as $event) {
                $payloads[] = BestPracticeRecommendationMapper::fromMonitoringEvent($event);
            }
        }

        if (in_array($source, ['all', 'recommendation'], true) && Schema::hasTable('recommendation_results')) {
            foreach (self::recommendationResults($date) as $result) {
                $payloads[] = BestPracticeRecommendationMapper::fromRecommendationResult($result);
            }
        }

        if (in_array($source, ['all', 'ml'], true) && Schema::hasTable('ml_prediction_results')) {
            foreach (self::mlPredictions($date) as $prediction) {
                $payloads[] = BestPracticeRecommendationMapper::fromMlPrediction($prediction);
            }
        }

        return $payloads;
    }

    private static function monitoringEvents(?string $date)
    {
        if (! Schema::hasTable('agent_monitoring_events')) {
            return collect();
        }

        $query = DB::table('agent_monitoring_events')->orderBy('id');

        if ($date) {
            $query->whereDate('created_at', $date);
        }

        return $query->get();
    }

    private static function recommendationResults(?string $date)
    {
        $query = DB::table('recommendation_results')->orderBy('id');

        if ($date) {
            $query->whereDate('created_at', $date);
        }

        return $query->get();
    }

    private static function mlPredictions(?string $date)
    {
        $query = DB::table('ml_prediction_results')->orderBy('id');

        if ($date) {
            $query->whereDate('created_at', $date);
        }

        return $query->get();
    }
}
