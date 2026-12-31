<?php

namespace Tests\Unit\Services\AiAssistant;

use App\Services\AiAssistant\Gemini\GeminiResponseParser;
use PHPUnit\Framework\TestCase;

class GeminiResponseParserTest extends TestCase
{
    public function test_it_reads_usage_metadata()
    {
        $parsed = (new GeminiResponseParser())->parse([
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
            'usageMetadata' => [
                'promptTokenCount' => 11,
                'candidatesTokenCount' => 3,
                'thoughtsTokenCount' => 2,
                'totalTokenCount' => 16,
            ],
        ]);

        $this->assertSame('Hello', $parsed['text']);
        $this->assertSame(11, $parsed['usage']['prompt_token_count']);
        $this->assertSame(16, $parsed['usage']['total_token_count']);
    }
}
