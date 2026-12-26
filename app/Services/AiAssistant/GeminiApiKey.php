<?php

namespace App\Services\AiAssistant;

use App\Models\Instance\Instance;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

class GeminiApiKey
{
    public function get(): ?string
    {
        $stored = $this->storedCiphertext();
        if (filled($stored)) {
            try {
                $plain = Crypt::decryptString($stored);
                if (filled($plain)) {
                    return $plain;
                }
            } catch (Throwable $exception) {
                // Fall through to the environment key if the stored value cannot be read.
            }
        }

        $fallback = config('services.gemini.api_key');

        return filled($fallback) ? (string) $fallback : null;
    }

    public function isConfigured(): bool
    {
        return filled($this->get());
    }

    public function hasStoredKey(): bool
    {
        return filled($this->storedCiphertext());
    }

    public function store(string $plain): void
    {
        $instance = $this->instance();
        $instance->gemini_api_key = Crypt::encryptString($plain);
        $instance->save();
    }

    public function clear(): void
    {
        $instance = $this->instance();
        $instance->gemini_api_key = null;
        $instance->save();
    }

    private function storedCiphertext(): ?string
    {
        $instance = Instance::query()->first();
        if (! $instance) {
            return null;
        }

        $value = $instance->gemini_api_key ?? null;

        return filled($value) ? (string) $value : null;
    }

    private function instance(): Instance
    {
        $instance = Instance::query()->first();
        if ($instance) {
            return $instance;
        }

        $instance = new Instance;
        $instance->current_version = (string) config('monica.app_version');
        $instance->uuid = (string) Str::uuid();
        $instance->save();

        return $instance;
    }
}
