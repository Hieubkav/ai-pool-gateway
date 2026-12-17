<?php

declare(strict_types=1);

namespace VietLint\Rules;

final class MultiTenantRules
{
    /**
     * Hardcoded tenant brand/contact patterns forbidden in runtime services, API controllers, and config.
     *
     * @var list<array{pattern: string, label: string}>
     */
    private const TENANT_BRAND_CONTACT_PATTERNS = [
        ['pattern' => '/\bsatek\.vn\b/iu', 'label' => 'domain tenant (satek.vn)'],
        ['pattern' => '/info@satek\.vn/iu', 'label' => 'email tenant (info@satek.vn)'],
        ['pattern' => '/0988[\s.\-]?434[\s.\-]?937/u', 'label' => 'hotline tenant (0988434937)'],
        ['pattern' => '/phan\s+huy\s+chú/iu', 'label' => 'địa chỉ tenant (Phan Huy Chú)'],
        ['pattern' => '/\bsmilecare\b/iu', 'label' => 'thương hiệu mẫu (SmileCare)'],
        ['pattern' => '/nha\s+khoa\s+tâm\s+an/iu', 'label' => 'thương hiệu mẫu (Nha khoa Tâm An)'],
    ];

    /**
     * Hardcoded industry-specific SKU/package names forbidden in core NLP/RAG/Guard/Gateway runtime.
     *
     * @var list<array{pattern: string, label: string}>
     */
    private const TENANT_SKU_PATTERNS = [
        ['pattern' => '/\bweb\s+tặng\b/iu', 'label' => 'gói sản phẩm cụ thể (Web Tặng)'],
        ['pattern' => '/\bemail\s+start\b/iu', 'label' => 'gói sản phẩm cụ thể (Email Start)'],
        ['pattern' => '/\bbusiness\s+[1-5]\b/iu', 'label' => 'gói hosting cụ thể (Business 1-5)'],
        ['pattern' => '/\bweb[0-3]\b/iu', 'label' => 'mã gói web cụ thể (Web0-Web3)'],
    ];

    /**
     * @param  array<string, mixed>  $analysis
     * @return list<array<string, mixed>>
     */
    public static function check(string $relPath, string $absPath, array $analysis): array
    {
        $violations = [];
        $lines = $analysis['lines'];

        $isRuntimeArea =
            str_starts_with($relPath, 'app/Services/')
            || str_starts_with($relPath, 'app/Http/Controllers/Api/')
            || str_starts_with($relPath, 'config/');

        if (! $isRuntimeArea) {
            return [];
        }

        // Simulator presets & portability fixture helpers are allowed to contain sample datasets per AGENTS.md
        $isSimulatorFixture = str_starts_with($relPath, 'app/Services/Simulator/');

        if (! $isSimulatorFixture) {
            // ── RULE-MT-001: No hardcoded tenant brands/contacts in runtime strings ──
            foreach ($analysis['strings'] as $str) {
                $val = (string) $str['value'];
                if ($val === '') {
                    continue;
                }
                foreach (self::TENANT_BRAND_CONTACT_PATTERNS as $entry) {
                    if (preg_match($entry['pattern'], $val) === 1) {
                        $line = (int) $str['line'];
                        $violations[] = [
                            'ruleId' => 'RULE-MT-001',
                            'ruleCode' => 'no-hardcoded-tenant-brand-or-contact',
                            'group' => 'multi-tenant',
                            'severity' => 'error',
                            'file' => $relPath,
                            'absolutePath' => $absPath,
                            'line' => $line,
                            'message' => "Phát hiện hardcode {$entry['label']} trong runtime SaaS đa khách hàng.",
                            'fix' => 'Trích xuất động từ FE BotConfig (role, system_prompt, <knowledge_base>, <qna_list>) theo AGENTS.md Mục 1.',
                            'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                        ];
                    }
                }
            }

            // ── RULE-MT-002: No hardcoded tenant SKUs/packages in runtime strings ──
            foreach ($analysis['strings'] as $str) {
                $val = (string) $str['value'];
                if ($val === '') {
                    continue;
                }
                foreach (self::TENANT_SKU_PATTERNS as $entry) {
                    if (preg_match($entry['pattern'], $val) === 1) {
                        $line = (int) $str['line'];
                        $violations[] = [
                            'ruleId' => 'RULE-MT-002',
                            'ruleCode' => 'no-hardcoded-tenant-skus-in-runtime',
                            'group' => 'multi-tenant',
                            'severity' => 'error',
                            'file' => $relPath,
                            'absolutePath' => $absPath,
                            'line' => $line,
                            'message' => "Phát hiện hardcode {$entry['label']} trong tầng runtime đa ngành hàng.",
                            'fix' => 'Nhận diện SKU tổng quát bằng regex cấu trúc đối chiếu với kho kiến thức động của tenant.',
                            'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                        ];
                    }
                }
            }
        }

        return $violations;
    }
}
