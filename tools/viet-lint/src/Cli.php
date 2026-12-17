<?php

declare(strict_types=1);

namespace VietLint;

final class Cli
{
    /**
     * @param  list<string>  $argv
     */
    public static function run(array $argv): int
    {
        $args = array_slice($argv, 1);
        $firstArg = $args[0] ?? 'check';

        if (in_array('--help', $args, true) || in_array('-h', $args, true) || $firstArg === 'help') {
            self::printHelp();

            return 0;
        }

        $isRulesCommand = in_array($firstArg, ['rules', 'rule:list', 'rules:list'], true)
            || in_array('--rules', $args, true)
            || in_array('-l', $args, true);

        if ($isRulesCommand) {
            $keyword = null;
            if (in_array($firstArg, ['rules', 'rule:list', 'rules:list'], true) && isset($args[1]) && ! str_starts_with($args[1], '-')) {
                $keyword = $args[1];
            }
            $format = self::getOptionValue($args, '--format') ?? 'text';

            return Reporter::renderRules($format, $keyword);
        }

        if ($firstArg === 'context') {
            self::printAgentContext();

            return 0;
        }

        $projectRoot = getcwd() ?: dirname(__DIR__, 3);
        $projectConfig = self::loadProjectConfig($projectRoot);

        $targetPath = self::getOptionValue($args, '--path') ?? self::getOptionValue($args, '-p') ?? '';
        if ($targetPath === '' && $firstArg !== 'check' && $firstArg !== 'dup' && ! str_starts_with($firstArg, '-')) {
            $targetPath = $firstArg;
        }

        $preset = self::getOptionValue($args, '--preset');
        if ($preset === null) {
            if (in_array('--ci', $args, true)) {
                $preset = 'ci';
            } elseif (in_array('--strict', $args, true)) {
                $preset = 'strict';
            } elseif (in_array('--migration', $args, true)) {
                $preset = 'migration';
            } else {
                $preset = (string) ($projectConfig['preset'] ?? 'ci');
            }
        }

        $group = self::getOptionValue($args, '--group');
        if ($firstArg === 'dup' && $group === null) {
            $group = 'dup';
        }

        $rule = self::getOptionValue($args, '--rule');
        $format = self::getOptionValue($args, '--format') ?? 'text';
        $report = self::getOptionValue($args, '--report');
        $max = self::getOptionValue($args, '--max') ?? ($projectConfig['max'] ?? 50);

        $changed = in_array('--changed', $args, true);
        $staged = in_array('--staged', $args, true);

        if ($changed && $staged) {
            fwrite(STDERR, "[viet-lint] Lỗi tham số: Không thể dùng đồng thời cả --changed và --staged.\n");

            return 2;
        }

        $start = microtime(true);
        try {
            $files = Scanner::scan($projectRoot, $targetPath, [
                'changed' => $changed,
                'staged' => $staged,
                'ignore' => is_array($projectConfig['ignore'] ?? null) ? $projectConfig['ignore'] : [],
            ]);
        } catch (\Throwable $e) {
            fwrite(STDERR, '[viet-lint] Lỗi quét thư mục: '.$e->getMessage()."\n");

            return 2;
        }

        try {
            $violations = Linter::run($projectRoot, $files, [
                'preset' => $preset,
                'group' => $group,
                'rule' => $rule,
                'projectConfig' => $projectConfig,
            ]);
        } catch (\Throwable $e) {
            fwrite(STDERR, '[viet-lint] Lỗi kiểm tra quy tắc: '.$e->getMessage()."\n");

            return 2;
        }

        $elapsedMs = (int) round((microtime(true) - $start) * 1000);

        return Reporter::renderResults(
            $violations,
            [
                'scannedFiles' => count($files),
                'elapsedMs' => $elapsedMs,
                'preset' => $preset,
                'targetPath' => $targetPath !== ''
                    ? $targetPath
                    : ($staged ? 'Staged files' : ($changed ? 'Changed files' : 'Toàn bộ dự án')),
            ],
            [
                'format' => $format,
                'report' => $report,
                'max' => $max,
            ]
        );
    }

    /**
     * @return ?array<string, mixed>
     */
    public static function loadProjectConfig(string $projectRoot): ?array
    {
        foreach (['.vietlintrc.json', 'viet-lint.config.json'] as $file) {
            $path = rtrim($projectRoot, '/\\').DIRECTORY_SEPARATOR.$file;
            if (is_file($path)) {
                $raw = @file_get_contents($path);
                if ($raw !== false) {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $args
     */
    private static function getOptionValue(array $args, string $name): ?string
    {
        $prefix = $name.'=';
        foreach ($args as $idx => $arg) {
            if (str_starts_with($arg, $prefix)) {
                return substr($arg, strlen($prefix));
            }
            if ($arg === $name && isset($args[$idx + 1]) && ! str_starts_with($args[$idx + 1], '-')) {
                return $args[$idx + 1];
            }
        }

        return null;
    }

    private static function printHelp(): void
    {
        echo <<<'TXT'

AI POOL GATEWAY ARCHITECTURE & SSOT LINTER (viet-lint)

Usage:
  php tools/viet-lint/bin/viet-lint.php check [options]    Quét kiểm tra kiến trúc, SSOT & anti-hardcode
  php tools/viet-lint/bin/viet-lint.php rules [keyword]    Xem danh mục toàn bộ quy tắc VietLint
  php tools/viet-lint/bin/viet-lint.php dup                Chỉ chạy kiểm tra trùng lặp cross-layer (RULE-DUP-001)
  php tools/viet-lint/bin/viet-lint.php context            Xuất tóm tắt hợp đồng kiến trúc cho AI Agent / Dev

Options for "check":
  --path=<dir|file>, -p <dir|file>      Chỉ quét thư mục hoặc tệp chỉ định
  --preset=ci|strict|migration          Bộ lọc mức độ:
                                          - ci: Chỉ lỗi bắt buộc (error) dùng chặn pre-commit / CI
                                          - strict: Chặn cả error và warning
                                          - migration: Quét toàn bộ kể cả exceptions để báo cáo kỹ thuật
  --ci, --strict, --migration           Phím tắt nhanh cho --preset
  --staged                              Chỉ quét các tệp PHP đang staged trong git
  --changed                             Chỉ quét các tệp PHP thay đổi so với HEAD
  --group=<group>                       Lọc nhóm: ssot, dup, multi-tenant, architecture, hygiene, metrics
  --rule=<id|code>                      Chỉ quét 1 quy tắc (vd: --rule=RULE-SSOT-001)
  --max=<number|all>                    Giới hạn số lỗi hiển thị (mặc định: 50)
  --format=text|json                    Định dạng kết quả
  --report=<file.json>                  Xuất báo cáo chi tiết ra file JSON

Examples:
  composer lint:arch
  composer lint:arch:staged
  composer lint:rules
  php tools/viet-lint/bin/viet-lint.php check --group=ssot

TXT;
    }

    private static function printAgentContext(): void
    {
        echo <<<'TXT'
# AI Pool Gateway — VietLint SSOT & Architecture Contract
1. SSOT tuyệt đối giữa F0–F8 (SatekCloudRagService, SatekFastRouterService, SatekChatGuardService, SecurityGuardrailPatterns) và Admin Lab / Inspector (PhpRagLabService, GatewayRulesInspectorService).
2. Cấm copy-paste logic hàm từ app/Services/Satek|Gateway|Nlp sang app/Services/Simulator|Admin (RULE-DUP-001).
3. Mọi lời gọi AI upstream (Cloudflare/Groq/Luna) bắt buộc đi qua CloudflareAiClient / CloudflareEmbeddingService / CloudflareRerankerService (RULE-SSOT-005).
4. Cấm hardcode brand, hotline, email, địa chỉ, SKU của 1 tenant trong runtime SaaS (RULE-MT-001, RULE-MT-002).
5. Chạy `composer lint:arch` và `php artisan test` trước khi commit/push.

TXT;
    }
}
