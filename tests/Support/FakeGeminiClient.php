<?php

namespace Tests\Support;

use App\Domains\Settings\ManageAiAssistant\Gemini\GeminiClientInterface;

class FakeGeminiClient implements GeminiClientInterface
{
    public bool $configured = true;

    /**
     * @var list<array<string, mixed>>
     */
    public array $responses = [];

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    /**
     * @param  list<array<string, mixed>>  $contents
     * @param  list<array<string, mixed>>  $functionDeclarations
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
     * @param  list<array<string, mixed>>  $parts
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
