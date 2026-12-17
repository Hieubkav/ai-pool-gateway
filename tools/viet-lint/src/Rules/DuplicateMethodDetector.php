<?php

declare(strict_types=1);

namespace VietLint\Rules;

/**
 * AST/Token-normalized cross-layer duplicate method detector (RULE-DUP-001).
 *
 * Catches copy-pasted business logic between core F0-F8 pipeline services
 * (app/Services/Satek/*, app/Services/Gateway/*, app/Services/Nlp/*)
 * and Lab/Admin presentation layers (app/Services/Simulator/*, app/Http/Controllers/Admin/*),
 * even if the author renamed the method or local variables!
 */
final class DuplicateMethodDetector
{
    private const MIN_TOKENS = 24;
    private const SIMILARITY_THRESHOLD = 0.85;
    private const SHINGLE_SIZE = 5;

    /**
     * @param  array<string, array{absPath: string, analysis: array<string, mixed>}>  $coreIndex
     * @param  array<string, array{absPath: string, analysis: array<string, mixed>}>  $labIndex
     * @return list<array<string, mixed>>
     */
    public static function detectCrossLayerDuplicates(array $coreIndex, array $labIndex): array
    {
        if ($coreIndex === [] || $labIndex === []) {
            return [];
        }

        $coreMethods = [];
        foreach ($coreIndex as $relPath => $entry) {
            $analysis = $entry['analysis'];
            if (! ($analysis['valid'] ?? false)) {
                continue;
            }
            foreach ($analysis['methods'] as $method) {
                $tokens = $method['normalized_tokens'] ?? [];
                if (count($tokens) < self::MIN_TOKENS) {
                    continue;
                }
                if (in_array(strtolower((string) $method['name']), ['__construct', '__invoke'], true)) {
                    continue;
                }
                $coreMethods[] = [
                    'file' => $relPath,
                    'name' => (string) $method['name'],
                    'line' => (int) $method['start_line'],
                    'exact_hash' => hash('sha256', implode(' ', $tokens)),
                    'shingles' => self::shingles($tokens),
                    'token_count' => count($tokens),
                ];
            }
        }

        if ($coreMethods === []) {
            return [];
        }

        $violations = [];
        foreach ($labIndex as $labRelPath => $entry) {
            $analysis = $entry['analysis'];
            if (! ($analysis['valid'] ?? false)) {
                continue;
            }
            $lines = $analysis['lines'] ?? [];

            foreach ($analysis['methods'] as $method) {
                $tokens = $method['normalized_tokens'] ?? [];
                if (count($tokens) < self::MIN_TOKENS) {
                    continue;
                }
                if (in_array(strtolower((string) $method['name']), ['__construct', '__invoke'], true)) {
                    continue;
                }

                $labHash = hash('sha256', implode(' ', $tokens));
                $labShingles = self::shingles($tokens);
                $labCount = count($tokens);

                $bestMatch = null;
                $bestScore = 0.0;

                foreach ($coreMethods as $core) {
                    if ($core['exact_hash'] === $labHash) {
                        $bestMatch = $core;
                        $bestScore = 1.0;
                        break;
                    }

                    // Quick length ratio prune
                    $ratio = min($labCount, $core['token_count']) / max($labCount, $core['token_count']);
                    if ($ratio < 0.65) {
                        continue;
                    }

                    $sim = self::jaccard($labShingles, $core['shingles']);
                    if ($sim >= self::SIMILARITY_THRESHOLD && $sim > $bestScore) {
                        $bestScore = $sim;
                        $bestMatch = $core;
                    }
                }

                if ($bestMatch !== null) {
                    $pct = (int) round($bestScore * 100);
                    $line = (int) $method['start_line'];
                    $violations[] = [
                        'ruleId' => 'RULE-DUP-001',
                        'ruleCode' => 'no-cross-layer-method-duplication',
                        'group' => 'dup',
                        'severity' => 'error',
                        'file' => $labRelPath,
                        'absolutePath' => $entry['absPath'],
                        'line' => $line,
                        'message' => "Hàm \"{$method['name']}()\" trùng cấu trúc {$pct}% với lõi SSOT {$bestMatch['file']}:{$bestMatch['line']} ({$bestMatch['name']}()).",
                        'fix' => "Chuyển {$bestMatch['name']}() thành public ở {$bestMatch['file']} và inject gọi lại thay vì copy-paste.",
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }
        }

        return $violations;
    }

    /**
     * @param  list<string>  $tokens
     * @return array<string, true>
     */
    private static function shingles(array $tokens): array
    {
        $set = [];
        $n = count($tokens);
        $k = self::SHINGLE_SIZE;
        if ($n < $k) {
            $set[implode(' ', $tokens)] = true;

            return $set;
        }
        for ($i = 0; $i <= $n - $k; $i++) {
            $gram = implode(' ', array_slice($tokens, $i, $k));
            $set[$gram] = true;
        }

        return $set;
    }

    /**
     * @param  array<string, true>  $a
     * @param  array<string, true>  $b
     */
    private static function jaccard(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }
        $inter = count(array_intersect_key($a, $b));
        $union = count($a) + count($b) - $inter;

        return $union > 0 ? ($inter / $union) : 0.0;
    }
}
