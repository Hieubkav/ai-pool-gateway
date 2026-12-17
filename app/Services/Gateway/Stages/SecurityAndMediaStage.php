<?php

namespace App\Services\Gateway\Stages;

use App\Services\Gateway\GatewayContext;
use App\Services\Gateway\GatewayLogger;
use App\Services\Satek\SatekChatGuardService;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * F1 — Unified 4-in-1 0ms Guard Stage (applies to ALL traffic: Satek CRM + CDN Widgets + OpenAI API):
 *  1. Security Guardrail (accented + accentless prompt injection, XML spoofing, exploit requests)
 *  2. Input Length & Garbage Repetition DoS Guard (> 1,500 chars / repeated spam)
 *  3. Session-Scoped Dual Fixed-Window Rate Limiter (6 req/10s & 20 req/60s) + Duplicate Burst Shield
 *  4. Media-Only Guard (image/file attachment with < 12 text chars; multi-part queries pass through!)
 */
class SecurityAndMediaStage
{
    public function __construct(
        private readonly SatekChatGuardService $satekGuard,
        private readonly GatewayLogger $logger,
    ) {}

    /**
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name: string}|null
     */
    public function handle(GatewayContext $context): ?array
    {
        $t0 = hrtime(true);

        // 1. Hard Security Attack / Prompt Injection Guardrail (0ms, 0 tokens)
        if (config('cloudflare.fast_path_injection_shield', true) && ! empty($context->satekCtx['is_hard_security_attack'])) {
            $context->addTrace('F1', 'Tầng 1', 'Chặn 0ms (Hack / Quá dài / Spam / Chỉ ảnh)', 'blocked', GatewayContext::elapsedMs($t0), 0, 0.0, '0ms PHP Guardrail', 'Phát hiện Prompt Injection / Exploit → chặn ngay 0 tok', [
                'shield' => 'shield:injection',
                'rule' => 'SecurityGuardrailPatterns (có dấu + không dấu)',
            ]);

            return $this->refuse(
                $context,
                reasonType: 'security',
                keyLabel: 'shield:injection',
                note: '[F1 SecurityShield blocked prompt injection / exploit attempt (0 tokens)]',
            );
        }

        // 2. Prompt Length / Garbage Repetition DoS Guard (0ms, 0 tokens)
        if (! empty($context->satekCtx['is_too_long'])) {
            $maxChars = (int) config('cloudflare.max_user_message_chars', 1500);
            $len = mb_strlen((string) ($context->satekCtx['latest_user_message'] ?? ''), 'UTF-8');
            $isGarbage = ! empty($context->satekCtx['is_garbage_spam']);

            if ($isGarbage) {
                $context->addTrace('F1', 'Tầng 1', 'Chặn 0ms (Hack / Quá dài / Spam / Chỉ ảnh)', 'blocked', GatewayContext::elapsedMs($t0), 0, 0.0, '0ms Spam Guard', 'Phát hiện spam lặp ký tự/từ liên tục → mời khách nhắn rõ lại 0 tok', [
                    'shield' => 'shield:garbage_spam',
                    'chars' => $len,
                ]);

                return $this->refuse(
                    $context,
                    reasonType: 'garbage_spam',
                    keyLabel: 'shield:garbage_spam',
                    note: '[F1 SpamShield blocked repeated-character/word garbage spam (0 tokens)]',
                );
            }

            $context->addTrace('F1', 'Tầng 1', 'Chặn 0ms (Hack / Quá dài / Spam / Chỉ ảnh)', 'blocked', GatewayContext::elapsedMs($t0), 0, 0.0, '0ms Length Guard', "Tin nhắn dài {$len} ký tự (vượt giới hạn {$maxChars}) → từ chối lịch sự 0 tok", [
                'shield' => 'shield:too_long',
                'chars' => $len,
                'limit' => $maxChars,
            ]);

            return $this->refuse(
                $context,
                reasonType: 'too_long',
                keyLabel: 'shield:too_long',
                note: '[F1 LengthShield blocked oversized message (> max_user_message_chars, 0 tokens)]',
            );
        }

        // 3. Session-Scoped Dual Fixed-Window Rate Limiter (6/10s & 20/60s)
        // Strictly scoped to end-user sessionKey (widget:{id}:chat:{chatId} or explicit API user/X-Session-Id)
        // so server-to-server CRM callers sharing one IP are NEVER falsely throttled.
        if ($this->isSessionRateLimited($context)) {
            $context->addTrace('F1', 'Tầng 1', 'Chặn 0ms (Hack / Quá dài / Spam / Chỉ ảnh)', 'blocked', GatewayContext::elapsedMs($t0), 0, 0.0, 'RateLimiter 6/10s', 'Vượt hạn mức tốc độ gửi tin theo phiên → chặn 0 tok', [
                'shield' => 'shield:rate_limit',
                'session' => $context->sessionKey,
            ]);

            return $this->refuse(
                $context,
                reasonType: 'rate_limited',
                keyLabel: 'shield:rate_limit',
                note: '[F1 RateLimitShield blocked burst > 6/10s or > 20/60s for session (0 tokens)]',
            );
        }

        // 4. Text-Only Media Guard (ONLY when message is media-only; multi-part text + image passes through!)
        if (config('cloudflare.text_only_media_guard', true) && ! empty($context->satekCtx['is_media_only'])) {
            $context->addTrace('F1', 'Tầng 1', 'Chặn 0ms (Hack / Quá dài / Spam / Chỉ ảnh)', 'blocked', GatewayContext::elapsedMs($t0), 0, 0.0, '0ms Media Guard', 'Tin nhắn chỉ đính kèm ảnh/tệp (< 12 ký tự) → hướng dẫn gửi chữ 0 tok', [
                'shield' => 'shield:media',
            ]);

            return $this->refuse(
                $context,
                reasonType: 'media',
                keyLabel: 'shield:media',
                note: '[F1 MediaShield redirected media-only upload on text-only channel (0 tokens)]',
            );
        }

        $context->addTrace('F1', 'Tầng 1', 'Chặn 0ms (Hack / Quá dài / Spam / Chỉ ảnh)', 'passed', GatewayContext::elapsedMs($t0), 0, 0.0, '0ms PHP', 'Sạch (Không hack · <= 1.5K ký tự · Không spam · Có chữ)', [
            'chars' => mb_strlen((string) ($context->satekCtx['latest_user_message'] ?? ''), 'UTF-8'),
            'has_media' => ! empty($context->satekCtx['has_media']),
        ]);

        return null;
    }

    private function isSessionRateLimited(GatewayContext $context): bool
    {
        if (! config('cloudflare.rate_limit_enabled', true)) {
            return false;
        }

        $sessionKey = trim((string) ($context->sessionKey ?? ''));
        if ($sessionKey === '') {
            return false;
        }

        $limit10s = max(1, (int) config('cloudflare.rate_limit_10s', 6));
        $limit60s = max($limit10s, (int) config('cloudflare.rate_limit_60s', 20));
        $hash = hash('sha256', $sessionKey);
        $shortKey = 'gw_rl_10s:'.$hash;
        $longKey = 'gw_rl_60s:'.$hash;

        try {
            if (RateLimiter::tooManyAttempts($shortKey, $limit10s) || RateLimiter::tooManyAttempts($longKey, $limit60s)) {
                return true;
            }

            RateLimiter::hit($shortKey, 10);
            RateLimiter::hit($longKey, 60);
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    /**
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name: string}
     */
    private function refuse(GatewayContext $context, string $reasonType, string $keyLabel, string $note): array
    {
        $startedAt = hrtime(true);
        $body = $this->satekGuard->buildFastPathRefusalBody($context->satekCtx, $context->payload, $reasonType);
        $content = is_string($body['choices'][0]['message']['content'] ?? null)
            ? $body['choices'][0]['message']['content']
            : null;
        $durationMs = max(1, GatewayContext::elapsedMs($startedAt));

        $this->logger->record(
            context: $context,
            keyLabel: $keyLabel,
            model: $context->resolvedModel,
            statusCode: 200,
            usage: is_array($body['usage'] ?? null) ? $body['usage'] : null,
            durationMs: $durationMs,
            errorMessage: null,
            responseText: $content,
            reasoningText: $note,
        );

        return [
            'ok' => true,
            'status' => 200,
            'data' => $body,
            'key_name' => $keyLabel,
        ];
    }
}
