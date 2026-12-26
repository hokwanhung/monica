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
     * @param  array<int, array<string, mixed>>  $parts
     * @return array<string, mixed>
     */
    public static function modelParts(array $parts): array
    {
        return [
            'candidates' => [
                [
                    'content' => [
                        'role' => 'model',
                        'parts' => $parts,
                    ],
                ],
            ],
        ];
    }
}
