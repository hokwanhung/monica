<?php

namespace App\Services\AiAssistant\Gemini;

class GeminiStreamReader
{
    private string $buffer = '';

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $parts = [];

    private ?string $role = 'model';

    /**
     * @var array<string, mixed>|null
     */
    private ?array $usageMetadata = null;

    /**
     * @var callable(string): void|null
     */
    private $onText;

    /**
     * @param  callable(string): void|null  $onText
     */
    public function __construct(?callable $onText = null)
    {
        $this->onText = $onText;
    }

    public function push(string $chunk): void
    {
        $this->buffer .= $chunk;

        while (($pos = strpos($this->buffer, "\n")) !== false) {
            $line = rtrim(substr($this->buffer, 0, $pos), "\r");
            $this->buffer = substr($this->buffer, $pos + 1);
            $this->consumeLine($line);
        }
    }

    public function finish(): void
    {
        if ($this->buffer !== '') {
            $this->consumeLine(rtrim($this->buffer, "\r"));
            $this->buffer = '';
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function response(): array
    {
        $response = [
            'candidates' => [
                [
                    'content' => [
                        'role' => $this->role ?: 'model',
                        'parts' => $this->parts,
                    ],
                ],
            ],
        ];

        if (is_array($this->usageMetadata)) {
            $response['usageMetadata'] = $this->usageMetadata;
        }

        return $response;
    }

    private function consumeLine(string $line): void
    {
        if ($line === '' || ! str_starts_with($line, 'data:')) {
            return;
        }

        $payload = trim(substr($line, 5));
        if ($payload === '' || $payload === '[DONE]') {
            return;
        }

        $json = json_decode($payload, true);
        if (! is_array($json)) {
            return;
        }

        $usage = $json['usageMetadata'] ?? null;
        if (is_array($usage)) {
            $this->usageMetadata = $usage;
        }

        $content = $json['candidates'][0]['content'] ?? null;
        if (! is_array($content)) {
            return;
        }

        if (isset($content['role']) && is_string($content['role']) && $content['role'] !== '') {
            $this->role = $content['role'];
        }

        $parts = $content['parts'] ?? [];
        if (! is_array($parts)) {
            return;
        }

        foreach ($parts as $part) {
            if (! is_array($part)) {
                continue;
            }

            $this->parts[] = $part;

            if ($this->onText && isset($part['text']) && is_string($part['text']) && empty($part['thought'])) {
                ($this->onText)($part['text']);
            }
        }
    }
}
