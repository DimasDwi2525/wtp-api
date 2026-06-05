<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiAnalysisClient
{
    public function analyze(array $messages, array $schema, string $model): array
    {
        $apiKey = config('openai.api_key');

        if (! $apiKey) {
            throw new RuntimeException('OPENAI_API_KEY is not configured.');
        }

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->timeout((int) config('openai.timeout', 120))
            ->post(rtrim((string) config('openai.base_url'), '/').'/responses', [
                'model' => $model,
                'input' => $messages,
                'text' => [
                    'format' => [
                        'type' => 'json_schema',
                        'name' => 'agent_water_quality_analysis',
                        'strict' => true,
                        'schema' => $schema,
                    ],
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('OpenAI request failed: '.$response->body());
        }

        $raw = $response->json();
        $content = $this->extractOutputText($raw);
        $decoded = json_decode($content, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('OpenAI returned invalid JSON output.');
        }

        return [
            'response_id' => $raw['id'] ?? null,
            'payload' => $decoded,
            'usage' => [
                'input_tokens' => $raw['usage']['input_tokens'] ?? $raw['usage']['prompt_tokens'] ?? null,
                'output_tokens' => $raw['usage']['output_tokens'] ?? $raw['usage']['completion_tokens'] ?? null,
            ],
            'raw' => $raw,
        ];
    }

    private function extractOutputText(array $raw): string
    {
        if (isset($raw['output_text']) && is_string($raw['output_text'])) {
            return $raw['output_text'];
        }

        foreach ($raw['output'] ?? [] as $output) {
            foreach ($output['content'] ?? [] as $content) {
                if (isset($content['text']) && is_string($content['text'])) {
                    return $content['text'];
                }
            }
        }

        throw new RuntimeException('OpenAI response did not include output text.');
    }
}
