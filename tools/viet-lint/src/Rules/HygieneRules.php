<?php

declare(strict_types=1);

namespace VietLint\Rules;

final class HygieneRules
{
    private const DEBUG_FUNCTIONS = ['dd', 'dump', 'var_dump', 'ray'];
    private const MAX_SERVICE_LINES = 800;

    /**
     * @param  array<string, mixed>  $analysis
     * @return list<array<string, mixed>>
     */
    public static function check(string $relPath, string $absPath, array $analysis): array
    {
        $violations = [];
        $lines = $analysis['lines'];

        // ── RULE-HYG-004: Valid PHP syntax ──
        if (! $analysis['valid']) {
            return [[
                'ruleId' => 'RULE-HYG-004',
                'ruleCode' => 'php-syntax-valid',
                'group' => 'hygiene',
                'severity' => 'error',
                'file' => $relPath,
                'absolutePath' => $absPath,
                'line' => 1,
                'message' => 'Lỗi cú pháp PHP: '.((string) ($analysis['parse_error'] ?? 'Parse error')),
                'fix' => 'Sửa lỗi cú pháp và chạy php -l để kiểm tra lại.',
                'snippet' => '',
            ]];
        }

        $isAppOrRoutes = str_starts_with($relPath, 'app/') || str_starts_with($relPath, 'routes/');

        // ── RULE-HYG-001: No debug dumps in app/ and routes/ ──
        if ($isAppOrRoutes) {
            foreach ($analysis['calls'] as $call) {
                if ($call['qualifier'] === null && in_array(strtolower((string) $call['name']), self::DEBUG_FUNCTIONS, true)) {
                    $line = (int) $call['line'];
                    $violations[] = [
                        'ruleId' => 'RULE-HYG-001',
                        'ruleCode' => 'no-debug-dumps-in-app',
                        'group' => 'hygiene',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => "Để sót lệnh debug {$call['name']}() trong mã nguồn production.",
                        'fix' => 'Xóa lệnh debug hoặc thay bằng Log::debug() có kiểm soát.',
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }
        }

        // ── RULE-HYG-002: No env() outside config/ ──
        if ($isAppOrRoutes) {
            foreach ($analysis['calls'] as $call) {
                if ($call['qualifier'] === null && strtolower((string) $call['name']) === 'env') {
                    $line = (int) $call['line'];
                    $violations[] = [
                        'ruleId' => 'RULE-HYG-002',
                        'ruleCode' => 'no-env-outside-config',
                        'group' => 'hygiene',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => 'Gọi env() ngoài thư mục config/ sẽ trả null khi production bật config:cache.',
                        'fix' => 'Khai báo khóa trong config/*.php rồi đọc bằng config(\'...\').',
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }
        }

        // ── RULE-HYG-003: No raw API secrets committed in code ──
        if (
            str_starts_with($relPath, 'app/')
            || str_starts_with($relPath, 'config/')
            || str_starts_with($relPath, 'routes/')
        ) {
            foreach ($analysis['strings'] as $str) {
                $val = (string) $str['value'];
                if (
                    preg_match('/^sk-(?:proj-|live-)?[A-Za-z0-9_\-]{20,}$/', $val) === 1
                    || preg_match('/^gsk_[A-Za-z0-9_\-]{20,}$/', $val) === 1
                    || preg_match('/^Bearer\s+[A-Za-z0-9_\-\.]{28,}$/', $val) === 1
                ) {
                    $line = (int) $str['line'];
                    $violations[] = [
                        'ruleId' => 'RULE-HYG-003',
                        'ruleCode' => 'no-raw-secrets-in-code',
                        'group' => 'hygiene',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => 'Phát hiện API key / Bearer token thật hardcode trong mã nguồn!',
                        'fix' => 'Xóa khóa khỏi code ngay, chuyển vào .env và xoay khóa (rotate key) nếu đã lộ.',
                        'snippet' => '[REDACTED SECRET AT LINE '.$line.']',
                    ];
                }
            }
        }

        // ── RULE-SIZE-001: Large PHP file warning (> 800 lines in app/) ──
        $lineCount = (int) $analysis['line_count'];
        if (str_starts_with($relPath, 'app/') && $lineCount > self::MAX_SERVICE_LINES) {
            $violations[] = [
                'ruleId' => 'RULE-SIZE-001',
                'ruleCode' => 'max-service-file-lines',
                'group' => 'metrics',
                'severity' => 'warn',
                'file' => $relPath,
                'absolutePath' => $absPath,
                'line' => 1,
                'message' => "Tệp {$relPath} dài {$lineCount} dòng (vượt ngưỡng khuyến nghị ".self::MAX_SERVICE_LINES." dòng).",
                'fix' => 'Cân nhắc tách trách nhiệm hoặc ghi nhận ngoại lệ có lý do trong .vietlintrc.json.',
                'snippet' => "Total lines: {$lineCount}",
            ];
        }

        return $violations;
    }
}
