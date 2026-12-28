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

    /**
     * @param  array<int, array<string, mixed>>  $contents
     * @param  array<int, array<string, mixed>>  $functionDeclarations
     * @param  callable(string): void|null  $onText
     * @return array<string, mixed>
     */
    public function generateStream(array $contents, array $functionDeclarations, string $systemInstruction, ?callable $onText = null): array;
}
