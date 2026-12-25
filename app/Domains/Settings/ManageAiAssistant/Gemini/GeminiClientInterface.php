<?php

namespace App\Domains\Settings\ManageAiAssistant\Gemini;

interface GeminiClientInterface
{
    public function isConfigured(): bool;

    /**
     * @param  list<array<string, mixed>>  $contents
     * @param  list<array<string, mixed>>  $functionDeclarations
     * @return array<string, mixed>
     */
    public function generate(array $contents, array $functionDeclarations, string $systemInstruction): array;
}
