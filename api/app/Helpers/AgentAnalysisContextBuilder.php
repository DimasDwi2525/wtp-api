<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AgentAnalysisContextBuilder
{
    public static function build(object $request): array
    {
        $maxEvents = max((int) config('openai.analysis_max_events', 50), 1);
        $maxLogRows = max((int) config('openai.analysis_max_log_rows', 200), 1);

        return [
            'analysis_request' => $request,
            'monitoring_events' => self::monitoringEvents($request, $maxEvents),
            'logsheet_summary' => self::logsheetSummary($request),
            'logsheet_samples' => self::logsheetSamples($request, $maxLogRows),
            'previous_reports' => self::previousReports($request),
            'memories' => self::memories(),
        ];
    }

    private static function monitoringEvents(object $request, int $limit): array
    {
        return DB::table('agent_monitoring_events')
            ->whereDate('log_date', '>=', $request->period_start)
            ->whereDate('log_date', '<=', $request->period_end)
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (object $event) => (array) $event)
            ->all();
    }

    private static function logsheetSummary(object $request): array
    {
        return collect(LogSheetResourceRegistry::all())
            ->filter(fn (array $definition) => str_starts_with($definition['table'], 'log_sheet_'))
            ->mapWithKeys(function (array $definition, string $resource) use ($request) {
                if (! Schema::hasTable($definition['table']) || ! Schema::hasColumn($definition['table'], 'log_date')) {
                    return [$resource => ['total_rows' => 0]];
                }

                $query = DB::table($definition['table'])
                    ->whereDate('log_date', '>=', $request->period_start)
                    ->whereDate('log_date', '<=', $request->period_end);

                return [$resource => [
                    'table' => $definition['table'],
                    'total_rows' => (clone $query)->count(),
                    'latest_id' => (clone $query)->max($definition['primaryKey']),
                ]];
            })
            ->all();
    }

    private static function logsheetSamples(object $request, int $limit): array
    {
        $samples = [];
        $remaining = $limit;

        foreach (LogSheetResourceRegistry::all() as $resource => $definition) {
            if ($remaining <= 0 || ! str_starts_with($definition['table'], 'log_sheet_')) {
                continue;
            }

            if (! Schema::hasTable($definition['table']) || ! Schema::hasColumn($definition['table'], 'log_date')) {
                continue;
            }

            $rows = DB::table($definition['table'])
                ->whereDate('log_date', '>=', $request->period_start)
                ->whereDate('log_date', '<=', $request->period_end)
                ->orderByDesc($definition['primaryKey'])
                ->limit(min(10, $remaining))
                ->get()
                ->map(fn (object $row) => (array) $row)
                ->all();

            $remaining -= count($rows);
            $samples[$resource] = $rows;
        }

        return $samples;
    }

    private static function previousReports(object $request): array
    {
        return DB::table('agent_reports')
            ->where('report_type', $request->report_type)
            ->orderByDesc('generated_at')
            ->limit(3)
            ->get()
            ->map(fn (object $report) => (array) $report)
            ->all();
    }

    private static function memories(): array
    {
        return DB::table('agent_memories')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (object $memory) => (array) $memory)
            ->all();
    }
}
