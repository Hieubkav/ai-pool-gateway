<?php

declare(strict_types=1);

namespace VietLint\Rules;

final class SsotRules
{
    /**
     * Method names that MUST live only in core F0-F8 services (never re-implemented in Simulator/Admin/Inspector).
     */
    private const FORBIDDEN_LAB_METHODS = [
        'hasgeneralbusinessquerycue' => 'SatekFastRouterService::hasClearBusinessInquiryCue()',
        'hasclearbusinessinquirycue' => 'SatekFastRouterService::hasClearBusinessInquiryCue()',
        'hasstrongqnaoverlap' => 'SatekCloudRagService::hasSpecificQnaOverlap()',
        'hasspecificqnaoverlap' => 'SatekCloudRagService::hasSpecificQnaOverlap()',
        'hasexactscopeentitymatch' => 'SatekCloudRagService::hasExactScopeEntityMatch()',
        'selecttopchunkshybrid' => 'SatekCloudRagService::selectTopChunksHybrid()',
        'selecttopqna' => 'SatekCloudRagService::selectTopQna()',
        'buildretrievalquery' => 'SatekCloudRagService::buildRetrievalQuery()',
        'scoreprecomputeddocument' => 'VietnameseTextHelper::scorePrecomputedDocument()',
        'detectpromptinjection' => 'SecurityGuardrailPatterns::detectPromptInjection()',
        'detectinjection' => 'SecurityGuardrailPatterns::detectPromptInjection()',
        'ispuregreeting' => 'SatekFastRouterService::evaluate()',
    ];

    /**
     * Constants that MUST live only in core F0-F8 services.
     */
    private const FORBIDDEN_LAB_CONSTANTS = [
        'GENERIC_BOILERPLATE_TOKENS' => 'SatekCloudRagService::GENERIC_BOILERPLATE_TOKENS',
        'INJECTION_PATTERNS' => 'SecurityGuardrailPatterns',
        'GREETING_PATTERNS' => 'SatekFastRouterService',
    ];

    private const ALLOWED_UPSTREAM_HTTP_FILES = [
        'app/Services/Cloudflare/CloudflareAiClient.php',
        'app/Services/Cloudflare/CloudflareWorkersAiRunner.php',
        'app/Services/Satek/CloudflareEmbeddingService.php',
        'app/Services/Satek/CloudflareRerankerService.php',
    ];

    private const CACHE_PREFIX_OWNERS = [
        'satek_cloud_rag:' => 'app/Services/Satek/SatekCloudRagService.php',
        'satek_faq_cache:' => 'app/Services/Satek/SatekFaqCacheService.php',
        'ai_chunk_emb:' => 'app/Services/Satek/CloudflareEmbeddingService.php',
        'bge_m3_query:' => 'app/Services/Satek/CloudflareEmbeddingService.php',
    ];

    /**
     * @param  array<string, mixed>  $analysis
     * @return list<array<string, mixed>>
     */
    public static function check(string $relPath, string $absPath, array $analysis): array
    {
        $violations = [];
        $lines = $analysis['lines'];

        // ── RULE-SSOT-001: No duplicate RAG/Router/Guardrail helpers or constants in Lab / Inspector / Admin ──
        if (
            str_starts_with($relPath, 'app/Services/Simulator/')
            || $relPath === 'app/Services/Gateway/GatewayRulesInspectorService.php'
            || str_starts_with($relPath, 'app/Http/Controllers/Admin/')
        ) {
            foreach ($analysis['methods'] as $method) {
                $lower = strtolower((string) $method['name']);
                if (isset(self::FORBIDDEN_LAB_METHODS[$lower])) {
                    $ssotTarget = self::FORBIDDEN_LAB_METHODS[$lower];
                    $line = (int) $method['start_line'];
                    $violations[] = [
                        'ruleId' => 'RULE-SSOT-001',
                        'ruleCode' => 'no-duplicate-rag-or-router-helpers-in-lab',
                        'group' => 'ssot',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => "Tự viết lại helper \"{$method['name']}()\" trong tầng Lab/Admin gây lệch SSOT so với luồng thật F0–F8.",
                        'fix' => "Xóa hàm trùng và gọi trực tiếp {$ssotTarget}.",
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }

            foreach ($analysis['constants'] as $const) {
                $name = (string) $const['name'];
                if (isset(self::FORBIDDEN_LAB_CONSTANTS[$name])) {
                    $ssotTarget = self::FORBIDDEN_LAB_CONSTANTS[$name];
                    $line = (int) $const['line'];
                    $violations[] = [
                        'ruleId' => 'RULE-SSOT-001',
                        'ruleCode' => 'no-duplicate-rag-or-router-helpers-in-lab',
                        'group' => 'ssot',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => "Tự khai báo lại hằng số \"{$name}\" trong tầng Lab/Admin gây lệch SSOT.",
                        'fix' => "Dùng hằng số / method SSOT từ {$ssotTarget}.",
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }
        }

        // ── RULE-SSOT-002: PhpRagLabService & GatewayRulesInspectorService MUST delegate to core F0-F8 services ──
        if ($relPath === 'app/Services/Simulator/PhpRagLabService.php') {
            $importNames = array_map(static fn (array $imp): string => (string) $imp['class'], $analysis['imports']);
            $requiredImports = [
                'App\\Services\\Satek\\SatekCloudRagService',
                'App\\Services\\Satek\\SatekFastRouterService',
                'App\\Services\\Satek\\SatekChatGuardService',
            ];
            foreach ($requiredImports as $req) {
                if (! in_array($req, $importNames, true)) {
                    $violations[] = [
                        'ruleId' => 'RULE-SSOT-002',
                        'ruleCode' => 'lab-must-delegate-to-core-pipeline-services',
                        'group' => 'ssot',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => 1,
                        'message' => "PhpRagLabService thiếu ủy quyền SSOT tới {$req}.",
                        'fix' => "Inject và gọi {$req} thay vì tự cài đặt lại logic RAG/Router/Guard.",
                        'snippet' => '',
                    ];
                }
            }

            foreach ($analysis['calls'] as $call) {
                $qual = (string) ($call['qualifier'] ?? '');
                if (str_starts_with($qual, 'AiChunkEmbedding::') || str_starts_with($qual, 'Http::')) {
                    $line = (int) $call['line'];
                    $violations[] = [
                        'ruleId' => 'RULE-SSOT-002',
                        'ruleCode' => 'lab-must-delegate-to-core-pipeline-services',
                        'group' => 'ssot',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => "PhpRagLabService gọi trực tiếp {$qual}{$call['name']}() bỏ qua SatekCloudRagService/CloudflareEmbeddingService.",
                        'fix' => 'Ủy quyền truy xuất & embedding qua SatekCloudRagService::inspectPurePhpRetrieval() để bảo toàn SSOT 100%.',
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }
        }

        if ($relPath === 'app/Services/Gateway/GatewayRulesInspectorService.php') {
            $importNames = array_map(static fn (array $imp): string => (string) $imp['class'], $analysis['imports']);
            if (! in_array('App\\Services\\Satek\\SecurityGuardrailPatterns', $importNames, true)) {
                $violations[] = [
                    'ruleId' => 'RULE-SSOT-002',
                    'ruleCode' => 'lab-must-delegate-to-core-pipeline-services',
                    'group' => 'ssot',
                    'severity' => 'error',
                    'file' => $relPath,
                    'absolutePath' => $absPath,
                    'line' => 1,
                    'message' => 'GatewayRulesInspectorService phải đọc danh sách quy chuẩn F1 từ SecurityGuardrailPatterns (SSOT).',
                    'fix' => 'Import và dùng App\\Services\\Satek\\SecurityGuardrailPatterns thay vì định nghĩa riêng danh sách guardrail.',
                    'snippet' => '',
                ];
            }
        }

        // ── RULE-SSOT-003: F5 compressPayload MUST track bge-m3 embedding neurons ──
        if ($relPath === 'app/Services/Satek/SatekCloudRagService.php') {
            foreach ($analysis['methods'] as $method) {
                if ($method['name'] !== 'compressPayload') {
                    continue;
                }
                $body = (string) $method['body_raw'];
                $hasReset = str_contains($body, 'resetRunMetrics(');
                $hasGet = str_contains($body, 'getRunMetrics(');
                if (! $hasReset || ! $hasGet) {
                    $line = (int) $method['start_line'];
                    $violations[] = [
                        'ruleId' => 'RULE-SSOT-003',
                        'ruleCode' => 'f5-compress-must-track-bge-m3-neurons',
                        'group' => 'ssot',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => 'SatekCloudRagService::compressPayload() thiếu đo Neurons bge-m3 (resetRunMetrics/getRunMetrics) -> lệch với Tab RAG.',
                        'fix' => 'Gọi $this->embeddings->resetRunMetrics() trước selectTopChunksHybrid() và cộng $this->embeddings->getRunMetrics()[\'neurons_used\'] vào f5_neurons.',
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }
        }

        // ── RULE-SSOT-004: F4 evaluate() fail-open MUST populate has_kb_overlap & has_business_cue BEFORE reranker disabled return ──
        if ($relPath === 'app/Services/Satek/SatekFastRouterService.php') {
            foreach ($analysis['methods'] as $method) {
                if ($method['name'] !== 'evaluate') {
                    continue;
                }
                $body = (string) $method['body_raw'];
                $rerankerCheckPos = strpos($body, 'reranker->isEnabled()');
                $kbOverlapPos = strpos($body, "\$pass['has_kb_overlap']");
                $bizCuePos = strpos($body, "\$pass['has_business_cue']");

                if ($rerankerCheckPos !== false && ($kbOverlapPos === false || $bizCuePos === false || $kbOverlapPos > $rerankerCheckPos || $bizCuePos > $rerankerCheckPos)) {
                    $line = (int) $method['start_line'];
                    $violations[] = [
                        'ruleId' => 'RULE-SSOT-004',
                        'ruleCode' => 'f4-fail-open-must-preserve-scope-signals',
                        'group' => 'ssot',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => 'SatekFastRouterService::evaluate() kiểm tra reranker->isEnabled() trước khi gán $pass[\'has_kb_overlap\'] và $pass[\'has_business_cue\'].',
                        'fix' => 'Tính và gán $pass[\'has_kb_overlap\'] cùng $pass[\'has_business_cue\'] TRƯỚC nhánh fail-open khi Reranker tắt/hết hạn mức.',
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }
        }

        // ── RULE-SSOT-005: No direct upstream AI HTTP calls outside designated client services ──
        if (str_starts_with($relPath, 'app/') && ! in_array($relPath, self::ALLOWED_UPSTREAM_HTTP_FILES, true)) {
            foreach ($analysis['calls'] as $call) {
                $qual = (string) ($call['qualifier'] ?? '');
                if (str_starts_with($qual, 'Http::')) {
                    $line = (int) $call['line'];
                    $violations[] = [
                        'ruleId' => 'RULE-SSOT-005',
                        'ruleCode' => 'no-direct-upstream-http-outside-clients',
                        'group' => 'ssot',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => "Gọi trực tiếp {$qual}{$call['name']}() ngoài tầng AI Client chuẩn hóa -> bỏ qua Pool/Quota/Neurons SSOT.",
                        'fix' => 'Ủy quyền qua CloudflareAiClient, CloudflareEmbeddingService hoặc CloudflareRerankerService.',
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }

            foreach ($analysis['strings'] as $str) {
                $val = strtolower((string) $str['value']);
                if (
                    str_contains($val, 'api.cloudflare.com')
                    || str_contains($val, 'api.groq.com')
                    || str_contains($val, 'api.openai.com')
                ) {
                    $line = (int) $str['line'];
                    $violations[] = [
                        'ruleId' => 'RULE-SSOT-005',
                        'ruleCode' => 'no-direct-upstream-http-outside-clients',
                        'group' => 'ssot',
                        'severity' => 'error',
                        'file' => $relPath,
                        'absolutePath' => $absPath,
                        'line' => $line,
                        'message' => 'Hardcode URL API AI upstream ngoài tầng Client chuẩn hóa.',
                        'fix' => 'Đọc endpoint qua config(\'cloudflare.*\') bên trong CloudflareAiClient / CloudflareEmbeddingService / CloudflareRerankerService.',
                        'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                    ];
                }
            }
        }

        // ── RULE-SSOT-006: Single cache version/prefix owner ──
        if (str_starts_with($relPath, 'app/Services/')) {
            foreach ($analysis['strings'] as $str) {
                $val = (string) $str['value'];
                foreach (self::CACHE_PREFIX_OWNERS as $prefix => $owner) {
                    if (str_contains($val, $prefix) && $relPath !== $owner) {
                        $line = (int) $str['line'];
                        $violations[] = [
                            'ruleId' => 'RULE-SSOT-006',
                            'ruleCode' => 'single-cache-version-owner',
                            'group' => 'ssot',
                            'severity' => 'error',
                            'file' => $relPath,
                            'absolutePath' => $absPath,
                            'line' => $line,
                            'message' => "Tiền tố cache \"{$prefix}\" thuộc sở hữu duy nhất của {$owner}, không được hardcode tại {$relPath}.",
                            'fix' => "Gọi phương thức/hằng số cache từ {$owner} để tự động vô hiệu hóa đồng bộ khi nâng version.",
                            'snippet' => trim((string) ($lines[$line - 1] ?? '')),
                        ];
                    }
                }
            }
        }

        return $violations;
    }
}
