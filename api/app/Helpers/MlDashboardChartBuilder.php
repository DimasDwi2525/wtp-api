<?php

namespace App\Helpers;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MlDashboardChartBuilder
{
    public static function build(array $filters = []): array
    {
        $predictions = self::predictions($filters);
        $recommendations = self::recommendations($filters);

        return [
            'summary' => self::summary($predictions, $recommendations),
            'charts' => [
                'anomaly_detection' => self::anomalyChart($predictions),
                'predictive_alert' => self::predictiveAlertChart($predictions),
                'process_correlation' => self::processCorrelationChart($predictions),
                'maintenance_health' => self::maintenanceHealthChart($predictions),
            ],
            'recommendations' => self::recommendationFeed($recommendations),
            'filters' => self::responseFilters($filters),
        ];
    }

    private static function predictions(array $filters): Collection
    {
        $query = DB::table('ml_prediction_results');
        self::applyDateFilter($query, $filters, 'predicted_at');

        foreach (['area', 'asset', 'parameter'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['priority'])) {
            $query->where('risk_level', $filters['priority']);
        }

        if (isset($filters['category'])) {
            $predictionType = self::predictionTypeFromCategory($filters['category']);

            if ($predictionType) {
                $query->where('prediction_type', $predictionType);
            }
        }

        return $query
            ->orderByDesc('predicted_at')
            ->orderByDesc('id')
            ->limit((int) ($filters['limit'] ?? 100))
            ->get()
            ->sortBy(fn ($row) => self::dateValue($row->predicted_at ?? $row->created_at))
            ->values();
    }

    private static function recommendations(array $filters): Collection
    {
        $query = DB::table('best_practice_recommendations');
        self::applyDateFilter($query, $filters, 'created_at');

        foreach (['area', 'asset', 'parameter', 'category'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }

        $query->where('status', $filters['status'] ?? 'open');

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit((int) ($filters['recommendation_limit'] ?? 20))
            ->get();
    }

    private static function summary(Collection $predictions, Collection $recommendations): array
    {
        return [
            'total_ml_predictions' => $predictions->count(),
            'total_recommendations' => $recommendations->count(),
            'critical' => $recommendations->where('priority', 'critical')->count(),
            'high' => $recommendations->where('priority', 'high')->count(),
            'anomaly_count' => $predictions->where('prediction_type', 'anomaly_detection')->count(),
            'predictive_alert_count' => $predictions->where('prediction_type', 'predictive_alert')->count(),
            'process_correlation_count' => $predictions->where('prediction_type', 'process_correlation_optimizer')->count(),
            'maintenance_risk_count' => $predictions->where('prediction_type', 'predictive_maintenance_health')->count(),
        ];
    }

    private static function anomalyChart(Collection $predictions): array
    {
        $rows = $predictions->where('prediction_type', 'anomaly_detection')->values();

        return [
            'chart_type' => 'line_anomaly',
            'title' => 'Anomaly Detection Overview',
            'x_axis' => 'log_date',
            'y_axis' => 'value',
            'series' => [
                [
                    'name' => 'Anomaly Points',
                    'data' => $rows->map(function ($row): array {
                        $json = self::decodeJson($row->prediction_json);

                        return [
                            'x' => $json['log_date'] ?? self::dateValue($row->predicted_at ?? $row->created_at),
                            'y' => self::numeric($json['value'] ?? null),
                            'area' => $row->area,
                            'asset' => $row->asset,
                            'parameter' => $row->parameter,
                            'risk_level' => $row->risk_level,
                            'is_anomaly' => $row->risk_level !== 'normal',
                            'signals' => $json['signals'] ?? null,
                        ];
                    })->values(),
                ],
            ],
        ];
    }

    private static function predictiveAlertChart(Collection $predictions): array
    {
        $rows = $predictions->where('prediction_type', 'predictive_alert')->values();

        return [
            'chart_type' => 'forecast_threshold',
            'title' => 'Predictive Alert Overview',
            'x_axis' => 'log_date',
            'y_axis' => 'value',
            'series' => [
                [
                    'name' => 'Actual',
                    'data' => $rows->map(fn ($row): array => self::projectedPoint($row, 'value'))->values(),
                ],
                [
                    'name' => 'Projected',
                    'data' => $rows->map(fn ($row): array => self::projectedPoint($row, 'projected_value'))->values(),
                ],
            ],
        ];
    }

    private static function processCorrelationChart(Collection $predictions): array
    {
        $rows = $predictions->where('prediction_type', 'process_correlation_optimizer')->values();

        return [
            'chart_type' => 'scatter_correlation',
            'title' => 'Process Correlation Overview',
            'x_axis' => 'sample_count',
            'y_axis' => 'correlation_score',
            'series' => [
                [
                    'name' => 'Correlation Score',
                    'data' => $rows->map(function ($row): array {
                        $json = self::decodeJson($row->prediction_json);

                        return [
                            'x' => self::numeric($json['sample_count'] ?? null),
                            'y' => self::numeric($json['correlation_score'] ?? null),
                            'scenario' => $json['scenario'] ?? null,
                            'source_area' => $json['source_area'] ?? null,
                            'source_parameter' => $json['source_parameter'] ?? null,
                            'target_area' => $json['target_area'] ?? $row->area,
                            'target_parameter' => $json['target_parameter'] ?? $row->parameter,
                            'lag_steps' => $json['lag_steps'] ?? null,
                            'risk_level' => $row->risk_level,
                        ];
                    })->values(),
                ],
            ],
        ];
    }

    private static function maintenanceHealthChart(Collection $predictions): array
    {
        $rows = $predictions->where('prediction_type', 'predictive_maintenance_health')->values();

        return [
            'chart_type' => 'maintenance_health',
            'title' => 'Maintenance Health Overview',
            'x_axis' => 'period_end',
            'y_axis' => 'health_score',
            'series' => [
                [
                    'name' => 'Health Score',
                    'data' => $rows->map(function ($row): array {
                        $json = self::decodeJson($row->prediction_json);

                        return [
                            'x' => $json['period_end'] ?? self::dateValue($row->predicted_at ?? $row->created_at),
                            'y' => self::numeric($json['health_score'] ?? null),
                            'area' => $row->area,
                            'asset' => $row->asset,
                            'risk_level' => $row->risk_level,
                            'estimated_condition' => $json['estimated_condition'] ?? null,
                            'signals' => $json['signals'] ?? null,
                        ];
                    })->values(),
                ],
            ],
            'bands' => [
                ['label' => 'critical', 'min' => 0, 'max' => 19],
                ['label' => 'high', 'min' => 20, 'max' => 39],
                ['label' => 'medium', 'min' => 40, 'max' => 59],
                ['label' => 'low', 'min' => 60, 'max' => 79],
                ['label' => 'normal', 'min' => 80, 'max' => 100],
            ],
        ];
    }

    private static function recommendationFeed(Collection $recommendations): array
    {
        $recommendationIds = $recommendations->pluck('id')->all();
        $explanations = DB::table('best_practice_ai_explanations')
            ->whereIn('recommendation_id', $recommendationIds)
            ->where('status', 'completed')
            ->orderByDesc('id')
            ->get()
            ->unique('recommendation_id')
            ->keyBy('recommendation_id');

        return $recommendations->map(function ($row) use ($explanations): array {
            $explanation = $explanations->get($row->id);

            return [
                'id' => $row->id,
                'priority' => $row->priority,
                'category' => $row->category,
                'area' => $row->area,
                'asset' => $row->asset,
                'parameter' => $row->parameter,
                'issue' => $row->issue,
                'problem' => $row->reason,
                'suggestion' => $explanation->suggested_action ?? $row->recommended_action,
                'operator_steps' => self::decodeJson($explanation->operator_steps_json ?? $row->recommendation_steps_json),
                'safety_note' => self::safetyNote($explanation),
                'status' => $row->status,
                'created_at' => $row->created_at,
            ];
        })->values()->all();
    }

    private static function projectedPoint(object $row, string $field): array
    {
        $json = self::decodeJson($row->prediction_json);

        return [
            'x' => $json['log_date'] ?? self::dateValue($row->predicted_at ?? $row->created_at),
            'y' => self::numeric($json[$field] ?? null),
            'area' => $row->area,
            'asset' => $row->asset,
            'parameter' => $row->parameter,
            'risk_level' => $row->risk_level,
            'thresholds' => [
                'min' => self::numeric($json['standard_min'] ?? null),
                'max' => self::numeric($json['standard_max'] ?? null),
            ],
            'signals' => $json['signals'] ?? null,
        ];
    }

    private static function applyDateFilter($query, array $filters, string $column): void
    {
        if (isset($filters['date_from'])) {
            $query->whereDate($column, '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->whereDate($column, '<=', $filters['date_to']);
        }
    }

    private static function responseFilters(array $filters): array
    {
        return [
            'date_from' => $filters['date_from'] ?? null,
            'date_to' => $filters['date_to'] ?? null,
            'area' => $filters['area'] ?? null,
            'asset' => $filters['asset'] ?? null,
            'parameter' => $filters['parameter'] ?? null,
            'priority' => $filters['priority'] ?? null,
            'category' => $filters['category'] ?? null,
            'status' => $filters['status'] ?? 'open',
        ];
    }

    private static function predictionTypeFromCategory(string $category): ?string
    {
        return match ($category) {
            'process_anomaly', 'data_quality' => 'anomaly_detection',
            'predictive_alert' => 'predictive_alert',
            'process_correlation' => 'process_correlation_optimizer',
            'maintenance_health' => 'predictive_maintenance_health',
            default => null,
        };
    }

    private static function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function numeric(mixed $value): float|int|null
    {
        if (! is_numeric($value)) {
            return null;
        }

        $float = (float) $value;

        return floor($float) === $float ? (int) $float : $float;
    }

    private static function dateValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return substr((string) $value, 0, 10);
    }

    private static function safetyNote(?object $explanation): ?string
    {
        if (! $explanation) {
            return null;
        }

        $response = self::decodeJson($explanation->ai_response_json ?? null);

        return $response['payload']['safety_note'] ?? null;
    }
}
