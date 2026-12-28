<?php

namespace Tests\Unit\Services\AiAssistant;

use App\Services\AiAssistant\Gemini\GeminiStreamReader;
use PHPUnit\Framework\TestCase;

class GeminiStreamReaderTest extends TestCase
{
    public function test_it_joins_streamed_text_and_skips_thoughts()
    {
        $seen = [];
        $reader = new GeminiStreamReader(function (string $delta) use (&$seen) {
            $seen[] = $delta;
        });

        $reader->push("data: {\"candidates\":[{\"content\":{\"role\":\"model\",\"parts\":[{\"text\":\"secret\",\"thought\":true}]}}]}\n\n");
        $reader->push("data: {\"candidates\":[{\"content\":{\"parts\":[{\"text\":\"Hello\"}]}}]}\n");
        $reader->push("\ndata: {\"candidates\":[{\"content\":{\"parts\":[{\"text\":\" there\"}]}}]}\n\n");
        $reader->finish();

        $this->assertSame(['Hello', ' there'], $seen);
        $this->assertSame('Hello', $reader->response()['candidates'][0]['content']['parts'][1]['text']);
        $this->assertSame(' there', $reader->response()['candidates'][0]['content']['parts'][2]['text']);
    }
}
