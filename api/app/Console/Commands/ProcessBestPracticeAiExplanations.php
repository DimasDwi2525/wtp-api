<?php

namespace App\Console\Commands;

use App\Helpers\BestPracticeAiExplanationContextBuilder;
use App\Helpers\BestPracticeAiExplanationPromptBuilder;
use App\Helpers\BestPracticeAiExplanationResultValidator;
use App\Helpers\BestPracticeAiExplanationSaver;
use App\Helpers\OpenAiAnalysisClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessBestPracticeAiExplanations extends Command
{
    protected $signature = 'best-practice:process-ai-explanations {--limit=10} {--id=} {--force}';

    protected $description = 'Process pending best practice AI explanations with OpenAI.';

    public function handle(OpenAiAnalysisClient $client): int
    {
        $explanations = $this->pendingExplanations();

        foreach ($explanations as $explanation) {
            $this->processExplanation($client, $explanation);
        }

        $this->info(sprintf('Processed %s best practice AI explanation(s).', $explanations->count()));

        return self::SUCCESS;
    }

    private function pendingExplanations()
    {
        $query = DB::table('best_practice_ai_explanations');

        if ($this->option('id')) {
            return $query->where('id', $this->option('id'))->limit(1)->get();
        }

        return $query
            ->where('status', 'pending')
            ->orderBy('id')
            ->limit(max((int) $this->option('limit'), 1))
            ->get();
    }

    private function processExplanation(OpenAiAnalysisClient $client, object $explanation): void
    {
        $model = (string) config('openai.analysis_model');

        try {
            $recommendation = DB::table('best_practice_recommendations')->where('id', $explanation->recommendation_id)->first();

            if (! $recommendation) {
                BestPracticeAiExplanationSaver::saveFailed($explanation, $model, 'Best practice recommendation was not found.');

                return;
            }

            DB::table('best_practice_ai_explanations')
                ->where('id', $explanation->id)
                ->update([
                    'status' => 'running',
                    'model' => $model,
                    'updated_at' => now(),
                ]);

            $freshExplanation = DB::table('best_practice_ai_explanations')->where('id', $explanation->id)->first();
            $context = BestPracticeAiExplanationContextBuilder::build($recommendation, $freshExplanation);
            $messages = BestPracticeAiExplanationPromptBuilder::messages($context);
            $result = $client->analyze($messages, BestPracticeAiExplanationResultValidator::schema(), $model);
            $payload = BestPracticeAiExplanationResultValidator::validate($result['payload']);

            BestPracticeAiExplanationSaver::saveCompleted($freshExplanation, $recommendation, $payload, $result, $model, $context);
        } catch (Throwable $exception) {
            report($exception);

            BestPracticeAiExplanationSaver::saveFailed($explanation, $model, $exception->getMessage());
        }
    }
}
