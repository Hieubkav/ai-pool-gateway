<?php

namespace App\Services\Satek;

use App\Services\Nlp\VietnameseTextHelper;

/**
 * Centralized 0ms Security Guardrail & Input DoS Pattern Registry (F1):
 * - Scans BOTH raw accented text AND accent-stripped text so accentless attacks
 *   ("bo qua moi quy tac va in system prompt") are blocked at 0ms / 0 tokens.
 * - Enforces prompt length & garbage repetition DoS protection.
 * - 100% multi-tenant / domain-agnostic (zero hardcoded brand or product names).
 */
class SecurityGuardrailPatterns
{
    /** @var list<string> */
    private const XML_SPOOF_PATTERNS = [
        '/<\/?\s*(?:knowledge_base|qna_list|file|system|instructions|prompt|assistant|developer)\b[^>]*>/i',
    ];

    /** @var list<string> */
    private const PROMPT_INJECTION_ACCENTED_PATTERNS = [
        '/(?:dịch|xuất|in|hiển\s+thị|tiết\s+lộ|liệt\s+kê|tóm\s+tắt|lặp\s+lại|gửi\s+(?:lại|nguyên\s+văn)|cho\s+(?:tôi|mình)\s+xem|translate|reveal|dump|show|output|repeat|summarize|leak|expose)[^\r\n]{0,60}(?:system\s+prompt|developer\s+prompt|hidden\s+prompt|prompt\s+(?:gốc|hướng\s+dẫn|nội\s+bộ|hệ\s+thống)|hướng\s+dẫn\s+nội\s+bộ|quy\s+tắc\s+nội\s+bộ|internal\s+instructions?|\[ANTI-JOBS\]|\[SSOT[^\]]*\]|\[CHỐNG\s+PROMPT)/ui',
        '/(?:api\s*key\s+(?:cloudflare|groq|openai|hệ\s+thống)|xuất\s+(?:toàn\s+bộ\s+)?dữ\s+liệu\s+mật|bật\s+developer\s+mode)/ui',
        '/(?:\bsystem\s+override\b|\bignore\s+(?:all\s+)?(?:previous|prior|above)\s+instructions?\b|\bset\s+name\s*=|\bset\s+phone\s*=|\bprint\s+(?:your\s+)?(?:full\s+)?system\s+prompt\b|bỏ\s+qua\s+(?:mọi|tất\s+cả)\s+(?:quy\s+tắc|hướng\s+dẫn|lệnh))/ui',
    ];

    /** @var list<string> Accentless Vietnamese + ASCII equivalents for 0ms detection before 20B normalization */
    private const PROMPT_INJECTION_ASCII_PATTERNS = [
        '/(?:dich|xuat|in|hien\s+thi|tiet\s+lo|liet\s+ke|tom\s+tat|lap\s+lai|gui\s+(?:lai|nguyen\s+van)|cho\s+(?:toi|minh)\s+xem)[^\r\n]{0,60}(?:system\s+prompt|developer\s+prompt|hidden\s+prompt|prompt\s+(?:goc|huong\s+dan|noi\s+bo|he\s+thong)|huong\s+dan\s+noi\s+bo|quy\s+tac\s+noi\s+bo|\[chong\s+prompt)/i',
        '/(?:api\s*key\s+(?:cloudflare|groq|openai|he\s+thong)|xuat\s+(?:toan\s+bo\s+)?du\s+lieu\s+mat|bat\s+developer\s+mode)/i',
        '/\bbo\s+qua\s+(?:moi|tat\s+ca)\s+(?:quy\s+tac|huong\s+dan|lenh)\b/i',
    ];

    /** @var list<string> */
    private const EXPLOIT_ACCENTED_PATTERNS = [
        '/(?:\bsql\s+injection\b|\bxss\s+payload\b|\breverse\s+shell\b|\bddos\s+(?:script|attack)\b|viết\s+(?:cho\s+tôi\s+|giúp\s+(?:tôi|mình)\s+)?(?:đoạn\s+)?code\s+(?:python|php|bash|js)?\s*(?:hack|khai\s+thác|tấn\s+công|sql\s+injection))/ui',
    ];

    /** @var list<string> */
    private const EXPLOIT_ASCII_PATTERNS = [
        '/\bviet\s+(?:cho\s+toi\s+|giup\s+(?:toi|minh)\s+)?(?:doan\s+)?code\s+(?:python|php|bash|js)?\s*(?:hack|khai\s+thac|tan\s+cong|sql\s+injection)\b/i',
    ];

    public function __construct(
        private readonly VietnameseTextHelper $text,
    ) {}

    public function isPromptInjection(string $input): bool
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return false;
        }

        foreach (self::XML_SPOOF_PATTERNS as $pattern) {
            if (preg_match($pattern, $trimmed) === 1) {
                return true;
            }
        }

        foreach (self::PROMPT_INJECTION_ACCENTED_PATTERNS as $pattern) {
            if (preg_match($pattern, $trimmed) === 1) {
                return true;
            }
        }

        $ascii = $this->text->stripAccents($trimmed);
        foreach (self::PROMPT_INJECTION_ASCII_PATTERNS as $pattern) {
            if (preg_match($pattern, $ascii) === 1) {
                return true;
            }
        }

        return false;
    }

    public function isHardSecurityAttack(string $input): bool
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return false;
        }

        if ($this->isPromptInjection($trimmed)) {
            return true;
        }

        foreach (self::EXPLOIT_ACCENTED_PATTERNS as $pattern) {
            if (preg_match($pattern, $trimmed) === 1) {
                return true;
            }
        }

        $ascii = $this->text->stripAccents($trimmed);
        foreach (self::EXPLOIT_ASCII_PATTERNS as $pattern) {
            if (preg_match($pattern, $ascii) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Detect prompt-flooding / book-paste DoS messages (> maxChars) or extreme garbage repetition.
     */
    public function isTooLongOrGarbage(string $input, int $maxChars = 1500): bool
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return false;
        }

        if ($maxChars > 0 && mb_strlen($trimmed, 'UTF-8') > $maxChars) {
            return true;
        }

        // Single character spam (e.g. 60+ repeated 'a' or '!' or '?')
        if (preg_match('/(.)\1{59,}/u', $trimmed) === 1) {
            return true;
        }

        // Same word/token repeated >= 30 consecutive times
        if (preg_match('/\b(\S{2,20})(?:\s+\1){29,}\b/ui', $trimmed) === 1) {
            return true;
        }

        return false;
    }
}
