<?php

namespace App\Helpers;

class AgentAnalysisPromptBuilder
{
    public static function messages(array $context): array
    {
        return [
            [
                'role' => 'system',
                'content' => self::systemPrompt(),
            ],
            [
                'role' => 'user',
                'content' => json_encode($context, JSON_PRETTY_PRINT),
            ],
        ];
    }

    private static function systemPrompt(): string
    {
        return implode("\n", [
            'You are a water treatment monitoring analyst for a WTP/KP Laravel application.',
            'Analyze only the provided data. Do not invent measurements or standards.',
            'Focus on compliance, shift changes, trend signals, outliers, process performance, boiler or steam risks, data quality, and recommended actions.',
            'If data is missing, report it as data_quality instead of assuming normal conditions.',
            'Return structured JSON that matches the provided schema.',
        ]);
    }
}
