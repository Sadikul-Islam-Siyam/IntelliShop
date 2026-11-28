<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * GeminiClient
 *
 * Lightweight HTTP client for Google's Gemini v1 Interactions API
 * (`POST /v1/interactions`) using current Gemini 4 models (`gemini-4-hydrogen`).
 * Supports structured JSON output via `response_format` and gracefully returns
 * null when unconfigured, offline, or rate-limited so callers can fall back cleanly.
 */
class GeminiClient
{
    public function isConfigured(): bool
    {
        $key = (string) config('services.gemini.api_key', '');
        return trim($key) !== '';
    }

    public function model(): string
    {
        return (string) config('services.gemini.model', 'gemini-4-hydrogen');
    }

    /**
     * Request a structured JSON object conforming to the provided JSON Schema.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    public function generateJson(
        string $systemInstruction,
        string $input,
        array $schema,
        float $temperature = 0.1,
        int $maxOutputTokens = 512
    ): ?array {
        $text = $this->createInteraction(
            systemInstruction: $systemInstruction,
            input: $input,
            responseFormat: [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => $schema,
            ],
            temperature: $temperature,
            maxOutputTokens: $maxOutputTokens
        );

        if ($text === null || trim($text) === '') {
            return null;
        }

        $cleaned = trim($text);
        if (str_starts_with($cleaned, '```')) {
            $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/s', '', $cleaned) ?? $cleaned;
        }

        $decoded = json_decode(trim($cleaned), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Request a plain-text response from the Gemini v1 Interactions API.
     */
    public function generateText(
        string $systemInstruction,
        string $input,
        float $temperature = 0.3,
        int $maxOutputTokens = 300
    ): ?string {
        return $this->createInteraction(
            systemInstruction: $systemInstruction,
            input: $input,
            responseFormat: null,
            temperature: $temperature,
            maxOutputTokens: $maxOutputTokens
        );
    }

    /**
     * Execute POST /v1/interactions and extract the trailing model text output.
     *
     * @param  array<string, mixed>|null  $responseFormat
     */
    protected function createInteraction(
        string $systemInstruction,
        string $input,
        ?array $responseFormat,
        float $temperature,
        int $maxOutputTokens
    ): ?string {
        if (!$this->isConfigured()) {
            return null;
        }

        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1'), '/');
        $timeout = max(2, (int) config('services.gemini.timeout', 10));
        $models = array_values(array_unique(array_filter([
            $this->model(),
            (string) config('services.gemini.fallback_model', 'gemini-3.5-flash-lite'),
        ])));

        foreach ($models as $idx => $modelName) {
            $payload = [
                'model' => $modelName,
                'system_instruction' => $systemInstruction,
                'input' => $input,
                'store' => false,
                'generation_config' => [
                    'temperature' => $temperature,
                    'max_output_tokens' => $maxOutputTokens,
                ],
            ];

            if ($responseFormat !== null) {
                $payload['response_format'] = $responseFormat;
            }

            try {
                $response = Http::withHeaders([
                    'x-goog-api-key' => (string) config('services.gemini.api_key'),
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])
                    ->timeout($timeout)
                    ->post("{$baseUrl}/interactions", $payload);

                if ($response->successful()) {
                    return $this->extractOutputText($response->json());
                }

                Log::warning('Gemini Interactions API returned non-2xx status.', [
                    'model' => $modelName,
                    'status' => $response->status(),
                    'body' => substr($response->body(), 0, 300),
                ]);

                // Only retry on fallback model if the primary model had transient 503/429 overload
                if (!in_array($response->status(), [429, 500, 502, 503, 504], true) || $idx === count($models) - 1) {
                    return null;
                }
            } catch (\Throwable $e) {
                Log::warning("Gemini Interactions API call failed ({$modelName}): " . $e->getMessage());
                return null;
            }
        }

        return null;
    }

    /**
     * Extract text output from a Gemini v1 Interaction response payload.
     *
     * @param  mixed  $data
     */
    protected function extractOutputText(mixed $data): ?string
    {
        if (!is_array($data)) {
            return null;
        }

        if (isset($data['output_text']) && is_string($data['output_text']) && trim($data['output_text']) !== '') {
            return trim($data['output_text']);
        }

        // Standard v1 Interactions API `steps` array
        if (isset($data['steps']) && is_array($data['steps'])) {
            $chunks = [];
            foreach (array_reverse($data['steps']) as $step) {
                if (!is_array($step)) {
                    continue;
                }
                $type = (string) ($step['type'] ?? '');
                if ($type !== '' && $type !== 'model_output' && $type !== 'text') {
                    if (!empty($chunks)) {
                        break;
                    }
                    continue;
                }
                if (isset($step['text']) && is_string($step['text'])) {
                    array_unshift($chunks, $step['text']);
                } elseif (isset($step['content']) && is_array($step['content'])) {
                    $stepText = [];
                    foreach ($step['content'] as $part) {
                        if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                            $stepText[] = $part['text'];
                        }
                    }
                    if (!empty($stepText)) {
                        array_unshift($chunks, implode('', $stepText));
                    }
                }
            }
            $joined = trim(implode("\n", $chunks));
            if ($joined !== '') {
                return $joined;
            }
        }

        // Compatibility fallback if `outputs` array is returned
        if (isset($data['outputs']) && is_array($data['outputs'])) {
            $chunks = [];
            foreach ($data['outputs'] as $out) {
                if (is_array($out) && isset($out['text']) && is_string($out['text'])) {
                    $chunks[] = $out['text'];
                }
            }
            $joined = trim(implode("\n", $chunks));
            if ($joined !== '') {
                return $joined;
            }
        }

        return null;
    }
}
