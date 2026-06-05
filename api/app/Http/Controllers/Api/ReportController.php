<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Helpers\ReportDataBuilder;
use App\Helpers\WaterReportTemplateExporter;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ReportController extends Controller
{
    public function monthlyConsumption(Request $request): JsonResponse
    {
        try {
            $payload = $this->validatedMonth($request);

            return ApiResponse::success('Data retrieved successfully', ReportDataBuilder::monthlyConsumption($payload['month']));
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve monthly consumption report');
        }
    }

    public function monthlyWaterAnalysis(Request $request): JsonResponse
    {
        try {
            $payload = $this->validatedMonth($request);

            return ApiResponse::success('Data retrieved successfully', ReportDataBuilder::monthlyWaterAnalysis($payload['month']));
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve monthly water analysis report');
        }
    }

    public function dailyWaterAnalysis(Request $request): JsonResponse
    {
        try {
            $payload = Validator::make($request->query(), [
                'date' => ['required', 'date_format:Y-m-d'],
            ])->validate();

            return ApiResponse::success('Data retrieved successfully', ReportDataBuilder::dailyWaterAnalysis($payload['date']));
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to retrieve daily water analysis report');
        }
    }

    public function monthlyTemplateExport(Request $request): JsonResponse|BinaryFileResponse
    {
        try {
            $payload = $this->validatedMonth($request);
            $export = WaterReportTemplateExporter::monthly($payload['month']);

            return response()->download($export['path'], $export['filename'], [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(false);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to export monthly water report');
        }
    }

    public function dailyTemplateExport(Request $request): JsonResponse|BinaryFileResponse
    {
        try {
            $payload = Validator::make($request->query(), [
                'date' => ['required', 'date_format:Y-m-d'],
            ])->validate();
            $export = WaterReportTemplateExporter::daily($payload['date']);

            return response()->download($export['path'], $export['filename'], [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(false);
        } catch (ValidationException $exception) {
            return ApiResponse::error('Bad request', $exception->errors(), 400);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Failed to export daily water report');
        }
    }

    private function validatedMonth(Request $request): array
    {
        return Validator::make($request->query(), [
            'month' => ['required', 'date_format:Y-m'],
        ])->validate();
    }
}
