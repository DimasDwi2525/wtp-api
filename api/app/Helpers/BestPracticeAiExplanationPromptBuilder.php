<?php

namespace App\Helpers;

class BestPracticeAiExplanationPromptBuilder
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

    public static function systemPrompt(): string
    {
        return implode("\n", [
            'You are a WTP operational advisory assistant.',
            'Explain best-practice recommendations in Bahasa Indonesia for plant operators unless another language is requested.',
            'Use concise operational language that is easy for operators, chemists, and supervisors to understand.',
            'Do not invent measurements, standards, root causes, or field conditions.',
            'Never recommend automatic dosing changes, automatic set point changes, or equipment operation without human confirmation.',
            'Always include a safety note that the recommendation needs operator/chemist/supervisor confirmation.',
            'Return structured JSON that matches the provided schema.',
        ]);
    }
}
