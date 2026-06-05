<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AgentMonitoringDataHasher;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AgentMonitoringController extends Controller
{
    public function events(Request $request): JsonResponse
    {
        try {
            $payload = Validator::make($request->query(), [
                'page' => ['nullable', 'integer', 'min:1'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'status' => ['nullable', 'string', Rule::in(['normal', 'warning', 'critical', 'missing', 'outlier'])],
                'severity' => ['nullable', 'string', Rule::in(['low', 'medium', 'high', 'critical'])],
                'area' => ['nullable', 'string', 'max:100'],
                'parameter' => ['nullable', 'string', 'max:100'],
                'date_from' => ['nullable', 'date'],
                'date_to' => ['nullable', 'date'],
                'is_acknowledged' => ['nullable', 'boolean'],
            ])->validate();

            $perPage = min(max((int) ($payload['per_page'] ?? 15), 1), 100);
            $query = DB::table('agent_monitoring_events')->orderByDesc('id');

            foreach (['status', 'severity', 'area', 'parameter'] as $filter) {
                if (isset($payload[$filter])) {
                    $query->where($filter, $payload[$filter]);
                }
            }

            if (isset($payload['date_from'])) {
                $query->whereDate('log_date', '>=', $payload['date_from']);
            }

            if (isset($payload['date_to'])) {
                $query->whereDate('log_date', '<=', $payload['date_to']);
            }

            if (isset($payload['is_acknowledged'])) {
                $query->where('is_acknowledged', filter_var($payload['is_acknowledged'], FILTER_VALIDATE_BOOLEAN));
            }

            $events = $query->paginate($perPage);

            return ApiResponse::success('Data retrieved successfully', $events->items(), [
                'current_page' => $events->currentPage(),
                'per_page' => $events->perPage(),
                'total' => $events->total(),
                'last_page' => $events->lastPage(),
            ]);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve monitoring events');
        }
    }

    public function latestEvents(): JsonResponse
    {
        try {
            $events = DB::table('agent_monitoring_events')
                ->orderByDesc('id')
                ->limit(10)
                ->get();

            return ApiResponse::success('Data retrieved successfully', $events);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve latest monitoring events');
        }
    }

    public function eventsSummary(): JsonResponse
    {
        try {
            $counts = DB::table('agent_monitoring_events')
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status');

            return ApiResponse::success('Data retrieved successfully', [
                'normal' => (int) ($counts['normal'] ?? 0),
                'warning' => (int) ($counts['warning'] ?? 0),
                'critical' => (int) ($counts['critical'] ?? 0),
                'missing' => (int) ($counts['missing'] ?? 0),
                'outlier' => (int) ($counts['outlier'] ?? 0),
                'unacknowledged' => DB::table('agent_monitoring_events')->where('is_acknowledged', false)->count(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve monitoring summary');
        }
    }

    public function acknowledgeEvent(Request $request, string $id): JsonResponse
    {
        try {
            $event = DB::table('agent_monitoring_events')->where('id', $id)->first();

            if (! $event) {
                return ApiResponse::error('Data not found', ['id' => ['The selected monitoring event was not found.']], 404);
            }

            $user = $request->attributes->get('auth_user');
            DB::table('agent_monitoring_events')
                ->where('id', $id)
                ->update([
                    'is_acknowledged' => true,
                    'acknowledged_by' => $user->user_id ?? null,
                    'acknowledged_at' => now(),
                    'updated_at' => now(),
                ]);

            return ApiResponse::success('Data updated successfully', DB::table('agent_monitoring_events')->where('id', $id)->first());
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to acknowledge monitoring event');
        }
    }

    public function reports(Request $request): JsonResponse
    {
        try {
            $payload = Validator::make($request->query(), [
                'page' => ['nullable', 'integer', 'min:1'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'report_type' => ['nullable', 'string', 'max:50'],
                'status' => ['nullable', 'string', Rule::in(['normal', 'warning', 'critical'])],
                'period_start' => ['nullable', 'date'],
                'period_end' => ['nullable', 'date'],
            ])->validate();

            $perPage = min(max((int) ($payload['per_page'] ?? 15), 1), 100);
            $query = DB::table('agent_reports')->orderByDesc('generated_at')->orderByDesc('id');

            foreach (['report_type', 'status'] as $filter) {
                if (isset($payload[$filter])) {
                    $query->where($filter, $payload[$filter]);
                }
            }

            if (isset($payload['period_start'])) {
                $query->whereDate('period_start', '>=', $payload['period_start']);
            }

            if (isset($payload['period_end'])) {
                $query->whereDate('period_end', '<=', $payload['period_end']);
            }

            $reports = $query->paginate($perPage);

            return ApiResponse::success('Data retrieved successfully', $reports->items(), [
                'current_page' => $reports->currentPage(),
                'per_page' => $reports->perPage(),
                'total' => $reports->total(),
                'last_page' => $reports->lastPage(),
            ]);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve reports');
        }
    }

    public function latestReport(): JsonResponse
    {
        try {
            $report = DB::table('agent_reports')
                ->orderByDesc('generated_at')
                ->orderByDesc('id')
                ->first();

            return ApiResponse::success('Data retrieved successfully', $report);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve latest report');
        }
    }

    public function showReport(string $id): JsonResponse
    {
        try {
            $report = DB::table('agent_reports')->where('id', $id)->first();

            if (! $report) {
                return ApiResponse::error('Data not found', ['id' => ['The selected report was not found.']], 404);
            }

            return ApiResponse::success('Data retrieved successfully', $report);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve report');
        }
    }

    public function storeReport(Request $request): JsonResponse
    {
        try {
            $payload = Validator::make($request->all(), [
                'report_type' => ['required', 'string', 'max:50'],
                'period_start' => ['required', 'date'],
                'period_end' => ['required', 'date', 'after_or_equal:period_start'],
                'status' => ['required', 'string', Rule::in(['normal', 'warning', 'critical'])],
                'summary' => ['required', 'string', 'max:1000'],
                'payload_json' => ['nullable', 'array'],
                'data_hash' => ['nullable', 'string', 'max:128'],
                'generated_by' => ['required', 'string', Rule::in(['manual', 'scheduler', 'critical_trigger', 'codex'])],
                'generated_at' => ['nullable', 'date'],
            ])->validate();

            $id = DB::table('agent_reports')->insertGetId([
                'report_type' => $payload['report_type'],
                'period_start' => $payload['period_start'],
                'period_end' => $payload['period_end'],
                'status' => $payload['status'],
                'summary' => $payload['summary'],
                'payload_json' => isset($payload['payload_json']) ? json_encode($payload['payload_json']) : null,
                'data_hash' => $payload['data_hash'] ?? null,
                'generated_by' => $payload['generated_by'],
                'generated_at' => $payload['generated_at'] ?? now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ApiResponse::success('Data created successfully', DB::table('agent_reports')->where('id', $id)->first(), null, 201);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to create report');
        }
    }

    public function memories(Request $request): JsonResponse
    {
        try {
            $payload = Validator::make($request->query(), [
                'page' => ['nullable', 'integer', 'min:1'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'memory_type' => ['nullable', 'string', 'max:50'],
                'memory_key' => ['nullable', 'string', 'max:150'],
            ])->validate();

            $perPage = min(max((int) ($payload['per_page'] ?? 15), 1), 100);
            $query = DB::table('agent_memories')->orderByDesc('id');

            foreach (['memory_type', 'memory_key'] as $filter) {
                if (isset($payload[$filter])) {
                    $query->where($filter, $payload[$filter]);
                }
            }

            $memories = $query->paginate($perPage);

            return ApiResponse::success('Data retrieved successfully', $memories->items(), [
                'current_page' => $memories->currentPage(),
                'per_page' => $memories->perPage(),
                'total' => $memories->total(),
                'last_page' => $memories->lastPage(),
            ]);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve memories');
        }
    }

    public function storeMemory(Request $request): JsonResponse
    {
        try {
            $payload = Validator::make($request->all(), [
                'memory_key' => ['required', 'string', 'max:150'],
                'memory_type' => ['required', 'string', Rule::in(['rule', 'observation', 'preference', 'process_note'])],
                'content' => ['required', 'string'],
                'metadata_json' => ['nullable', 'array'],
            ])->validate();

            $id = DB::table('agent_memories')->insertGetId([
                'memory_key' => $payload['memory_key'],
                'memory_type' => $payload['memory_type'],
                'content' => $payload['content'],
                'metadata_json' => isset($payload['metadata_json']) ? json_encode($payload['metadata_json']) : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ApiResponse::success('Data created successfully', DB::table('agent_memories')->where('id', $id)->first(), null, 201);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to create memory');
        }
    }

    public function healthSummary(): JsonResponse
    {
        try {
            $counts = DB::table('agent_monitoring_events')
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status');

            return ApiResponse::success('Data retrieved successfully', [
                'events' => [
                    'normal' => (int) ($counts['normal'] ?? 0),
                    'warning' => (int) ($counts['warning'] ?? 0),
                    'critical' => (int) ($counts['critical'] ?? 0),
                    'missing' => (int) ($counts['missing'] ?? 0),
                    'outlier' => (int) ($counts['outlier'] ?? 0),
                    'unacknowledged' => DB::table('agent_monitoring_events')->where('is_acknowledged', false)->count(),
                ],
                'latest_report' => DB::table('agent_reports')->orderByDesc('generated_at')->orderByDesc('id')->first(),
                'latest_critical_events' => DB::table('agent_monitoring_events')->where('severity', 'critical')->orWhere('status', 'critical')->orderByDesc('id')->limit(5)->get(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve health summary');
        }
    }

    public function requestAnalysis(Request $request): JsonResponse
    {
        try {
            $payload = Validator::make($request->all(), [
                'report_type' => ['required', 'string', Rule::in(['daily', 'monthly', 'yearly', 'shift', 'critical_incident'])],
                'period_start' => ['required', 'date'],
                'period_end' => ['required', 'date', 'after_or_equal:period_start'],
                'mode' => ['nullable', 'string', Rule::in(['manual', 'scheduler', 'critical_trigger'])],
                'force_rerun' => ['nullable', 'boolean'],
            ])->validate();

            $mode = $payload['mode'] ?? 'manual';
            $dataHash = AgentMonitoringDataHasher::make($payload['report_type'], $payload['period_start'], $payload['period_end']);

            if (! ($payload['force_rerun'] ?? false)) {
                $latestReport = DB::table('agent_reports')
                    ->where('report_type', $payload['report_type'])
                    ->where('period_start', $payload['period_start'])
                    ->where('period_end', $payload['period_end'])
                    ->where('data_hash', $dataHash)
                    ->orderByDesc('generated_at')
                    ->first();

                if ($latestReport) {
                    return ApiResponse::success('Latest analysis is still up to date', [
                        'request_created' => false,
                        'data_hash' => $dataHash,
                        'latest_report' => $latestReport,
                    ]);
                }
            }

            $user = $request->attributes->get('auth_user');
            $id = DB::table('agent_analysis_requests')->insertGetId([
                'report_type' => $payload['report_type'],
                'period_start' => $payload['period_start'],
                'period_end' => $payload['period_end'],
                'mode' => $mode,
                'status' => 'pending',
                'data_hash' => $dataHash,
                'requested_by' => $user->user_id ?? null,
                'requested_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ApiResponse::success('Analysis request created successfully', [
                'request_created' => true,
                'analysis_request' => DB::table('agent_analysis_requests')->where('id', $id)->first(),
            ], null, 201);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to request analysis');
        }
    }

    public function analysisRequests(Request $request): JsonResponse
    {
        try {
            $payload = Validator::make($request->query(), [
                'page' => ['nullable', 'integer', 'min:1'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'status' => ['nullable', 'string', Rule::in(['pending', 'running', 'completed', 'failed', 'cancelled'])],
                'report_type' => ['nullable', 'string', 'max:50'],
            ])->validate();

            $perPage = min(max((int) ($payload['per_page'] ?? 15), 1), 100);
            $query = DB::table('agent_analysis_requests')->orderByDesc('id');

            foreach (['status', 'report_type'] as $filter) {
                if (isset($payload[$filter])) {
                    $query->where($filter, $payload[$filter]);
                }
            }

            $requests = $query->paginate($perPage);

            return ApiResponse::success('Data retrieved successfully', $requests->items(), [
                'current_page' => $requests->currentPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
                'last_page' => $requests->lastPage(),
            ]);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve analysis requests');
        }
    }

    public function showAnalysisRequest(string $id): JsonResponse
    {
        try {
            $request = DB::table('agent_analysis_requests')->where('id', $id)->first();

            if (! $request) {
                return ApiResponse::error('Data not found', ['id' => ['The selected analysis request was not found.']], 404);
            }

            return ApiResponse::success('Data retrieved successfully', $request);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve analysis request');
        }
    }
}
