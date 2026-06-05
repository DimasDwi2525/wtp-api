<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class RecommendationRuleEngine
{
    public static function createForMonitoringEvent(int|string $eventId): void
    {
        try {
            if (! Schema::hasTable('recommendation_rules') || ! Schema::hasTable('recommendation_results')) {
                return;
            }

            $event = DB::table('agent_monitoring_events')->where('id', $eventId)->first();

            if (! $event) {
                return;
            }

            foreach (self::matchingRules($event) as $rule) {
                self::createResult($event, $rule);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private static function matchingRules(object $event)
    {
        return DB::table('recommendation_rules')
            ->where('is_active', true)
            ->where(function ($query) use ($event) {
                $query->whereNull('parameter')
                    ->orWhere('parameter', $event->parameter);
            })
            ->where(function ($query) use ($event) {
                $query->whereNull('area')
                    ->orWhereRaw('LOWER(area) = ?', [strtolower((string) $event->area)]);
            })
            ->where(function ($query) use ($event) {
                $query->whereNull('severity')
                    ->orWhere('severity', $event->severity);
            })
            ->where(function ($query) use ($event) {
                $query->where('condition_type', $event->status)
                    ->orWhere('condition_type', self::conditionAlias($event));
            })
            ->orderByRaw('CASE WHEN area IS NULL THEN 2 ELSE 1 END')
            ->orderByRaw('CASE WHEN parameter IS NULL THEN 2 ELSE 1 END')
            ->get();
    }

    private static function createResult(object $event, object $rule): void
    {
        $steps = self::decodeSteps($rule->recommendation_steps);
        $priority = self::priority($event, $rule);

        DB::table('recommendation_results')->updateOrInsert(
            [
                'source_type' => 'monitoring_event',
                'source_id' => (string) $event->id,
                'rule_id' => $rule->id,
            ],
            [
                'area' => $event->area,
                'parameter' => $event->parameter,
                'priority' => $priority,
                'issue' => $rule->title,
                'reason' => $event->message,
                'recommended_action' => self::recommendedAction($steps),
                'recommendation_steps' => json_encode($steps),
                'requires_human_confirmation' => (bool) $rule->requires_human_confirmation,
                'status' => 'open',
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    private static function conditionAlias(object $event): string
    {
        if ($event->status === 'critical') {
            return 'above_standard';
        }

        return $event->status;
    }

    private static function priority(object $event, object $rule): string
    {
        if ($event->severity === 'critical') {
            return 'critical';
        }

        if (in_array($event->severity, ['high'], true)) {
            return 'high';
        }

        if (in_array($event->severity, ['medium'], true)) {
            return 'medium';
        }

        return 'low';
    }

    private static function recommendedAction(array $steps): string
    {
        return $steps[0] ?? 'Review kondisi proses dan lakukan konfirmasi dengan operator atau supervisor.';
    }

    private static function decodeSteps(mixed $steps): array
    {
        if (is_array($steps)) {
            return $steps;
        }

        $decoded = json_decode((string) $steps, true);

        return is_array($decoded) ? $decoded : [];
    }
}
