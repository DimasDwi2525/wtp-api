<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class RecommendationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $payload = Validator::make($request->query(), [
                'page' => ['nullable', 'integer', 'min:1'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'status' => ['nullable', 'string', Rule::in(['open', 'acknowledged', 'resolved', 'dismissed'])],
                'priority' => ['nullable', 'string', Rule::in(['low', 'medium', 'high', 'critical'])],
                'area' => ['nullable', 'string', 'max:100'],
                'parameter' => ['nullable', 'string', 'max:100'],
            ])->validate();

            $perPage = min(max((int) ($payload['per_page'] ?? 15), 1), 100);
            $query = DB::table('recommendation_results')->orderByDesc('id');

            foreach (['status', 'priority', 'area', 'parameter'] as $filter) {
                if (isset($payload[$filter])) {
                    $query->where($filter, $payload[$filter]);
                }
            }

            $recommendations = $query->paginate($perPage);

            return ApiResponse::success('Data retrieved successfully', $recommendations->items(), [
                'current_page' => $recommendations->currentPage(),
                'per_page' => $recommendations->perPage(),
                'total' => $recommendations->total(),
                'last_page' => $recommendations->lastPage(),
            ]);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve recommendations');
        }
    }

    public function latest(): JsonResponse
    {
        try {
            $recommendations = DB::table('recommendation_results')
                ->orderByDesc('id')
                ->limit(10)
                ->get();

            return ApiResponse::success('Data retrieved successfully', $recommendations);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve latest recommendations');
        }
    }

    public function summary(): JsonResponse
    {
        try {
            $statusCounts = DB::table('recommendation_results')
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status');
            $priorityCounts = DB::table('recommendation_results')
                ->select('priority', DB::raw('COUNT(*) as total'))
                ->groupBy('priority')
                ->pluck('total', 'priority');

            return ApiResponse::success('Data retrieved successfully', [
                'status' => [
                    'open' => (int) ($statusCounts['open'] ?? 0),
                    'acknowledged' => (int) ($statusCounts['acknowledged'] ?? 0),
                    'resolved' => (int) ($statusCounts['resolved'] ?? 0),
                    'dismissed' => (int) ($statusCounts['dismissed'] ?? 0),
                ],
                'priority' => [
                    'low' => (int) ($priorityCounts['low'] ?? 0),
                    'medium' => (int) ($priorityCounts['medium'] ?? 0),
                    'high' => (int) ($priorityCounts['high'] ?? 0),
                    'critical' => (int) ($priorityCounts['critical'] ?? 0),
                ],
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve recommendation summary');
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $recommendation = DB::table('recommendation_results')->where('id', $id)->first();

            if (! $recommendation) {
                return ApiResponse::error('Data not found', ['id' => ['The selected recommendation was not found.']], 404);
            }

            return ApiResponse::success('Data retrieved successfully', $recommendation);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve recommendation');
        }
    }

    public function acknowledge(Request $request, string $id): JsonResponse
    {
        return $this->mark($request, $id, 'acknowledged');
    }

    public function resolve(Request $request, string $id): JsonResponse
    {
        return $this->mark($request, $id, 'resolved');
    }

    private function mark(Request $request, string $id, string $status): JsonResponse
    {
        try {
            $recommendation = DB::table('recommendation_results')->where('id', $id)->first();

            if (! $recommendation) {
                return ApiResponse::error('Data not found', ['id' => ['The selected recommendation was not found.']], 404);
            }

            $user = $request->attributes->get('auth_user');
            $updates = [
                'status' => $status,
                'updated_at' => now(),
            ];

            if ($status === 'acknowledged') {
                $updates['acknowledged_by'] = $user->user_id ?? null;
                $updates['acknowledged_at'] = now();
            }

            if ($status === 'resolved') {
                $updates['resolved_by'] = $user->user_id ?? null;
                $updates['resolved_at'] = now();
            }

            DB::table('recommendation_results')->where('id', $id)->update($updates);

            return ApiResponse::success('Data updated successfully', DB::table('recommendation_results')->where('id', $id)->first());
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to update recommendation');
        }
    }
}
