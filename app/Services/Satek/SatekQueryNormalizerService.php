<?php

namespace App\Services\Satek;

use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Cloudflare\CloudflareAiClient;
use App\Services\Cloudflare\PoolKey;
use App\Services\Nlp\VietnameseTextHelper;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * KISS Full-Sentence Vietnamese Query Normalizer powered by System-1 LLM (lightweight model):
 * - Zero static teencode/loanword dictionaries.
 * - Converts accentless Vietnamese, Telex glitches, typos, and teencode into clean standard accented Vietnamese
 *   based on FULL-SENTENCE context ("shop cos ban nhung mon gif" -> "Shop có bán những món gì?",
 *   while "gui anh gif duoc ko" -> "Gửi ảnh GIF được không?").
 * - Cached 10m per (role, catalog, query); strictly safety-gated & fail-open.
 */
class SatekQueryNormalizerService
{
    private const CACHE_TTL_SECONDS = 600;

    public function __construct(
        private readonly VietnameseTextHelper $text,
        private readonly CfKeyPoolService $pool,
        private readonly CloudflareAiClient $client,
    ) {}

    /**
     * Inspect the latest user message and run a lightweight System-1 LLM spell/Telex normalization ONLY when needed.
     *
     * @param  array<string, mixed>  $ctx
     * @return array{
     *     suspected_typo: bool,
     *     repaired: bool,
     *     normalized: string,
     *     key_name: ?string,
     *     from_cache: bool
     * }
     */
    public function normalizeIfNeeded(array $ctx): array
    {
        $startedAt = hrtime(true);
        $raw = trim((string) ($ctx['latest_user_message'] ?? ''));
        $noop = [
            'suspected_typo' => false,
            'repaired' => false,
            'normalized' => $raw,
            'key_name' => null,
            'from_cache' => false,
            'tokens' => 0,
            'duration_ms' => 0,
        ];

        if ($raw === ''
            || ($ctx['language'] ?? 'vi') === 'en'
            || ! empty($ctx['is_prompt_injection'])
            || ! empty($ctx['is_hard_security_attack'])
            || ((! empty($ctx['extracted_phone']) || ! empty($ctx['extracted_name'])) && mb_strlen($raw, 'UTF-8') < 42)) {
            return $noop;
        }

        $kbVocab = $this->text->tokenize((string) ($ctx['parsed']['system_prompt'] ?? ''), false);
        if (! $this->text->hasSuspectedVietnameseTypo($raw, $kbVocab)) {
            return $noop;
        }

        if (! config('cloudflare.query_normalizer_enabled', true)) {
            return [
                'suspected_typo' => true,
                'repaired' => false,
                'normalized' => $raw,
                'key_name' => null,
                'from_cache' => false,
            ];
        }

        $roleHint = trim((string) ($ctx['parsed']['role'] ?? ''));
        $catalogHint = $this->extractCompactCatalogHint($ctx);
        $cacheKey = 'satek_query_norm:v4:'.hash('sha256', mb_strtolower($roleHint.'||'.$catalogHint.'||'.$raw, 'UTF-8'));
        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && is_string($cached['normalized'] ?? null)) {
                $norm = trim($cached['normalized']);

                return [
                    'suspected_typo' => true,
                    'repaired' => $norm !== '' && mb_strtolower($norm, 'UTF-8') !== mb_strtolower($raw, 'UTF-8'),
                    'normalized' => $norm !== '' ? $norm : $raw,
                    'key_name' => 'cache:norm',
                    'from_cache' => true,
                    'tokens' => 0,
                    'duration_ms' => (int) max(0, round((hrtime(true) - $startedAt) / 1_000_000)),
                ];
            }
        } catch (Throwable) {
            // Non-fatal cache failure
        }

        $isProdLuna = $this->pool->isProdLunaMode();
        $targetModel = $isProdLuna
            ? (string) config('cloudflare.luna_default_model', 'gpt-6-luna')
            : (string) config('cloudflare.system1_model', '@cf/openai/gpt-oss-20b');
        $contextParts = [];
        if ($roleHint !== '') {
            $contextParts[] = "Vai trò CSKH: {$roleHint}";
        }
        if ($catalogHint !== '') {
            $contextParts[] = "Danh mục chủ đề KB: {$catalogHint}";
        }
        $roleContext = $contextParts !== [] ? ' '.implode('. ', $contextParts).'.' : '';
        $normPayload = [
            'model' => $targetModel,
            'temperature' => 0,
            'max_tokens' => 320,
            'reasoning_effort' => $isProdLuna
                ? (string) config('cloudflare.luna_fast_reasoning_effort', 'none')
                : 'low',
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'Bạn là bộ chuẩn hóa câu hỏi khách hàng sang tiếng Việt có dấu chuẩn mực.'.$roleContext.' Hãy phân tích NGHĨA NGUYÊN CÂU để chuyển toàn bộ câu sang tiếng Việt có dấu tự nhiên, đúng chính tả (sửa hết lỗi thiếu dấu, lỗi gõ Telex s/f/r/x/j/w/aa/ee/oo/dd, gõ nhầm phím và viết tắt/teencode như ko/k/bnhiu/dc/ntn). QUY TẮC QUAN TRỌNG: Trong câu tiếng Việt không dấu hoặc dính Telex, các từ ngắn trùng mặt chữ tiếng Anh như `gif`/`gfi` (= `gì`), `cos` (= `có`), `nos` (= `nó`), `laf` (= `là`), `banj` (= `bạn`) PHẢI sửa theo nghĩa tiếng Việt của cả câu (VD: "shop cos ban nhung mon gif" -> "Shop có bán những món gì?"); CHỈ giữ từ tiếng Anh khi nghĩa cả câu thật sự nói về khái niệm đó (VD: "gui anh gif duoc ko" -> "Gửi ảnh GIF được không?") hoặc tên sản phẩm/mã gói/tên riêng/số/URL. CHỈ xuất duy nhất 1 dòng câu đã chuẩn hóa, tuyệt đối không giải thích hay thêm ngoặc kép.',
                ],
                [
                    'role' => 'user',
                    'content' => $raw,
                ],
            ],
        ];

        $candidates = $this->pool->pickCandidates(4, $normPayload, $targetModel);
        if ($candidates->isEmpty()) {
            return [
                'suspected_typo' => true,
                'repaired' => false,
                'normalized' => $raw,
                'key_name' => null,
                'from_cache' => false,
            ];
        }

        // In Prod mode pick Luna; otherwise prefer fast Groq (~250ms) ahead of Cloudflare for ultra-low latency
        $key = $isProdLuna
            ? $candidates->first()
            : $candidates
                ->sortByDesc(static fn (PoolKey $k): int => $k->isGroq() ? 1 : 0)
                ->first();

        if (! $key instanceof PoolKey) {
            return [
                'suspected_typo' => true,
                'repaired' => false,
                'normalized' => $raw,
                'key_name' => null,
                'from_cache' => false,
            ];
        }

        $normTimeout = max(2, (int) config('cloudflare.query_normalizer_timeout', 5));

        try {
            $res = $this->client->chatCompletions($key, $normPayload, $normTimeout);
            if (! $res->successful()) {
                return [
                    'suspected_typo' => true,
                    'repaired' => false,
                    'normalized' => $raw,
                    'key_name' => $key->name,
                    'model' => $targetModel,
                    'is_luna' => $key->isLuna(),
                    'from_cache' => false,
                ];
            }

            $body = $res->json();
            $usage = is_array($body['usage'] ?? null) ? $body['usage'] : null;
            $usedTokens = (int) ($usage['total_tokens'] ?? 0);
            $elapsedMs = (int) max(1, round((hrtime(true) - $startedAt) / 1_000_000));
            $keyModel = $this->client->resolveModelForKey($key, $targetModel);
            $this->pool->recordProviderUsage($key, $res, $usage, $keyModel);

            $candidateText = is_string($body['choices'][0]['message']['content'] ?? null)
                ? trim((string) $body['choices'][0]['message']['content'])
                : '';
            $candidateText = trim($candidateText, " \t\n\r\0\x0B\"'`");

            if (! $this->isSafeNormalization($raw, $candidateText)) {
                return [
                    'suspected_typo' => true,
                    'repaired' => false,
                    'normalized' => $raw,
                    'key_name' => $key->name,
                    'model' => $keyModel,
                    'is_luna' => $key->isLuna(),
                    'from_cache' => false,
                    'tokens' => $usedTokens,
                    'duration_ms' => $elapsedMs,
                ];
            }

            $repaired = mb_strtolower($candidateText, 'UTF-8') !== mb_strtolower($raw, 'UTF-8');

            try {
                Cache::put($cacheKey, ['normalized' => $candidateText], self::CACHE_TTL_SECONDS);
            } catch (Throwable) {
                // Non-fatal
            }

            return [
                'suspected_typo' => true,
                'repaired' => $repaired,
                'normalized' => $candidateText,
                'key_name' => $key->name,
                'model' => $keyModel,
                'is_luna' => $key->isLuna(),
                'from_cache' => false,
                'tokens' => $usedTokens,
                'duration_ms' => $elapsedMs,
            ];
        } catch (Throwable) {
            return [
                'suspected_typo' => true,
                'repaired' => false,
                'normalized' => $raw,
                'key_name' => $key->name,
                'model' => $targetModel,
                'is_luna' => $key->isLuna(),
                'from_cache' => false,
            ];
        }
    }

    /**
     * Extract a compact (<= 160 chars) list of unique KB section titles so System-1 normalizer
     * understands the active tenant's exact industry vocabulary without sending the full KB.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function extractCompactCatalogHint(array $ctx): string
    {
        $chunks = is_array($ctx['parsed']['knowledge_chunks'] ?? null) ? $ctx['parsed']['knowledge_chunks'] : [];
        if ($chunks === []) {
            return '';
        }

        $titles = [];
        foreach ($chunks as $chunk) {
            $title = trim((string) ($chunk['title'] ?? ''));
            if ($title === '' || preg_match('/^file-\d+/i', $title) === 1) {
                continue;
            }
            $clean = trim((string) preg_replace('/^\d+[.)]\s*/u', '', $title));
            if ($clean !== '' && ! in_array($clean, $titles, true)) {
                $titles[] = $clean;
            }
            if (count($titles) >= 8) {
                break;
            }
        }

        return $titles !== [] ? mb_substr(implode(', ', $titles), 0, 160, 'UTF-8') : '';
    }

    /**
     * Guard against LLM hallucinating answers, explanations, extra numbers, or new URLs during normalization.
     */
    private function isSafeNormalization(string $raw, string $candidate): bool
    {
        if ($candidate === '' || str_contains($candidate, "\n")) {
            return false;
        }

        $rawLen = mb_strlen($raw, 'UTF-8');
        $candLen = mb_strlen($candidate, 'UTF-8');
        if ($candLen < max(2, (int) floor($rawLen * 0.45)) || $candLen > max($rawLen + 36, (int) ceil($rawLen * 2.3))) {
            return false;
        }

        // Reject if model tried to answer the question or output meta explanation
        if (preg_match('/^(?:câu\s+đã\s+sửa|chuẩn\s+hóa|xin\s+lỗi|dạ,?\s|chào\s)/ui', $candidate) === 1
            && preg_match('/^(?:xin\s+lỗi|dạ,?\s|chào\s)/ui', $raw) !== 1) {
            return false;
        }

        // Reject if normalization invented numbers or URLs not present in original message
        preg_match_all('/\d+/', $raw, $rawDigits);
        preg_match_all('/\d+/', $candidate, $candDigits);
        if (array_diff($candDigits[0] ?? [], $rawDigits[0] ?? []) !== []) {
            return false;
        }

        if (preg_match('/https?:\/\//i', $candidate) === 1 && preg_match('/https?:\/\//i', $raw) !== 1) {
            return false;
        }

        return true;
    }
}
