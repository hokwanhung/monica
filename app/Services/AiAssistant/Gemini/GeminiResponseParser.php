<?php

namespace App\Services\AiAssistant\Gemini;

class GeminiResponseParser
{
    /**
     * @param  array<string, mixed>  $response
     * @return array{text: string, functionCalls: array<int, array{name: string, args: array<string, mixed>, id: string|null}>, modelContent: array<string, mixed>|null}
     */
    public function parse(array $response): array
    {
        $candidate = $response['candidates'][0] ?? null;
        $content = is_array($candidate) ? ($candidate['content'] ?? null) : null;
        $parts = is_array($content) ? ($content['parts'] ?? []) : [];

        $text = '';
        $functionCalls = [];

        if (is_array($parts)) {
            foreach ($parts as $part) {
                if (! is_array($part)) {
                    continue;
                }

                if (isset($part['text']) && is_string($part['text']) && empty($part['thought'])) {
                    $text .= $part['text'];
                }

                $functionCall = $part['functionCall'] ?? null;
                if (is_array($functionCall) && isset($functionCall['name']) && is_string($functionCall['name'])) {
                    $args = $functionCall['args'] ?? [];
                    $functionCalls[] = [
                        'name' => $functionCall['name'],
                        'args' => is_array($args) ? $args : [],
                        'id' => isset($functionCall['id']) && is_string($functionCall['id']) ? $functionCall['id'] : null,
                    ];
                }
            }
        }

        return [
            'text' => trim($text),
            'functionCalls' => $functionCalls,
            'modelContent' => is_array($content) ? $content : null,
        ];
    }
}
