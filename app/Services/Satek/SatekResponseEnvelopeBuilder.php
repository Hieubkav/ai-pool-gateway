<?php

namespace App\Services\Satek;

/**
 * Shared builder for OpenAI Chat Completion responses (and Satek 4-field structured JSON)
 * returned by zero-LLM fast paths: Shield refusals (F1), FastRouter (F2/F4), and FAQ Cache (F2/F4).
 */
class SatekResponseEnvelopeBuilder
{
    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function build(
        array $ctx,
        array $payload,
        string $reply,
        ?string $summary,
        string $idPrefix,
        ?string $name = null,
        ?string $phone = null,
        float $neurons = 0.0,
    ): array {
        $content = ! empty($ctx['expects_satek_json'])
            ? $this->encodeStructuredJson($reply, $summary, $name, $phone, $payload['response_format'] ?? null)
            : $reply;

        return [
            'id' => $idPrefix.'-'.bin2hex(random_bytes(4)),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => (string) ($payload['model'] ?? config('cloudflare.default_model', '@cf/openai/gpt-oss-120b')),
            'choices' => [
                [
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => $content,
                    ],
                    'finish_reason' => 'stop',
                ],
            ],
            'usage' => [
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total_tokens' => 0,
                'neurons' => round($neurons, 4),
            ],
        ];
    }

    public function encodeStructuredJson(
        string $reply,
        ?string $summary,
        ?string $name,
        ?string $phone,
        mixed $responseFormat,
    ): string {
        $properties = is_array($responseFormat)
            ? ($responseFormat['json_schema']['schema']['properties'] ?? null)
            : null;

        if (is_array($properties) && $properties !== []) {
            $structured = [];
            foreach (array_keys($properties) as $key) {
                $structured[(string) $key] = match ((string) $key) {
                    'reply' => $reply,
                    'name' => $name,
                    'phone' => $phone,
                    'summary' => $summary,
                    default => null,
                };
            }

            return json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
        }

        return json_encode([
            'name' => $name,
            'phone' => $phone,
            'summary' => $summary,
            'reply' => $reply,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
    }
}
