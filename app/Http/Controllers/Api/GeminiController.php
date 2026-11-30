<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Cloudflare\CfGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class GeminiController extends Controller
{
    /**
     * Drop-in replacement for Google Gemini's `models/{model}:generateContent` API.
     */
    public function generateContent(Request $request, string $model, CfGatewayService $gateway): JsonResponse
    {
        $rawToken = trim((string) (
            $request->query('key')
            ?: $request->header('x-goog-api-key')
            ?: $request->bearerToken()
        ));

        if ($rawToken === '') {
            return $this->geminiError(401, 'Missing API key.', 'UNAUTHENTICATED');
        }

        $accessToken = PersonalAccessToken::findToken($rawToken);
        $tokenable = $accessToken?->tokenable;
        if (! $accessToken || ! $tokenable instanceof User) {
            return $this->geminiError(401, 'API key not valid.', 'UNAUTHENTICATED');
        }

        $messages = $this->translateContentsToMessages($request);
        if ($messages === []) {
            return $this->geminiError(400, 'contents must contain at least one message.', 'INVALID_ARGUMENT');
        }

        $targetModel = str_starts_with(strtolower($model), 'gemini') || strtolower($model) === 'default'
            ? config('cloudflare.default_model')
            : $model;

        $payload = [
            'model' => $targetModel,
            'messages' => $messages,
        ];

        $genConfig = $request->input('generationConfig');
        if (is_array($genConfig)) {
            if (is_numeric($genConfig['temperature'] ?? null)) {
                $payload['temperature'] = max(0.0, min(2.0, (float) $genConfig['temperature']));
            }
            if (is_numeric($genConfig['topP'] ?? null)) {
                $payload['top_p'] = max(0.0, min(1.0, (float) $genConfig['topP']));
            }
            if (is_numeric($genConfig['maxOutputTokens'] ?? null)) {
                $payload['max_tokens'] = max(1, (int) $genConfig['maxOutputTokens']);
            }
            if (is_array($genConfig['responseSchema'] ?? null)) {
                $payload['response_format'] = [
                    'type' => 'json_schema',
                    'json_schema' => [
                        'name' => 'gemini_response',
                        'strict' => true,
                        'schema' => $this->convertGeminiSchema($genConfig['responseSchema']),
                    ],
                ];
            } elseif (($genConfig['responseMimeType'] ?? null) === 'application/json') {
                $payload['response_format'] = ['type' => 'json_object'];
            }
        }

        $result = $gateway->chatCompletions(
            payload: $payload,
            user: $tokenable,
            tokenName: $accessToken->name,
        );

        if (! $result['ok']) {
            $errorMsg = (string) ($result['data']['error']['message'] ?? 'Upstream AI request failed.');
            $status = $result['status'] >= 400 ? $result['status'] : 502;
            $response = $this->geminiError($status, $errorMsg, $status === 429 ? 'RESOURCE_EXHAUSTED' : 'INTERNAL');
            if (! empty($result['key_name'])) {
                $response->header('X-CF-Pool-Key', $result['key_name']);
            }

            return $response;
        }

        $replyText = (string) ($result['data']['choices'][0]['message']['content'] ?? '');
        $usage = is_array($result['data']['usage'] ?? null) ? $result['data']['usage'] : [];

        $response = response()->json([
            'candidates' => [
                [
                    'content' => [
                        'role' => 'model',
                        'parts' => [
                            ['text' => $replyText],
                        ],
                    ],
                    'finishReason' => 'STOP',
                ],
            ],
            'usageMetadata' => [
                'promptTokenCount' => (int) ($usage['prompt_tokens'] ?? 0),
                'candidatesTokenCount' => (int) ($usage['completion_tokens'] ?? 0),
                'totalTokenCount' => (int) ($usage['total_tokens'] ?? 0),
            ],
            'modelVersion' => (string) ($result['data']['model'] ?? config('cloudflare.default_model')),
        ], 200);

        if (! empty($result['key_name'])) {
            $response->header('X-CF-Pool-Key', $result['key_name']);
        }

        return $response;
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    private function translateContentsToMessages(Request $request): array
    {
        $messages = [];

        $systemParts = $request->input('system_instruction.parts')
            ?? $request->input('systemInstruction.parts');
        $systemText = $this->extractPartsText($systemParts);
        if ($systemText !== '') {
            $messages[] = [
                'role' => 'system',
                'content' => $systemText,
            ];
        }

        $contents = $request->input('contents');
        if (! is_array($contents)) {
            return $messages;
        }

        foreach ($contents as $item) {
            if (! is_array($item)) {
                continue;
            }

            $text = $this->extractPartsText($item['parts'] ?? null);
            if ($text === '') {
                continue;
            }

            $role = strtolower((string) ($item['role'] ?? 'user')) === 'model' ? 'assistant' : 'user';
            $messages[] = [
                'role' => $role,
                'content' => $text,
            ];
        }

        return $messages;
    }

    private function extractPartsText(mixed $parts): string
    {
        if (! is_array($parts) || $parts === []) {
            return '';
        }

        // Satek GeminiService passes associative ['text' => '...'] on system_instruction and string messages
        if (array_key_exists('text', $parts) && is_string($parts['text'])) {
            return trim($parts['text']);
        }

        $chunks = [];
        foreach ($parts as $part) {
            if (! is_array($part)) {
                continue;
            }

            if (is_string($part['text'] ?? null) && trim($part['text']) !== '') {
                $chunks[] = trim($part['text']);
            } elseif (is_array($part['inlineData'] ?? null)) {
                $mime = (string) ($part['inlineData']['mimeType'] ?? 'file');
                $chunks[] = "[Khách hàng đính kèm tệp: {$mime}]";
            }
        }

        return implode("\n", $chunks);
    }

    /**
     * Convert Gemini uppercase responseSchema (with nullable) into OpenAI strict json_schema.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function convertGeminiSchema(array $schema): array
    {
        $rawType = strtolower((string) ($schema['type'] ?? 'string'));
        $nullable = (bool) ($schema['nullable'] ?? false);

        $converted = [];
        if ($nullable && $rawType !== 'null') {
            $converted['type'] = [$rawType, 'null'];
        } else {
            $converted['type'] = $rawType;
        }

        if (is_string($schema['description'] ?? null) && $schema['description'] !== '') {
            $converted['description'] = $schema['description'];
        }

        if (is_array($schema['enum'] ?? null)) {
            $converted['enum'] = $schema['enum'];
        }

        if ($rawType === 'object' && is_array($schema['properties'] ?? null)) {
            $props = [];
            foreach ($schema['properties'] as $propName => $propSchema) {
                if (is_array($propSchema)) {
                    $props[(string) $propName] = $this->convertGeminiSchema($propSchema);
                }
            }
            $converted['properties'] = $props;
            $converted['required'] = is_array($schema['required'] ?? null)
                ? array_values($schema['required'])
                : array_keys($props);
            $converted['additionalProperties'] = false;
        }

        if ($rawType === 'array' && is_array($schema['items'] ?? null)) {
            $converted['items'] = $this->convertGeminiSchema($schema['items']);
        }

        return $converted;
    }

    private function geminiError(int $code, string $message, string $status): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'status' => $status,
            ],
        ], $code);
    }
}
