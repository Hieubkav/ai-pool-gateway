<?php

namespace App\Services\LocalAi;

use App\Models\CfRequestLog;
use App\Models\User;
use App\Models\WidgetClient;

class LocalGatewayService
{
    public function __construct(
        private readonly LocalAiSettingsService $settings,
        private readonly LocalRagEngine $rag,
        private readonly LocalLlamaEngine $llama,
    ) {}

    /**
     * Serve an OpenAI-compatible chat completion purely from in-house PHP RAG or local llama.cpp.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name: string}
     */
    public function chatCompletions(
        array $payload,
        ?User $user = null,
        ?string $tokenName = null,
        ?WidgetClient $widgetClient = null,
        ?string $forcedEngine = null,
    ): array {
        $startedAt = hrtime(true);
        $messages = is_array($payload['messages'] ?? null) ? $payload['messages'] : [];
        $requestedModel = trim((string) ($payload['model'] ?? ''));
        $defaultKnowledge = $this->settings->defaultKnowledge();

        $engine = $this->resolveEngine($requestedModel, $forcedEngine);
        $ragResult = $this->rag->generate($messages, $defaultKnowledge);

        $usedEngine = LocalAiSettingsService::ENGINE_PHP_RAG;
        $replyText = $ragResult['reply'];
        $llamaFallbackNote = null;

        if ($engine === LocalAiSettingsService::ENGINE_LLAMA_CPP) {
            $llamaResult = $this->llama->generate($messages, $defaultKnowledge);
            if ($llamaResult['ok'] && trim($llamaResult['text']) !== '') {
                $usedEngine = LocalAiSettingsService::ENGINE_LLAMA_CPP;
                $replyText = $llamaResult['text'];
            } else {
                $llamaFallbackNote = $llamaResult['error'];
            }
        }

        $content = $this->formatResponseContent(
            replyText: $replyText,
            ragResult: $ragResult,
            responseFormat: is_array($payload['response_format'] ?? null) ? $payload['response_format'] : null,
        );

        $modelId = $requestedModel !== '' && strtolower($requestedModel) !== 'default'
            ? $requestedModel
            : (string) config('cloudflare.local_model_id', 'vitrasau-local');

        $promptTokens = $this->estimateTokens(json_encode($messages, JSON_UNESCAPED_UNICODE) ?: '');
        $completionTokens = $this->estimateTokens($content);
        $usage = [
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $promptTokens + $completionTokens,
        ];

        $keyLabel = 'local:'.$usedEngine;
        $durationMs = (int) max(1, round((hrtime(true) - $startedAt) / 1_000_000));
        $reasoningNote = $llamaFallbackNote !== null
            ? "llama_cpp fallback -> php_rag ({$llamaFallbackNote})"
            : "Local engine: {$usedEngine} · topic: {$ragResult['topic']}";

        CfRequestLog::recordGatewayCall(
            user: $user,
            widgetClient: $widgetClient,
            tokenName: $tokenName,
            cfKeyId: null,
            cfKeyLabel: $keyLabel,
            model: $modelId,
            statusCode: 200,
            usage: $usage,
            durationMs: $durationMs,
            errorMessage: null,
            requestMessages: $messages,
            responseText: $content,
            reasoningText: $reasoningNote,
        );

        return [
            'ok' => true,
            'status' => 200,
            'key_name' => $keyLabel,
            'data' => [
                'id' => 'chatcmpl-local-'.bin2hex(random_bytes(8)),
                'object' => 'chat.completion',
                'created' => time(),
                'model' => $modelId,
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
                'usage' => $usage,
            ],
        ];
    }

    private function resolveEngine(string $requestedModel, ?string $forcedEngine): string
    {
        if ($forcedEngine !== null && in_array($forcedEngine, LocalAiSettingsService::ENGINES, true)) {
            return $forcedEngine;
        }

        $lower = strtolower($requestedModel);
        if ($lower === 'local-php') {
            return LocalAiSettingsService::ENGINE_PHP_RAG;
        }
        if ($lower === 'local-llama') {
            return LocalAiSettingsService::ENGINE_LLAMA_CPP;
        }

        return $this->settings->activeEngine();
    }

    /**
     * Format output either as Markdown text or strict JSON conforming to Satek's json_schema.
     *
     * @param  array<string, mixed>  $ragResult
     * @param  array<string, mixed>|null  $responseFormat
     */
    private function formatResponseContent(string $replyText, array $ragResult, ?array $responseFormat): string
    {
        if (! is_array($responseFormat)) {
            return $replyText;
        }

        $type = strtolower((string) ($responseFormat['type'] ?? ''));
        if ($type !== 'json_schema' && $type !== 'json_object') {
            return $replyText;
        }

        $properties = $responseFormat['json_schema']['schema']['properties'] ?? null;
        if (is_array($properties) && $properties !== []) {
            $structured = [];
            foreach (array_keys($properties) as $key) {
                $structured[(string) $key] = match ((string) $key) {
                    'reply' => $replyText,
                    'name' => $ragResult['name'],
                    'phone' => $ragResult['phone'],
                    'summary' => $ragResult['summary'],
                    default => null,
                };
            }

            if (! array_key_exists('reply', $structured) && isset($properties['response'])) {
                $structured['response'] = $replyText;
            }

            return json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
        }

        return json_encode([
            'reply' => $replyText,
            'name' => $ragResult['name'],
            'phone' => $ragResult['phone'],
            'summary' => $ragResult['summary'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
    }

    private function estimateTokens(string $text): int
    {
        $len = mb_strlen($text, 'UTF-8');

        return $len > 0 ? (int) max(1, ceil($len / 3.5)) : 0;
    }
}
