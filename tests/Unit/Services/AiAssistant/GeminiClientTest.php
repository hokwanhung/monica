<?php

namespace Tests\Unit\Services\AiAssistant;

use App\Services\AiAssistant\Gemini\GeminiClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    public function test_it_posts_generate_content_with_function_declarations()
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-3.8-flash',
            'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'role' => 'model',
                            'parts' => [
                                ['text' => 'Hello'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = app(GeminiClient::class);
        $response = $client->generate(
            [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => 'Hi'],
                    ],
                ],
            ],
            [
                [
                    'name' => 'search_contacts',
                    'description' => 'Search',
                    'parameters' => ['type' => 'object'],
                ],
            ],
            'You are Monica.'
        );

        $this->assertSame('Hello', $response['candidates'][0]['content']['parts'][0]['text']);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'gemini-3.8-flash:generateContent')
                && $request->hasHeader('x-goog-api-key', 'test-key');
        });
    }

    public function test_it_retries_when_gemini_is_busy()
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-3.8-flash',
            'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'busy', 'status' => 'UNAVAILABLE']], 503)
                ->push([
                    'candidates' => [
                        [
                            'content' => [
                                'role' => 'model',
                                'parts' => [
                                    ['text' => 'Hello'],
                                ],
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $client = app(GeminiClient::class);
        $response = $client->generate(
            [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => 'Hi'],
                    ],
                ],
            ],
            [],
            'You are Monica.'
        );

        $this->assertSame('Hello', $response['candidates'][0]['content']['parts'][0]['text']);
        Http::assertSentCount(2);
    }
}
