<?php

namespace Tests\Unit\Domains\Settings\ManageAiAssistant;

use App\Domains\Settings\ManageAiAssistant\Gemini\GeminiClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    /** @test */
    public function it_posts_generate_content_with_function_declarations(): void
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

        $client = new GeminiClient;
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
                    'name' => 'list_vaults',
                    'description' => 'List vaults',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => new \stdClass,
                    ],
                ],
            ],
            'You are a test assistant.',
        );

        $this->assertSame('Hello', $response['candidates'][0]['content']['parts'][0]['text']);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'models/gemini-3.8-flash:generateContent')
                && $request->hasHeader('x-goog-api-key', 'test-key')
                && $request['generationConfig']['thinkingConfig']['thinkingLevel'] === 'LOW'
                && $request['tools'][0]['functionDeclarations'][0]['name'] === 'list_vaults';
        });
    }
}
