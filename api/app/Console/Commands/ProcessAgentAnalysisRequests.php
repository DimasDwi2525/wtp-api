<?php

namespace App\Console\Commands;

use App\Helpers\AgentAnalysisContextBuilder;
use App\Helpers\AgentAnalysisPromptBuilder;
use App\Helpers\AgentAnalysisReportSaver;
use App\Helpers\AgentAnalysisResultValidator;
use App\Helpers\OpenAiAnalysisClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessAgentAnalysisRequests extends Command
{
    protected $signature = 'agent:process-analysis-requests {--limit=5} {--id=} {--force}';

    protected $description = 'Process pending agent analysis requests with OpenAI.';

    public function handle(OpenAiAnalysisClient $client): int
    {
        $requests = $this->pendingRequests();

        foreach ($requests as $request) {
            $this->processRequest($client, $request);
        }

        $this->info(sprintf('Processed %s analysis request(s).', $requests->count()));

        return self::SUCCESS;
    }

    private function pendingRequests()
    {
        $query = DB::table('agent_analysis_requests');

        if ($this->option('id')) {
            return $query->where('id', $this->option('id'))->limit(1)->get();
        }

        return $query
            ->where('status', 'pending')
            ->where('retry_count', '<', (int) config('openai.analysis_retry_max', 3))
            ->orderBy('id')
            ->limit(max((int) $this->option('limit'), 1))
            ->get();
    }

    private function processRequest(OpenAiAnalysisClient $client, object $request): void
    {
        $model = $this->modelFor($request);

        try {
            if (! $this->option('force') && AgentAnalysisReportSaver::matchingReportExists($request)) {
                DB::table('agent_analysis_requests')
                    ->where('id', $request->id)
                    ->update([
                        'status' => 'completed',
                        'model' => $model,
                        'processed_at' => now(),
                        'finished_at' => now(),
                        'updated_at' => now(),
                    ]);

                return;
            }

            DB::table('agent_analysis_requests')
                ->where('id', $request->id)
                ->whereIn('status', ['pending', 'running'])
                ->update([
                    'status' => 'running',
                    'model' => $model,
                    'started_at' => now(),
                    'retry_count' => ((int) ($request->retry_count ?? 0)) + 1,
                    'updated_at' => now(),
                ]);

            $freshRequest = DB::table('agent_analysis_requests')->where('id', $request->id)->first();
            $context = AgentAnalysisContextBuilder::build($freshRequest);
            $messages = AgentAnalysisPromptBuilder::messages($context);
            $result = $client->analyze($messages, AgentAnalysisResultValidator::schema(), $model);
            $payload = AgentAnalysisResultValidator::validate($result['payload']);
            AgentAnalysisReportSaver::save($freshRequest, $payload, $model);

            DB::table('agent_analysis_requests')
                ->where('id', $request->id)
                ->update([
                    'status' => 'completed',
                    'openai_response_id' => $result['response_id'],
                    'input_tokens' => $result['usage']['input_tokens'] ?? null,
                    'output_tokens' => $result['usage']['output_tokens'] ?? null,
                    'processed_at' => now(),
                    'finished_at' => now(),
                    'error_message' => null,
                    'updated_at' => now(),
                ]);
        } catch (Throwable $exception) {
            report($exception);

            DB::table('agent_analysis_requests')
                ->where('id', $request->id)
                ->update([
                    'status' => 'failed',
                    'model' => $model,
                    'error_message' => $exception->getMessage(),
                    'finished_at' => now(),
                    'updated_at' => now(),
                ]);
        }
    }

    private function modelFor(object $request): string
    {
        if (in_array($request->report_type, ['critical_incident', 'yearly'], true)) {
            return (string) config('openai.critical_model');
        }

        return (string) config('openai.analysis_model');
    }
}
