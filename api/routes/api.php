<?php

use App\Http\Controllers\Api\AgentMonitoringController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BestPracticeRecommendationController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\LogSheetResourceController;
use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\MlDashboardController;
use App\Http\Controllers\Api\RecommendationController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SummaryController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class);
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('jwt')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/masters/locations', [MasterDataController::class, 'locations']);
    Route::get('/masters/standard-ro', [MasterDataController::class, 'standardRo']);
    Route::get('/masters/standard-ro-process', [MasterDataController::class, 'standardRoProcess']);
    Route::get('/reports/monthly-consumption', [ReportController::class, 'monthlyConsumption']);
    Route::get('/reports/monthly-water-analysis', [ReportController::class, 'monthlyWaterAnalysis']);
    Route::get('/reports/daily-water-analysis', [ReportController::class, 'dailyWaterAnalysis']);
    Route::get('/reports/water-monthly-template-export', [ReportController::class, 'monthlyTemplateExport']);
    Route::get('/reports/water-daily-template-export', [ReportController::class, 'dailyTemplateExport']);
    Route::get('/recommendations', [RecommendationController::class, 'index']);
    Route::get('/recommendations/latest', [RecommendationController::class, 'latest']);
    Route::get('/recommendations/summary', [RecommendationController::class, 'summary']);
    Route::get('/recommendations/{id}', [RecommendationController::class, 'show']);
    Route::put('/recommendations/{id}/acknowledge', [RecommendationController::class, 'acknowledge']);
    Route::put('/recommendations/{id}/resolve', [RecommendationController::class, 'resolve']);
    Route::get('/best-practice-recommendations', [BestPracticeRecommendationController::class, 'index']);
    Route::get('/best-practice-recommendations/latest', [BestPracticeRecommendationController::class, 'latest']);
    Route::get('/best-practice-recommendations/summary', [BestPracticeRecommendationController::class, 'summary']);
    Route::get('/best-practice-recommendations/{id}', [BestPracticeRecommendationController::class, 'show']);
    Route::put('/best-practice-recommendations/{id}/acknowledge', [BestPracticeRecommendationController::class, 'acknowledge']);
    Route::put('/best-practice-recommendations/{id}/resolve', [BestPracticeRecommendationController::class, 'resolve']);
    Route::put('/best-practice-recommendations/{id}/dismiss', [BestPracticeRecommendationController::class, 'dismiss']);
    Route::get('/best-practice-recommendations/{id}/ai-explanations', [BestPracticeRecommendationController::class, 'aiExplanations']);
    Route::post('/best-practice-recommendations/{id}/ai-explanations/run', [BestPracticeRecommendationController::class, 'requestAiExplanation']);
    Route::get('/summaries/wtp', [SummaryController::class, 'wtp']);
    Route::get('/summaries/ro-process', [SummaryController::class, 'roProcess']);
    Route::get('/summaries/wwtp-ol', [SummaryController::class, 'wwtpOl']);
    Route::get('/agent/monitoring/events', [AgentMonitoringController::class, 'events']);
    Route::get('/agent/monitoring/events/latest', [AgentMonitoringController::class, 'latestEvents']);
    Route::get('/agent/monitoring/events/summary', [AgentMonitoringController::class, 'eventsSummary']);
    Route::put('/agent/monitoring/events/{id}/acknowledge', [AgentMonitoringController::class, 'acknowledgeEvent']);
    Route::get('/agent/reports', [AgentMonitoringController::class, 'reports']);
    Route::post('/agent/reports', [AgentMonitoringController::class, 'storeReport']);
    Route::get('/agent/reports/latest', [AgentMonitoringController::class, 'latestReport']);
    Route::get('/agent/reports/{id}', [AgentMonitoringController::class, 'showReport']);
    Route::get('/agent/memories', [AgentMonitoringController::class, 'memories']);
    Route::post('/agent/memories', [AgentMonitoringController::class, 'storeMemory']);
    Route::get('/agent/health-summary', [AgentMonitoringController::class, 'healthSummary']);
    Route::post('/agent/analysis/run', [AgentMonitoringController::class, 'requestAnalysis']);
    Route::get('/agent/analysis/requests', [AgentMonitoringController::class, 'analysisRequests']);
    Route::get('/agent/analysis/requests/{id}', [AgentMonitoringController::class, 'showAnalysisRequest']);
    Route::get('/ml/dashboard/chart-data', [MlDashboardController::class, 'chartData']);

    foreach ([
        'wtp',
        'ro-plant',
        'ro-process',
        'wwtp-ol',
        'chemical-usage',
        'coal-sieve',
        'condenser',
        'mb-running-data',
        'ro-pump-running-hours',
        'swro-uf-pressure',
        'bwro-pressure',
        'water-production',
    ] as $logSheet) {
        Route::prefix('/log-sheets/'.$logSheet)
            ->group(function () use ($logSheet) {
                Route::get('/', [LogSheetResourceController::class, 'index'])
                    ->defaults('logSheet', $logSheet);
                Route::post('/', [LogSheetResourceController::class, 'store'])
                    ->defaults('logSheet', $logSheet);
                Route::get('/{id}', [LogSheetResourceController::class, 'show'])
                    ->defaults('logSheet', $logSheet);
                Route::put('/{id}', [LogSheetResourceController::class, 'update'])
                    ->defaults('logSheet', $logSheet);
                Route::delete('/{id}', [LogSheetResourceController::class, 'destroy'])
                    ->defaults('logSheet', $logSheet);
            });
    }
});
