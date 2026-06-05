<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Helpers\MlDashboardChartBuilder;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class MlDashboardController extends Controller
{
    public function chartData(Request $request): JsonResponse
    {
        try {
            $payload = Validator::make($request->query(), [
                'date_from' => ['nullable', 'date'],
                'date_to' => ['nullable', 'date'],
                'area' => ['nullable', 'string', 'max:150'],
                'asset' => ['nullable', 'string', 'max:150'],
                'parameter' => ['nullable', 'string', 'max:100'],
                'priority' => ['nullable', 'string', Rule::in(['low', 'medium', 'high', 'critical'])],
                'category' => ['nullable', 'string', Rule::in([
                    'data_quality',
                    'process_anomaly',
                    'predictive_alert',
                    'process_correlation',
                    'maintenance_health',
                ])],
                'status' => ['nullable', 'string', Rule::in(['open', 'acknowledged', 'resolved', 'dismissed'])],
                'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
                'recommendation_limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            ])->validate();

            $payload['limit'] = min(max((int) ($payload['limit'] ?? 100), 1), 500);
            $payload['recommendation_limit'] = min(max((int) ($payload['recommendation_limit'] ?? 20), 1), 100);

            return ApiResponse::success('Data retrieved successfully', MlDashboardChartBuilder::build($payload));
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve ML dashboard chart data');
        }
    }
}
