<?php

namespace App\Console\Commands;

use App\Helpers\BestPracticeRecommendationEngine;
use Illuminate\Console\Command;

class GenerateBestPracticeRecommendations extends Command
{
    protected $signature = 'best-practice:generate-recommendations {--date=} {--source=all} {--force}';

    protected $description = 'Generate best practice recommendations from monitoring, static recommendations, and ML prediction results.';

    public function handle(): int
    {
        $source = (string) $this->option('source');

        if (! in_array($source, ['all', 'monitoring', 'recommendation', 'ml'], true)) {
            $this->error('Invalid source. Allowed values: all, monitoring, recommendation, ml.');

            return self::FAILURE;
        }

        $stats = BestPracticeRecommendationEngine::generate([
            'date' => $this->option('date') ?: null,
            'source' => $source,
            'force' => (bool) $this->option('force'),
        ]);

        $this->info(sprintf(
            'Best practice recommendations generated. Created: %s, skipped: %s, explanations: %s, errors: %s.',
            $stats['created'],
            $stats['skipped'],
            $stats['explanations'],
            $stats['errors']
        ));

        return $stats['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
