<?php

namespace Tests\Support;

use App\Services\AiAssistant\Gemini\GeminiClientInterface;

class FakeGeminiClient implements GeminiClientInterface
{
    public bool $configured = true;

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $responses = [];

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    /**
     * @param  array<int, array<string, mixed>>  $contents
     * @param  array<int, array<string, mixed>>  $functionDeclarations
     * @return array<string, mixed>
     */
    public function generate(array $contents, array $functionDeclarations, string $systemInstruction): array
    {
        if ($this->responses === []) {
            return [
                'candidates' => [
                    [
                        'content' => [
                            'role' => 'model',
                            'parts' => [
                                ['text' => 'Please confirm if this looks right.'],
                            ],
                        ],
                    ],
                ],
            ];
        }

        return array_shift($this->responses);
    }

    /**
     * @param  array<int, array<string, mixed>>  $contents
     * @param  array<int, array<string, mixed>>  $functionDeclarations
     * @param  callable(string): void|null  $onText
     * @return array<string, mixed>
     */
    public function generateStream(array $contents, array $functionDeclarations, string $systemInstruction, ?callable $onText = null): array
    {
        $response = $this->generate($contents, $functionDeclarations, $systemInstruction);
        $parts = $response['candidates'][0]['content']['parts'] ?? [];
        if ($onText && is_array($parts)) {
            foreach ($parts as $part) {
                if (is_array($part) && isset($part['text']) && is_string($part['text']) && empty($part['thought'])) {
                    $onText($part['text']);
                }
            }
        }

        return $response;
    }

    /**
     * @param  array<int, array<string, mixed>>  $parts
     * @param  array<string, int>  $usageMetadata
     * @return array<string, mixed>
     */
    public static function modelParts(array $parts, array $usageMetadata = []): array
    {
        $response = [
            'candidates' => [
                [
                    'content' => [
                        'role' => 'model',
                        'parts' => $parts,
                    ],
                ],
            ],
        ];

        if ($usageMetadata !== []) {
            $response['usageMetadata'] = $usageMetadata;
        }

        return $response;
    }
}
