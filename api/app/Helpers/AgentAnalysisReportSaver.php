<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;

class AgentAnalysisReportSaver
{
    public static function save(object $request, array $payload, string $model): object
    {
        $id = DB::table('agent_reports')->insertGetId([
            'report_type' => $request->report_type,
            'period_start' => $request->period_start,
            'period_end' => $request->period_end,
            'status' => $payload['overall_status'],
            'summary' => $payload['summary'],
            'payload_json' => json_encode($payload),
            'data_hash' => $request->data_hash,
            'generated_by' => $request->mode,
            'generated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('agent_reports')->where('id', $id)->first();
    }

    public static function matchingReportExists(object $request): bool
    {
        if (! $request->data_hash) {
            return false;
        }

        return DB::table('agent_reports')
            ->where('report_type', $request->report_type)
            ->where('period_start', $request->period_start)
            ->where('period_end', $request->period_end)
            ->where('data_hash', $request->data_hash)
            ->exists();
    }
}
