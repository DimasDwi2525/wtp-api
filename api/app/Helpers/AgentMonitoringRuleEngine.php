<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AgentMonitoringRuleEngine
{
    private const MONITORED_PARAMETERS = [
        'ph',
        'cond',
        'tds',
        'p_alk',
        'm_alk',
        'th',
        'sio2',
        'po4',
        'frc',
        'turbidity',
        'temp',
        'coc',
        'inlet_pres',
        'outlet_pres',
        'delta_p',
        'prod_pres',
        'prod_flow',
    ];

    private const ZERO_SUSPICIOUS_PARAMETERS = [
        'cond',
        'tds',
        'ph',
        'inlet_pres',
        'outlet_pres',
        'prod_pres',
        'prod_flow',
    ];

    public static function analyzeAndStore(string $resource, array $definition, object $row, array $changedFields): void
    {
        try {
            if (! Schema::hasTable('agent_monitoring_events')) {
                return;
            }

            foreach (self::parametersToCheck($definition, $row, $changedFields) as $parameter) {
                $event = self::buildEvent($resource, $definition, $row, $parameter);

                if ($event !== null) {
                    $eventId = DB::table('agent_monitoring_events')->insertGetId($event);
                    RecommendationRuleEngine::createForMonitoringEvent($eventId);
                }
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private static function parametersToCheck(array $definition, object $row, array $changedFields): array
    {
        return collect($changedFields)
            ->intersect($definition['fields'])
            ->intersect(self::MONITORED_PARAMETERS)
            ->filter(fn (string $field) => property_exists($row, $field))
            ->values()
            ->all();
    }

    private static function buildEvent(string $resource, array $definition, object $row, string $parameter): ?array
    {
        $value = self::numericValue($row->{$parameter} ?? null);
        $standard = AgentMonitoringStandardResolver::resolve($definition, $row, $parameter);
        $status = null;
        $severity = null;

        if ($value === null) {
            $status = 'missing';
            $severity = 'medium';
        } elseif ($standard['min'] !== null && $value < $standard['min']) {
            $status = 'critical';
            $severity = 'high';
        } elseif ($standard['max'] !== null && $value > $standard['max']) {
            $status = 'critical';
            $severity = 'high';
        } elseif (self::isNearLimit($value, $standard['min'], $standard['max'])) {
            $status = 'warning';
            $severity = 'medium';
        } elseif (self::isSuspiciousZero($parameter, $value)) {
            $status = 'outlier';
            $severity = 'medium';
        } elseif (self::isShiftOutlier($definition, $row, $parameter, $value)) {
            $status = 'outlier';
            $severity = 'medium';
        }

        if ($status === null || $severity === null) {
            return null;
        }

        return [
            'source_table' => $definition['table'],
            'source_id' => (string) ($row->{$definition['primaryKey']} ?? ''),
            'log_date' => $row->log_date ?? null,
            'shift' => $row->shift ?? null,
            'area' => self::area($resource, $row),
            'parameter' => $parameter,
            'value' => $value,
            'standard_min' => $standard['min'],
            'standard_max' => $standard['max'],
            'status' => $status,
            'severity' => $severity,
            'message' => self::message($parameter, $value, $standard['min'], $standard['max'], $status),
            'detected_by' => 'rule_engine',
            'is_acknowledged' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private static function isNearLimit(float $value, ?float $min, ?float $max): bool
    {
        if ($min !== null && $max !== null && $max > $min) {
            $range = $max - $min;

            return $value <= $min + ($range * 0.1) || $value >= $max - ($range * 0.1);
        }

        if ($max !== null && $max > 0) {
            return $value >= $max * 0.9;
        }

        if ($min !== null && $min > 0) {
            return $value <= $min * 1.1;
        }

        return false;
    }

    private static function isSuspiciousZero(string $parameter, float $value): bool
    {
        return $value == 0.0 && in_array($parameter, self::ZERO_SUSPICIOUS_PARAMETERS, true);
    }

    private static function isShiftOutlier(array $definition, object $row, string $parameter, float $value): bool
    {
        if (! isset($row->{$definition['primaryKey']}) || ! Schema::hasColumn($definition['table'], $parameter)) {
            return false;
        }

        $query = DB::table($definition['table'])
            ->where($definition['primaryKey'], '<>', $row->{$definition['primaryKey']})
            ->whereNotNull($parameter)
            ->orderByDesc($definition['primaryKey']);

        if (isset($row->lokasi) && Schema::hasColumn($definition['table'], 'lokasi')) {
            $query->where('lokasi', $row->lokasi);
        }

        $previous = $query->value($parameter);
        $previousValue = self::numericValue($previous);

        if ($previousValue === null || abs($previousValue) < 0.000001) {
            return false;
        }

        return abs($value - $previousValue) / abs($previousValue) >= 0.3;
    }

    private static function area(string $resource, object $row): string
    {
        return (string) ($row->location_name ?? $row->lokasi ?? $row->unit_name ?? $row->location_code ?? $resource);
    }

    private static function message(string $parameter, ?float $value, ?float $min, ?float $max, string $status): string
    {
        if ($status === 'missing') {
            return sprintf('%s value is missing and needs review.', $parameter);
        }

        if ($status === 'outlier') {
            return sprintf('%s value %s looks unusual compared with simple realtime rules.', $parameter, $value);
        }

        if ($min !== null && $max !== null) {
            return sprintf('%s value %s is outside or near standard range %s - %s.', $parameter, $value, $min, $max);
        }

        if ($max !== null) {
            return sprintf('%s value %s is outside or near maximum standard %s.', $parameter, $value, $max);
        }

        if ($min !== null) {
            return sprintf('%s value %s is outside or near minimum standard %s.', $parameter, $value, $min);
        }

        return sprintf('%s value %s needs review.', $parameter, $value);
    }

    private static function numericValue(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
