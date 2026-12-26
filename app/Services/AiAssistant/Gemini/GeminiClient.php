<?php

namespace App\Services\AiAssistant\Gemini;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class GeminiClient implements GeminiClientInterface
{
    public function isConfigured(): bool
    {
        return filled(config('services.gemini.api_key'));
    }

    /**
     * @param  array<int, array<string, mixed>>  $contents
     * @param  array<int, array<string, mixed>>  $functionDeclarations
     * @return array<string, mixed>
     */
    public function generate(array $contents, array $functionDeclarations, string $systemInstruction): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('The assistant is not configured.');
        }

        $model = (string) config('services.gemini.model', 'gemini-3.8-flash');
        $baseUrl = rtrim((string) config('services.gemini.base_url'), '/');
        $url = $baseUrl.'/models/'.$model.':generateContent';

        $payload = [
            'systemInstruction' => [
                'parts' => [
                    ['text' => $systemInstruction],
                ],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'thinkingConfig' => [
                    'thinkingLevel' => 'LOW',
                ],
            ],
        ];

        if ($functionDeclarations !== []) {
            $payload['tools'] = [
                [
                    'functionDeclarations' => $functionDeclarations,
                ],
            ];
        }

        try {
            $response = Http::timeout(60)
                ->acceptJson()
                ->withHeaders([
                    'x-goog-api-key' => (string) config('services.gemini.api_key'),
                ])
                ->post($url, $payload);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Gemini request failed.');
        } catch (Throwable $exception) {
            throw new RuntimeException('Gemini request failed.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('Gemini request failed.');
        }

        /** @var array<string, mixed> $json */
        $json = $response->json() ?? [];

        return $json;
    }
}
