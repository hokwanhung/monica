<?php

namespace App\Services\AiAssistant\Gemini;

use App\Services\AiAssistant\GeminiApiKey;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class GeminiClient implements GeminiClientInterface
{
    public function __construct(private GeminiApiKey $apiKey)
    {
    }

    public function isConfigured(): bool
    {
        return $this->apiKey->isConfigured();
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

        $response = null;
        $attempts = 3;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = Http::timeout(60)
                    ->acceptJson()
                    ->withHeaders([
                        'x-goog-api-key' => (string) $this->apiKey->get(),
                    ])
                    ->post($url, $payload);
            } catch (ConnectionException $exception) {
                if ($attempt >= 2) {
                    throw new RuntimeException('Gemini request failed.');
                }
                usleep(400000 * $attempt);
                continue;
            } catch (Throwable $exception) {
                throw new RuntimeException('Gemini request failed.');
            }

            if ($response->successful()) {
                /** @var array<string, mixed> $json */
                $json = $response->json() ?? [];

                return $json;
            }

            $status = $response->status();
            $retryable = in_array($status, [429, 500, 503], true);
            if (! $retryable || $attempt === $attempts) {
                Log::warning('Gemini request failed.', [
                    'status' => $status,
                    'error' => substr((string) $response->json('error.message'), 0, 300),
                ]);

                if ($status === 429 || $status === 503) {
                    throw new RuntimeException('Gemini is busy. Try again in a moment.');
                }

                throw new RuntimeException('Gemini request failed.');
            }

            usleep(400000 * $attempt);
        }

        throw new RuntimeException('Gemini request failed.');
    }
}
