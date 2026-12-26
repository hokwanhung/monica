<?php

namespace App\Services\AiAssistant\Gemini;

interface GeminiClientInterface
{
    public function isConfigured(): bool;

    /**
     * @param  array<int, array<string, mixed>>  $contents
     * @param  array<int, array<string, mixed>>  $functionDeclarations
     * @return array<string, mixed>
     */
    public function generate(array $contents, array $functionDeclarations, string $systemInstruction): array;
}
