<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AgentMonitoringDataHasher
{
    public static function make(string $reportType, string $periodStart, string $periodEnd): string
    {
        $payload = [
            'report_type' => $reportType,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'tables' => self::tableSignals($periodStart, $periodEnd),
            'latest_monitoring_event_id' => Schema::hasTable('agent_monitoring_events')
                ? DB::table('agent_monitoring_events')->max('id')
                : null,
        ];

        return hash('sha256', json_encode($payload));
    }

    private static function tableSignals(string $periodStart, string $periodEnd): array
    {
        return collect(LogSheetResourceRegistry::all())
            ->filter(fn (array $definition) => str_starts_with($definition['table'], 'log_sheet_'))
            ->mapWithKeys(function (array $definition) use ($periodStart, $periodEnd) {
                if (! Schema::hasTable($definition['table']) || ! Schema::hasColumn($definition['table'], 'log_date')) {
                    return [$definition['table'] => ['total' => 0, 'latest_id' => null]];
                }

                $query = DB::table($definition['table'])
                    ->whereDate('log_date', '>=', $periodStart)
                    ->whereDate('log_date', '<=', $periodEnd);

                return [$definition['table'] => [
                    'total' => (clone $query)->count(),
                    'latest_id' => (clone $query)->max($definition['primaryKey']),
                ]];
            })
            ->all();
    }
}
