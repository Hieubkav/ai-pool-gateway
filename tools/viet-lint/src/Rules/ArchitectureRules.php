<?php

declare(strict_types=1);

namespace VietLint\Rules;

final class ArchitectureRules
{
    private const MAX_GATEWAY_FACADE_LINES = 220;
    private const MAX_GUARD_FACADE_WARN_LINES = 700;

    /**
     * @param  array<string, mixed>  $analysis
     * @return list<array<string, mixed>>
     */
    public static function check(string $relPath, string $absPath, array $analysis): array
    {
        $violations = [];
        $lines = $analysis['lines'];
        $lineCount = (int) $analysis['line_count'];

        // ── RULE-ARCH-001: CfGatewayService stays thin (<= 220 lines) ──
        if ($relPath === 'app/Services/Cloudflare/CfGatewayService.php' && $lineCount > self::MAX_GATEWAY_FACADE_LINES) {
            $violations[] = [
                'ruleId' => 'RULE-ARCH-001',
                'ruleCode' => 'thin-gateway-facade',
                'group' => 'architecture',
                'severity' => 'error',
                'file' => $relPath,
                'absolutePath' => $absPath,
                'line' => 1,
                'message' => "CfGatewayService dài {$lineCount} dòng (vượt trần ".self::MAX_GATEWAY_FACADE_LINES." dòng của Facade).",
                'fix' => 'Tách logic gate mới thành Stage riêng trong app/Services/Gateway/Stages/.',
                'snippet' => "Total lines: {$lineCount}",
            ];
        }

        // ── RULE-ARCH-002: SatekChatGuardService Facade size warning ──
        if ($relPath === 'app/Services/Satek/SatekChatGuardService.php' && $lineCount > self::MAX_GUARD_FACADE_WARN_LINES) {
            $violations[] = [
                'ruleId' => 'RULE-ARCH-002',
                'ruleCode' => 'guard-facade-size-cap',
                'group' => 'architecture',
                'severity' => 'warn',
                'file' => $relPath,
                'absolutePath' => $absPath,
                'line' => 1,
                'message' => "SatekChatGuardService đang dài {$lineCount} dòng (khuyến nghị <= ".self::MAX_GUARD_FACADE_WARN_LINES." dòng).",
                'fix' => 'Mọi hậu xử lý reply mới phải viết thành class cài đặt ReplyPostProcessorInterface trong app/Services/Satek/ReplyPostProcessors/.',
                'snippet' => "Total lines: {$lineCount}",
            ];
        }

        // ── RULE-ARCH-003: Every class in ReplyPostProcessors/ MUST implement ReplyPostProcessorInterface ──
        if (str_starts_with($relPath, 'app/Services/Satek/ReplyPostProcessors/') && ! str_ends_with($relPath, 'ReplyPostProcessorInterface.php')) {
            foreach ($analysis['classes'] as $cls) {
                if ($cls['kind'] !== 'class') {
                    continue;
                }
                $implements = array_map(static function (string $iface): string {
                    $parts = explode('\\', ltrim($iface, '\\'));

                    return end($parts) ?: $iface;
                }, $cls['implements']);

                if (! in_array('ReplyPostProcessorInterface', $implements, true)) {
                    $line = (int) $cls['line'];
                    $violations[] = [
                        'ruleId' => 'RULE-ARCH-003',
                        'ruleCode' => 'reply-post-processors-implement-interface',
                        'group' => 'architecture',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => "Class \"{$cls['name']}\" nằm trong ReplyPostProcessors/ nhưng chưa implements ReplyPostProcessorInterface.",
                        'fix' => "Khai báo `class {$cls['name']} implements ReplyPostProcessorInterface`.",
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }
        }

        // ── RULE-ARCH-004: Services MUST NOT depend on Controllers or Blade views ──
        if (str_starts_with($relPath, 'app/Services/')) {
            foreach ($analysis['imports'] as $imp) {
                if (str_starts_with((string) $imp['class'], 'App\\Http\\Controllers\\')) {
                    $line = (int) $imp['line'];
                    $violations[] = [
                        'ruleId' => 'RULE-ARCH-004',
                        'ruleCode' => 'services-must-not-depend-on-controllers-or-views',
                        'group' => 'architecture',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => "Service import ngược tầng Controller ({$imp['class']}).",
                        'fix' => 'Đảo chiều phụ thuộc: Controller gọi Service, Service chỉ trả dữ liệu thuần.',
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }

            foreach ($analysis['calls'] as $call) {
                if ($call['qualifier'] === null && strtolower((string) $call['name']) === 'view') {
                    $line = (int) $call['line'];
                    $violations[] = [
                        'ruleId' => 'RULE-ARCH-004',
                        'ruleCode' => 'services-must-not-depend-on-controllers-or-views',
                        'group' => 'architecture',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => 'Service gọi trực tiếp helper view() phá vỡ phân tầng kiến trúc.',
                        'fix' => 'Trả mảng dữ liệu từ Service và render view() ở Controller.',
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }
        }

        // ── RULE-ARCH-005: API Controllers stay thin & route AI traffic through CfGatewayService ──
        if (str_starts_with($relPath, 'app/Http/Controllers/Api/')) {
            $forbiddenImports = [
                'App\\Services\\Satek\\SatekCloudRagService',
                'App\\Services\\Satek\\SatekFastRouterService',
                'App\\Services\\Satek\\CloudflareEmbeddingService',
                'App\\Services\\Satek\\CloudflareRerankerService',
            ];
            foreach ($analysis['imports'] as $imp) {
                $cls = (string) $imp['class'];
                if (in_array($cls, $forbiddenImports, true)) {
                    $line = (int) $imp['line'];
                    $violations[] = [
                        'ruleId' => 'RULE-ARCH-005',
                        'ruleCode' => 'api-controllers-stay-thin',
                        'group' => 'architecture',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => "API Controller import trực tiếp {$cls} bỏ qua CfGatewayService (F0–F8 SSOT).",
                        'fix' => 'Gọi CfGatewayService::chatCompletions() để đi qua đầy đủ chuỗi F0–F8.',
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }
        }

        return $violations;
    }
}
