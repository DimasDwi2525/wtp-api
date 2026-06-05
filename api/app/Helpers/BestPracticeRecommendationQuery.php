<?php

namespace App\Helpers;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class BestPracticeRecommendationQuery
{
    public static function base(array $filters = []): Builder
    {
        $query = DB::table('best_practice_recommendations');

        foreach (['status', 'priority', 'category', 'area', 'asset', 'parameter', 'source_type'] as $filter) {
            if (isset($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        if (isset($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        return $query;
    }

    public static function summary(): array
    {
        $statusCounts = DB::table('best_practice_recommendations')
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $priorityCounts = DB::table('best_practice_recommendations')
            ->select('priority', DB::raw('COUNT(*) as total'))
            ->groupBy('priority')
            ->pluck('total', 'priority');

        $categoryCounts = DB::table('best_practice_recommendations')
            ->select('category', DB::raw('COUNT(*) as total'))
            ->groupBy('category')
            ->pluck('total', 'category');

        return [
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
            'category' => $categoryCounts->map(fn ($total) => (int) $total)->toArray(),
        ];
    }

    public static function find(int|string $id): ?object
    {
        return DB::table('best_practice_recommendations')->where('id', $id)->first();
    }
}
