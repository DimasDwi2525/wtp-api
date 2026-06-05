<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Helpers\BestPracticeRecommendationQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class BestPracticeRecommendationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $payload = $this->validatedFilters($request);
            $perPage = min(max((int) ($payload['per_page'] ?? 15), 1), 100);
            $recommendations = BestPracticeRecommendationQuery::base($payload)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate($perPage);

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

            return ApiResponse::error('Failed to retrieve best practice recommendations');
        }
    }

    public function latest(Request $request): JsonResponse
    {
        try {
            $payload = Validator::make($request->query(), [
                'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
                'status' => ['nullable', 'string', Rule::in(['open', 'acknowledged', 'resolved', 'dismissed'])],
                'priority' => ['nullable', 'string', Rule::in(['low', 'medium', 'high', 'critical'])],
                'category' => ['nullable', 'string', 'max:100'],
            ])->validate();

            $limit = min(max((int) ($payload['limit'] ?? 10), 1), 100);
            $payload['status'] ??= 'open';

            $recommendations = BestPracticeRecommendationQuery::base($payload)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get();

            return ApiResponse::success('Data retrieved successfully', $recommendations);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve latest best practice recommendations');
        }
    }

    public function summary(): JsonResponse
    {
        try {
            return ApiResponse::success('Data retrieved successfully', BestPracticeRecommendationQuery::summary());
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve best practice recommendation summary');
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $recommendation = BestPracticeRecommendationQuery::find($id);

            if (! $recommendation) {
                return ApiResponse::error('Data not found', ['id' => ['The selected best practice recommendation was not found.']], 404);
            }

            return ApiResponse::success('Data retrieved successfully', $recommendation);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve best practice recommendation');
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

    public function dismiss(Request $request, string $id): JsonResponse
    {
        return $this->mark($request, $id, 'dismissed');
    }

    public function aiExplanations(Request $request, string $id): JsonResponse
    {
        try {
            if (! BestPracticeRecommendationQuery::find($id)) {
                return ApiResponse::error('Data not found', ['id' => ['The selected best practice recommendation was not found.']], 404);
            }

            $payload = Validator::make($request->query(), [
                'page' => ['nullable', 'integer', 'min:1'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                'status' => ['nullable', 'string', Rule::in(['pending', 'running', 'completed', 'failed'])],
            ])->validate();

            $perPage = min(max((int) ($payload['per_page'] ?? 15), 1), 100);
            $query = DB::table('best_practice_ai_explanations')
                ->where('recommendation_id', $id)
                ->orderByDesc('id');

            if (isset($payload['status'])) {
                $query->where('status', $payload['status']);
            }

            $explanations = $query->paginate($perPage);

            return ApiResponse::success('Data retrieved successfully', $explanations->items(), [
                'current_page' => $explanations->currentPage(),
                'per_page' => $explanations->perPage(),
                'total' => $explanations->total(),
                'last_page' => $explanations->lastPage(),
            ]);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve AI explanations');
        }
    }

    public function requestAiExplanation(Request $request, string $id): JsonResponse
    {
        try {
            if (! (bool) config('best_practice.ai_agent_enabled', false)) {
                return ApiResponse::error('AI agent analysis is not enabled', [
                    'ai_agent' => ['AI agent analysis is disabled. Use the default action guidance until AI integration is enabled.'],
                ], 403);
            }

            if (! BestPracticeRecommendationQuery::find($id)) {
                return ApiResponse::error('Data not found', ['id' => ['The selected best practice recommendation was not found.']], 404);
            }

            $payload = Validator::make($request->all(), [
                'language' => ['nullable', 'string', Rule::in(['id', 'en'])],
                'audience' => ['nullable', 'string', Rule::in(['operator', 'chemist', 'supervisor'])],
                'force' => ['nullable', 'boolean'],
            ])->validate();

            if (! ($payload['force'] ?? false)) {
                $existing = DB::table('best_practice_ai_explanations')
                    ->where('recommendation_id', $id)
                    ->whereIn('status', ['pending', 'running', 'completed'])
                    ->orderByDesc('id')
                    ->first();

                if ($existing) {
                    return ApiResponse::success('AI explanation already exists', [
                        'request_created' => false,
                        'ai_explanation' => $existing,
                    ]);
                }
            }

            $explanationId = DB::table('best_practice_ai_explanations')->insertGetId([
                'recommendation_id' => $id,
                'status' => 'pending',
                'language' => $payload['language'] ?? 'id',
                'audience' => $payload['audience'] ?? 'operator',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ApiResponse::success('AI explanation request created successfully', [
                'request_created' => true,
                'ai_explanation' => DB::table('best_practice_ai_explanations')->where('id', $explanationId)->first(),
            ], null, 201);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to request AI explanation');
        }
    }

    private function validatedFilters(Request $request): array
    {
        return Validator::make($request->query(), [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(['open', 'acknowledged', 'resolved', 'dismissed'])],
            'priority' => ['nullable', 'string', Rule::in(['low', 'medium', 'high', 'critical'])],
            'category' => ['nullable', 'string', 'max:100'],
            'area' => ['nullable', 'string', 'max:150'],
            'asset' => ['nullable', 'string', 'max:150'],
            'parameter' => ['nullable', 'string', 'max:100'],
            'source_type' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ])->validate();
    }

    private function mark(Request $request, string $id, string $status): JsonResponse
    {
        try {
            $recommendation = BestPracticeRecommendationQuery::find($id);

            if (! $recommendation) {
                return ApiResponse::error('Data not found', ['id' => ['The selected best practice recommendation was not found.']], 404);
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

            if (in_array($status, ['resolved', 'dismissed'], true)) {
                $updates['resolved_by'] = $user->user_id ?? null;
                $updates['resolved_at'] = now();
            }

            DB::table('best_practice_recommendations')->where('id', $id)->update($updates);

            return ApiResponse::success('Data updated successfully', BestPracticeRecommendationQuery::find($id));
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to update best practice recommendation');
        }
    }
}
