<?php

declare(strict_types=1);

namespace VietLint;

final class RuleCatalog
{
    /**
     * @return list<array{
     *   id: string,
     *   code: string,
     *   group: string,
     *   severity: 'error'|'warn',
     *   presets: list<string>,
     *   name: string,
     *   forbidden: string,
     *   allowed: string
     * }>
     */
    public static function all(): array
    {
        return [
            // ── SSOT GROUP (Cấm lệch giữa luồng thật F0-F8 và Admin Lab / Inspector) ──
            [
                'id' => 'RULE-SSOT-001',
                'code' => 'no-duplicate-rag-or-router-helpers-in-lab',
                'group' => 'ssot',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Cấm tự viết lại helper RAG / Router / Guardrail trong Admin Lab & Inspector',
                'forbidden' => 'Tự khai báo lại các hàm/hằng số thuộc F0–F8 (VD: hasGeneralBusinessQueryCue, hasStrongQnaOverlap, hasExactScopeEntityMatch, GENERIC_BOILERPLATE_TOKENS, INJECTION_PATTERNS) trong app/Services/Simulator/ hoặc GatewayRulesInspectorService.',
                'allowed' => 'Gọi trực tiếp SSOT từ SatekCloudRagService, SatekFastRouterService, SecurityGuardrailPatterns hoặc SatekChatGuardService.',
            ],
            [
                'id' => 'RULE-SSOT-002',
                'code' => 'lab-must-delegate-to-core-pipeline-services',
                'group' => 'ssot',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Admin Lab & Rules Inspector bắt buộc ủy quyền qua lõi F0–F8',
                'forbidden' => 'PhpRagLabService tự gọi AiChunkEmbedding::/Http:: hoặc bỏ qua SatekCloudRagService/SatekFastRouterService; GatewayRulesInspectorService tự khai báo mảng regex injection thay vì dùng SecurityGuardrailPatterns.',
                'allowed' => 'Ủy quyền qua SatekCloudRagService, SatekFastRouterService, SatekChatGuardService và SecurityGuardrailPatterns.',
            ],
            [
                'id' => 'RULE-SSOT-003',
                'code' => 'f5-compress-must-track-bge-m3-neurons',
                'group' => 'ssot',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'F5 compressPayload bắt buộc đo Neurons của bge-m3 đồng bộ với Tab RAG',
                'forbidden' => 'SatekCloudRagService::compressPayload() bỏ sót resetRunMetrics()/getRunMetrics() của CloudflareEmbeddingService khiến trace F5 báo thiếu Neurons bge-m3.',
                'allowed' => 'Gọi $this->embeddings->resetRunMetrics() trước selectTopChunksHybrid() và cộng $this->embeddings->getRunMetrics()[\'neurons_used\'] vào f5_neurons.',
            ],
            [
                'id' => 'RULE-SSOT-004',
                'code' => 'f4-fail-open-must-preserve-scope-signals',
                'group' => 'ssot',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'F4 fail-open bắt buộc giữ tín hiệu chủ đề SSOT cho F6',
                'forbidden' => 'SatekFastRouterService::evaluate() return sớm khi Reranker tắt/hết hạn mức trước khi gán $pass[\'has_kb_overlap\'] và $pass[\'has_business_cue\'].',
                'allowed' => 'Gán $pass[\'has_kb_overlap\'] và $pass[\'has_business_cue\'] trước nhánh if (! $this->reranker->isEnabled()).',
            ],
            [
                'id' => 'RULE-SSOT-005',
                'code' => 'no-direct-upstream-http-outside-clients',
                'group' => 'ssot',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Cấm gọi HTTP trực tiếp lên AI upstream ngoài các Client chuẩn hóa',
                'forbidden' => 'Gọi Http:: hoặc URL api.cloudflare.com / api.groq.com / api.openai.com ngoài CloudflareAiClient, CloudflareEmbeddingService, CloudflareRerankerService.',
                'allowed' => 'Đi qua các Client lõi để bảo toàn Pool Rotation, Failover và thống kê Quota/Neurons/Chi phí SSOT.',
            ],
            [
                'id' => 'RULE-SSOT-006',
                'code' => 'single-cache-version-owner',
                'group' => 'ssot',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Mỗi namespace cache RAG / FAQ / Embedding chỉ được sở hữu bởi 1 Service',
                'forbidden' => 'Hardcode tiền tố cache satek_cloud_rag:, satek_faq_cache:, ai_chunk_emb: rải rác ở nhiều Service gây lệch invalidate khi nâng version.',
                'allowed' => 'Khai báo và sử dụng hằng số phiên bản cache duy nhất trong Service sở hữu (SatekCloudRagService, SatekFaqCacheService, CloudflareEmbeddingService, PoolCacheKeys).',
            ],

            // ── DUP GROUP (AST-normalized cross-layer copy-paste SSOT guard) ──
            [
                'id' => 'RULE-DUP-001',
                'code' => 'no-cross-layer-method-duplication',
                'group' => 'dup',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Cấm copy-paste logic hàm từ lõi F0–F8 (Satek/Gateway) sang Simulator/Admin',
                'forbidden' => 'Copy thân hàm (>= 18 token logic) từ app/Services/Satek hoặc app/Services/Gateway sang app/Services/Simulator hoặc app/Http/Controllers/Admin kể cả khi đã đổi tên hàm/biến.',
                'allowed' => 'Đặt method là public trong Service lõi (SSOT) và inject gọi lại từ Simulator/Admin.',
            ],

            // ── MULTI-TENANT GROUP (AGENTS.md Section 1: Strict Anti-Hardcode SaaS) ──
            [
                'id' => 'RULE-MT-001',
                'code' => 'no-hardcoded-tenant-brand-or-contact',
                'group' => 'multi-tenant',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Cấm hardcode tên thương hiệu / hotline / email / địa chỉ khách hàng trong runtime',
                'forbidden' => 'Hardcode chuỗi tên thương hiệu, hotline, email, URL hay địa chỉ của 1 tenant cụ thể (VD: satek.vn, info@satek.vn, 0988434937, Phan Huy Chú, SmileCare) trong app/Services/, app/Http/Controllers/Api/, config/.',
                'allowed' => 'Trích xuất động từ FE BotConfig (role, system_prompt, <knowledge_base>, <qna_list>). Dữ liệu mẫu chỉ được đặt trong tests/ hoặc SimulatorProfile::presetAttributes().',
            ],
            [
                'id' => 'RULE-MT-002',
                'code' => 'no-hardcoded-tenant-skus-in-runtime',
                'group' => 'multi-tenant',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Cấm hardcode tên gói / SKU của 1 ngành hàng trong NLP/RAG/Guard runtime',
                'forbidden' => 'Hardcode tên gói cụ thể (VD: Web Tặng, Email Start, Business 1..5, Landing Page giá cố định) trong app/Services/Satek/, app/Services/Nlp/, app/Services/Gateway/, app/Http/Controllers/Api/.',
                'allowed' => 'Nhận diện SKU tổng quát theo mẫu [a-z]{2,14}\\d{1,3} đối chiếu với kho kiến thức của từng tenant.',
            ],

            // ── ARCHITECTURE GROUP (AGENTS.md Section 2: Facade & Pipeline Boundaries) ──
            [
                'id' => 'RULE-ARCH-001',
                'code' => 'thin-gateway-facade',
                'group' => 'architecture',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'CfGatewayService phải giữ gọn nhẹ làm bộ điều phối Stages',
                'forbidden' => 'Nhồi logic xử lý request vào CfGatewayService vượt quá 220 dòng thay vì tách thành Gateway Stage.',
                'allowed' => 'Thêm gate mới dưới dạng class trong app/Services/Gateway/Stages/.',
            ],
            [
                'id' => 'RULE-ARCH-002',
                'code' => 'guard-facade-size-cap',
                'group' => 'architecture',
                'severity' => 'warn',
                'presets' => ['strict', 'migration'],
                'name' => 'SatekChatGuardService là Facade, không phình to thêm hậu xử lý',
                'forbidden' => 'Tiếp tục nhồi thêm biến đổi reply mới vào SatekChatGuardService (> 700 dòng).',
                'allowed' => 'Viết class hậu xử lý đơn trách nhiệm cài đặt ReplyPostProcessorInterface trong app/Services/Satek/ReplyPostProcessors/.',
            ],
            [
                'id' => 'RULE-ARCH-003',
                'code' => 'reply-post-processors-implement-interface',
                'group' => 'architecture',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Mọi ReplyPostProcessor phải cài đặt ReplyPostProcessorInterface',
                'forbidden' => 'Tạo class trong app/Services/Satek/ReplyPostProcessors/ không implements ReplyPostProcessorInterface.',
                'allowed' => 'Khai báo class ... implements ReplyPostProcessorInterface và đăng ký vào chuỗi hậu xử lý.',
            ],
            [
                'id' => 'RULE-ARCH-004',
                'code' => 'services-must-not-depend-on-controllers-or-views',
                'group' => 'architecture',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Tầng Services không được phụ thuộc ngược vào Controllers hoặc Blade Views',
                'forbidden' => 'Import App\\Http\\Controllers\\* hoặc gọi view() trong app/Services/.',
                'allowed' => 'Trả mảng/DTO dữ liệu thuần từ Service và để Controller render JSON hoặc Blade View.',
            ],
            [
                'id' => 'RULE-ARCH-005',
                'code' => 'api-controllers-stay-thin',
                'group' => 'architecture',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'API Controller không được bỏ qua CfGatewayService để gọi thẳng RAG/Router/HTTP',
                'forbidden' => 'Import SatekCloudRagService, SatekFastRouterService hoặc gọi Http:: trực tiếp trong app/Http/Controllers/Api/.',
                'allowed' => 'Ủy quyền toàn bộ luồng AI chat cho CfGatewayService (F0–F8 SSOT).',
            ],

            // ── HYGIENE GROUP (PHP Safety & Laravel Production Correctness) ──
            [
                'id' => 'RULE-HYG-001',
                'code' => 'no-debug-dumps-in-app',
                'group' => 'hygiene',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Cấm để sót hàm debug (dd, dump, var_dump, ray) trong mã nguồn',
                'forbidden' => 'Gọi dd(), dump(), var_dump(), ray() trong app/ hoặc routes/.',
                'allowed' => 'Dùng Log::debug()/Log::warning() có ngữ cảnh hoặc xóa lệnh debug trước khi commit.',
            ],
            [
                'id' => 'RULE-HYG-002',
                'code' => 'no-env-outside-config',
                'group' => 'hygiene',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Cấm gọi env() ngoài thư mục config/',
                'forbidden' => 'Gọi env(...) trong app/ hoặc routes/ (sẽ trả null khi production bật php artisan config:cache).',
                'allowed' => 'Khai báo key trong config/*.php rồi đọc bằng config(\'...\').',
            ],
            [
                'id' => 'RULE-HYG-003',
                'code' => 'no-raw-secrets-in-code',
                'group' => 'hygiene',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Cấm commit khóa API / token thật vào mã nguồn',
                'forbidden' => 'Chứa chuỗi token thật (sk-proj-..., gsk_..., Bearer <24+ ký tự>) trong app/, config/, routes/, resources/.',
                'allowed' => 'Đọc toàn bộ API key qua biến môi trường .env và config(\'cloudflare.*\').',
            ],
            [
                'id' => 'RULE-HYG-004',
                'code' => 'php-syntax-valid',
                'group' => 'hygiene',
                'severity' => 'error',
                'presets' => ['ci', 'strict', 'migration'],
                'name' => 'Mã PHP phải hợp lệ cú pháp 100%',
                'forbidden' => 'Tệp .php bị lỗi parse/syntax.',
                'allowed' => 'Đảm bảo php -l pass trước khi commit.',
            ],

            // ── METRICS GROUP ──
            [
                'id' => 'RULE-SIZE-001',
                'code' => 'max-service-file-lines',
                'group' => 'metrics',
                'severity' => 'warn',
                'presets' => ['strict', 'migration'],
                'name' => 'Cảnh báo tệp PHP vượt ngưỡng 800 dòng',
                'forbidden' => 'Tệp trong app/ vượt quá 800 dòng mà không có ngoại lệ theo dõi trong .vietlintrc.json.',
                'allowed' => 'Tách theo single-responsibility (Stage, PostProcessor, Helper) để dễ bảo trì.',
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function byId(): array
    {
        $map = [];
        foreach (self::all() as $rule) {
            $map[$rule['id']] = $rule;
        }

        return $map;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function byCode(): array
    {
        $map = [];
        foreach (self::all() as $rule) {
            $map[$rule['code']] = $rule;
        }

        return $map;
    }
}
