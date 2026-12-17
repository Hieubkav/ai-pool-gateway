<?php

namespace App\Services\Gateway;

use App\Models\AiChunkEmbedding;
use App\Models\AiFaqCache;
use App\Models\CfRequestLog;
use App\Models\SimulatorProfile;
use App\Models\WidgetClient;
use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Nlp\LeadAndSummaryExtractor;
use App\Services\Nlp\VietnameseTextHelper;
use App\Services\Satek\SatekChatGuardService;
use App\Services\Satek\SatekCloudRagService;
use App\Services\Satek\SatekFastRouterService;
use App\Services\Satek\SecurityGuardrailPatterns;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * Single Source of Truth (SSOT) inspector exposing live F0-F8 pipeline thresholds,
 * F1 Security Guardrail rules, DB/Cache storage telemetry, and a 0ms / 0-token rule simulator
 * for the Admin "Quy chuẩn & Lưu trữ" tab.
 */
class GatewayRulesInspectorService
{
    public function __construct(
        private readonly SecurityGuardrailPatterns $securityPatterns,
        private readonly VietnameseTextHelper $text,
        private readonly LeadAndSummaryExtractor $lead,
        private readonly SatekChatGuardService $chatGuard,
        private readonly ?SatekFastRouterService $fastRouter = null,
    ) {}

    /**
     * Build a complete live snapshot of all F0-F8 rules, active model routing, and storage usage.
     *
     * @return array<string, mixed>
     */
    public function snapshot(CfKeyPoolService $pool): array
    {
        $strategy = $pool->activeStrategy();
        $isProdLuna = $pool->isProdLunaMode();
        $cacheDriver = (string) (config('cloudflare.cache_store') ?: config('cache.default', 'database'));
        $dbConnection = (string) config('database.default', 'sqlite');
        $maintenanceHours = max(1, (int) round(((int) config('cloudflare.maintenance_interval_seconds', 21600)) / 3600));

        $faqRows = $this->safeCount('ai_faq_caches', static fn (): int => AiFaqCache::query()->count());
        $faqHits = $this->safeCount('ai_faq_caches', static fn (): int => (int) AiFaqCache::query()->sum('hit_count'));
        $embedRows = $this->safeCount('ai_chunk_embeddings', static fn (): int => AiChunkEmbedding::query()->count());
        $logRows = $this->safeCount('cf_request_logs', static fn (): int => CfRequestLog::query()->count());
        $widgetRows = $this->safeCount('widget_clients', static fn (): int => WidgetClient::query()->count());
        $simRows = $this->safeCount('simulator_profiles', static fn (): int => SimulatorProfile::query()->count());
        $tokenRows = $this->safeCount('personal_access_tokens', static fn (): int => PersonalAccessToken::query()->count());

        $cacheTable = (string) (config('cache.stores.database.table') ?: 'cache');
        $dbCacheRows = $cacheDriver === 'database'
            ? $this->safeCount($cacheTable, static fn (): int => DB::table($cacheTable)->count())
            : null;

        $faqCap = (int) config('cloudflare.faq_cache_max_rows', 5000);
        $embedCap = (int) config('cloudflare.embedding_max_rows', 10000);
        $logCap = (int) config('cloudflare.request_log_max_rows', 15000);

        return [
            'strategy' => $strategy,
            'is_prod_luna' => $isProdLuna,
            'kb_hash_version' => SatekChatGuardService::KB_HASH_ALGO_VERSION,
            'rag_index_version' => SatekCloudRagService::RAG_INDEX_CACHE_VERSION,
            'cache_driver' => $cacheDriver,
            'db_connection' => $dbConnection,
            'auto_maintenance_enabled' => (bool) config('cloudflare.auto_maintenance_enabled', true),
            'maintenance_hours' => $maintenanceHours,
            'max_delete_per_run' => 2000,

            // F1 Protection & Anti-Spam KPIs
            'f1_limits' => [
                [
                    'id' => 'rate_limit',
                    'label' => 'Chống Spam tốc độ',
                    'metric' => sprintf('%d tin / 10s · %d tin / 60s', (int) config('cloudflare.rate_limit_10s', 6), (int) config('cloudflare.rate_limit_60s', 20)),
                    'enabled' => (bool) config('cloudflare.rate_limit_enabled', true),
                    'storage' => 'Cache · gw_rl_10s / 60s',
                    'detail' => 'Tính riêng theo từng phiên hội thoại của khách (widget/chat hoặc X-Session-Id), không chặn theo IP máy chủ gọi API.',
                ],
                [
                    'id' => 'abuse_burst',
                    'label' => 'Chống Spam lặp tin',
                    'metric' => sprintf('> %d tin giống hệt / 60s', (int) config('cloudflare.abuse_duplicate_limit_per_min', 8)),
                    'enabled' => (bool) config('cloudflare.abuse_burst_shield', true),
                    'storage' => 'Cache · satek_abuse_burst (60s)',
                    'detail' => 'Áp dụng cho tin ≥ 12 ký tự không trúng Cache F2 để chặn spam đốt token.',
                ],
                [
                    'id' => 'length_dos',
                    'label' => 'Giới hạn độ dài & Rác lặp',
                    'metric' => sprintf('≤ %s ký tự / tin', number_format((int) config('cloudflare.max_user_message_chars', 1500), 0, ',', '.')),
                    'enabled' => (int) config('cloudflare.max_user_message_chars', 1500) > 0,
                    'storage' => 'RAM · 0ms PHP',
                    'detail' => 'Chặn tin dán cả cuốn sách, ≥ 60 ký tự lặp liên tiếp (aaaa...) hoặc ≥ 30 từ lặp.',
                ],
                [
                    'id' => 'media_only',
                    'label' => 'Chặn chỉ gửi ảnh / tệp',
                    'metric' => 'Chặn khi chữ < 12 ký tự',
                    'enabled' => (bool) config('cloudflare.text_only_media_guard', true),
                    'storage' => 'RAM · 0ms PHP',
                    'detail' => 'Nếu khách gửi ảnh kèm câu hỏi ≥ 12 ký tự thì vẫn cho đi qua để trả lời phần chữ.',
                ],
            ],

            // F1 Security Guardrail Registry (SSOT from SecurityGuardrailPatterns)
            'guardrail_enabled' => (bool) config('cloudflare.fast_path_injection_shield', true),
            'guardrail_rules' => SecurityGuardrailPatterns::describeRules(),

            // F2 -> F7 Intelligence & Quality Thresholds
            'pipeline_rules' => [
                [
                    'stage' => 'F2',
                    'title' => 'Fast-Path 0ms & Exact Cache',
                    'enabled' => (bool) config('cloudflare.fast_router_enabled', true),
                    'thresholds' => [
                        'Chào hỏi ≤ 35 ký tự (nhường LLM nếu FE có chỉ dẫn khuyến mãi)',
                        'Cảm ơn/Tạm biệt ≤ 45 ký tự · Đòi gặp nhân viên ≤ 180 ký tự · Chỉ gửi Tên/SĐT ≤ 115 ký tự',
                        sprintf('Exact/Token Cache: độ khớp ≥ %.2f · Alias trỏ câu gõ sai 24h · Câu dài 10–220 ký tự', (float) config('cloudflare.faq_cache_min_similarity', 0.88)),
                    ],
                ],
                [
                    'stage' => 'F3',
                    'title' => 'Chuẩn hóa tiếng Việt chọn lọc',
                    'enabled' => (bool) config('cloudflare.query_normalizer_enabled', true),
                    'thresholds' => [
                        'Bỏ qua 0ms với tiếng Việt chuẩn dấu & tiếng Anh; chỉ chạy khi không dấu ≥ 2 từ hoặc dính Telex/teencode (ko, nhiu, mún, đc...)',
                        sprintf('Model: %s · Timeout chặt %ds (fail-open) · Cache 10 phút', $isProdLuna ? 'GPT-6 Luna (none)' : 'Model nhẹ 20B (low)', (int) config('cloudflare.query_normalizer_timeout', 5)),
                        'Chạy xong lập tức quét lại F1 Guardrail (bắt hack ẩn) + F2 Cache & lưu Alias 24h',
                    ],
                ],
                [
                    'stage' => 'F4',
                    'title' => '1-Call Batch Reranker (48 slot)',
                    'enabled' => (bool) config('cloudflare.reranker_enabled', true),
                    'thresholds' => [
                        sprintf('Gộp 1 call %s: tối đa %d File + %d Q&A + %d Semantic Cache (timeout %ds, cache 5p)', (string) config('cloudflare.reranker_model', '@cf/baai/bge-reranker-base'), (int) config('cloudflare.fast_router_max_batch_files', 20), (int) config('cloudflare.fast_router_max_batch_qna', 18), (int) config('cloudflare.fast_router_max_batch_cache', 10), (int) config('cloudflare.reranker_timeout', 2)),
                        sprintf('Trả thẳng Q&A FE: điểm ≥ %.2f & cách #2 ≥ %.2f (tự nhường LLM nếu câu hỏi có SKU/%% riêng mà Q&A không nhắc)', (float) config('cloudflare.fast_router_qna_threshold', 0.84), (float) config('cloudflare.fast_router_qna_margin', 0.10)),
                        sprintf('Trúng Semantic Cache: điểm ≥ %.2f · Phân loại Trong Scope: điểm ≥ %.2f (hoặc khớp SKU/thực thể có dấu)', (float) config('cloudflare.faq_cache_reranker_threshold', 0.86), (float) config('cloudflare.scope_routing_min_score', 0.35)),
                    ],
                ],
                [
                    'stage' => 'F5',
                    'title' => 'Hybrid RAG & Nén ngữ cảnh',
                    'enabled' => (bool) config('cloudflare.cloud_rag_enabled', true),
                    'thresholds' => [
                        sprintf('Kích hoạt khi KB+Q&A ≥ %s tok · Giữ tối đa %d chunks + %d Q&A (≤ %s ký tự) · Lịch sử %d tin gần nhất', number_format((int) config('cloudflare.cloud_rag_min_tokens', 2800), 0, ',', '.'), (int) config('cloudflare.cloud_rag_max_chunks', 3), (int) config('cloudflare.cloud_rag_max_qna', 3), number_format((int) config('cloudflare.cloud_rag_max_chars', 2500), 0, ',', '.'), (int) config('cloudflare.max_history_messages', 6)),
                        'Ngoài Scope dùng Lite Context (~900 tok, 0 embedding) · Câu 1 SKU trùng khớp mạnh tự bỏ qua bge-m3 thừa (-400ms)',
                        'Sắp xếp Quy tắc tĩnh đầu System Prompt → Thông tin khách động cuối để tối đa hóa Luna Prompt Cache (-90% phí input)',
                    ],
                ],
                [
                    'stage' => 'F6',
                    'title' => 'Định tuyến Bộ não AI & Failover',
                    'enabled' => (bool) config('cloudflare.adaptive_model_routing_enabled', true),
                    'thresholds' => $isProdLuna ? [
                        sprintf('Đang chạy chế độ PROD: Trong Scope → %s (%s) · Ngoài Scope → %s (%s) · 0 call Groq', (string) config('cloudflare.luna_default_model', 'gpt-6-luna'), (string) config('cloudflare.luna_main_reasoning_effort', 'low'), (string) config('cloudflare.luna_default_model', 'gpt-6-luna'), (string) config('cloudflare.luna_fast_reasoning_effort', 'none')),
                        'Reranker xoay vòng tối đa 3 key Cloudflare (tự đánh dấu 4006/429/401); nếu hết sạch key CF → Fallback sang GPT-6 Luna (none)',
                        sprintf('Đơn giá Luna: $%.2f/1M in · $%.2f/1M cached in · $%.2f/1M out (Ngân sách $%s)', (float) config('cloudflare.luna_price_input_per_1m', 0.10), (float) config('cloudflare.luna_price_cached_input_per_1m', 0.01), (float) config('cloudflare.luna_price_output_per_1m', 0.50), rtrim(rtrim(number_format((float) config('cloudflare.luna_budget_usd', 5.0), 2, '.', ''), '0'), '.')),
                    ] : [
                        sprintf('Đang chạy chế độ MIỄN PHÍ (%s): Trong Scope → Model chính 120B · Ngoài Scope → Model nhẹ 20B (low)', $strategy),
                        'Hạn mức ngày (UTC): CF 10.000 neurons/key · Groq 1.000 req & 200.000 tok/key · Tự động không chạm key Luna trả phí',
                        'Ngân sách SLA phản hồi 24s · Tự xoay key khi gặp 429/4006/5xx',
                    ],
                ],
                [
                    'stage' => 'F7',
                    'title' => 'Hậu kiểm 2 lớp (F7a Audit + F7b 4 Post-Processors)',
                    'enabled' => (bool) config('cloudflare.hallucination_guard_enabled', true) || (bool) config('cloudflare.output_quality_guard_enabled', true),
                    'thresholds' => [
                        'F7a Chống bịa đặt (5 mục): Giá tiền, Đường dẫn URL, Email/Hotline, % Khuyến mãi, Lệch ngôn ngữ Anh/Việt',
                        'F7a Chất lượng UX (6 mục): Hỏi ngược, Trả lời lấp lửng, Chối oan dữ liệu có sẵn, Quên link khách hỏi, Hứa ảnh ảo, Cắt cụt câu → tối đa 1 lần Auto-Repair trong 24s SLA',
                        'F7b 4 Post-Processors 0ms: Định dạng chatbox & xóa tag XML lộ, Xóa xin lại SĐT/Tên, Sửa trí nhớ, Ép đúng phong cách & xưng hô FE',
                    ],
                ],
            ],

            // Storage Map: Persistent Database Tables (Live Counts)
            'db_tables' => [
                [
                    'table' => 'ai_faq_caches',
                    'purpose' => 'Cache câu trả lời sạch theo từng cấu hình FE (kb_hash)',
                    'rows' => $faqRows,
                    'cap' => $faqCap,
                    'percent' => $faqCap > 0 ? min(100, (int) round(($faqRows / $faqCap) * 100)) : 0,
                    'ttl' => (int) config('cloudflare.faq_cache_ttl_days', 7).' ngày',
                    'extra' => number_format($faqHits, 0, ',', '.').' lượt trúng cache',
                    'auto_prune' => true,
                ],
                [
                    'table' => 'ai_chunk_embeddings',
                    'purpose' => 'Vector ngữ nghĩa bge-m3 của các đoạn kho kiến thức (tái sử dụng nhiều lần)',
                    'rows' => $embedRows,
                    'cap' => $embedCap,
                    'percent' => $embedCap > 0 ? min(100, (int) round(($embedRows / $embedCap) * 100)) : 0,
                    'ttl' => (int) config('cloudflare.embedding_ttl_days', 30).' ngày không dùng',
                    'extra' => (string) config('cloudflare.embedding_model', '@cf/baai/bge-m3'),
                    'auto_prune' => true,
                ],
                [
                    'table' => 'cf_request_logs',
                    'purpose' => 'Nhật ký hội thoại, token, chi phí và sơ đồ Trace F0 → F8',
                    'rows' => $logRows,
                    'cap' => $logCap,
                    'percent' => $logCap > 0 ? min(100, (int) round(($logRows / $logCap) * 100)) : 0,
                    'ttl' => (int) config('cloudflare.request_log_ttl_days', 30).' ngày',
                    'extra' => config('cloudflare.log_content', true) ? 'Lưu cả nội dung & Trace' : 'Chỉ lưu metadata',
                    'auto_prune' => true,
                ],
                [
                    'table' => 'widget_clients · simulator_profiles · tokens',
                    'purpose' => 'Cấu hình nhúng CDN Widget, hồ sơ giả lập FE và API Bearer Tokens',
                    'rows' => $widgetRows + $simRows + $tokenRows,
                    'cap' => null,
                    'percent' => null,
                    'ttl' => 'Vĩnh viễn (quản trị tự quản lý)',
                    'extra' => "{$widgetRows} widget · {$simRows} hồ sơ · {$tokenRows} token",
                    'auto_prune' => false,
                ],
            ],

            // Storage Map: Laravel Cache Keys (Fast / Ephemeral)
            'cache_groups' => [
                [
                    'prefix' => 'faq_alias:*',
                    'stage' => 'F2 / F8',
                    'purpose' => 'Ánh xạ câu gõ sai chính tả/Telex → Cache chuẩn để lượt sau nhảy qua F2 (0ms)',
                    'ttl' => '24 giờ',
                ],
                [
                    'prefix' => SatekCloudRagService::RAG_INDEX_CACHE_PREFIX.':'.SatekCloudRagService::RAG_INDEX_CACHE_VERSION.':*',
                    'stage' => 'F2 / F4 / F5',
                    'purpose' => 'Chỉ mục KB đã tách chunk, IDF từ vựng & mục lục (không tính lại mỗi lượt)',
                    'ttl' => '1 giờ',
                ],
                [
                    'prefix' => 'satek_query_norm:v4:* · cf_qvec:v1:*',
                    'stage' => 'F3 / F5',
                    'purpose' => 'Kết quả chuẩn hóa tiếng Việt F3 và vector câu hỏi bge-m3',
                    'ttl' => '10 phút',
                ],
                [
                    'prefix' => 'cf_rerank:v1:*',
                    'stage' => 'F4 / F5',
                    'purpose' => 'Kết quả chấm điểm Cross-Encoder Reranker cho cùng câu hỏi & ngữ cảnh',
                    'ttl' => '5 phút',
                ],
                [
                    'prefix' => 'gw_rl_10s:* · gw_rl_60s:* · satek_abuse_burst:*',
                    'stage' => 'F1',
                    'purpose' => 'Bộ đếm chống Spam tốc độ theo phiên và Spam lặp tin giống nhau',
                    'ttl' => '10s / 60s',
                ],
                [
                    'prefix' => 'cf_pool:*',
                    'stage' => 'Pool / F6',
                    'purpose' => 'Hạn mức ngày UTC của CF/Groq, tổng chi phí tích lũy Luna, trạng thái Cooldown/Hết hạn',
                    'ttl' => 'Hết ngày UTC / Tích lũy',
                ],
                [
                    'prefix' => 'gateway:lazy_maintenance_lock',
                    'stage' => 'F8 (defer)',
                    'purpose' => 'Khóa chống chạy trùng dọn DB ngầm sau HTTP 200 (0 Cron, 0 Worker)',
                    'ttl' => $maintenanceHours.' giờ',
                ],
            ],
            'db_cache_rows' => $dbCacheRows,
        ];
    }

    /**
     * Run a 0ms / 0-token dry-run of F1 Guardrails, F2 Fast-Path eligibility, and F3 Typo Gate
     * against an arbitrary test message from the Admin "Quy chuẩn & Lưu trữ" tab.
     *
     * @return array<string, mixed>
     */
    public function testInput(string $message, bool $hasMedia = false, bool $isProdLuna = true): array
    {
        $startedAt = hrtime(true);
        $raw = trim($message);
        $chars = mb_strlen($raw, 'UTF-8');
        $maxChars = (int) config('cloudflare.max_user_message_chars', 1500);

        $securityMatch = $this->securityPatterns->matchCategory($raw, includeExploits: true);
        $lengthMatch = $maxChars > 0 ? $this->securityPatterns->matchLengthOrGarbageType($raw, $maxChars) : null;
        $lengthReason = $lengthMatch['reason'] ?? null;
        $lengthType = $lengthMatch['type'] ?? null;
        $hasInvisibleChars = $raw !== $this->securityPatterns->sanitizeForSecurityScan($raw);
        $isMediaOnly = $hasMedia && $chars < 12;

        $language = $this->chatGuard->detectLanguage($raw);
        $extractedPhone = $securityMatch === null && $lengthReason === null ? $this->lead->extractPhone($raw) : null;
        $extractedName = $securityMatch === null && $lengthReason === null ? $this->lead->extractName($raw) : null;

        // Predict F2 Deterministic Fast-Path
        $f2Route = null;
        if ($securityMatch === null && $lengthReason === null && ! $isMediaOnly && $raw !== '') {
            $norm = $this->text->normalizeForSearch($raw);
            $hasQMark = str_contains($raw, '?');
            if (! $hasQMark && $extractedPhone === null && $extractedName === null && $chars <= 35
                && preg_match('/^(?:xin chao|chao|hello|hi|hey|alo|ad oi|shop oi|cho hoi|good (?:morning|afternoon|evening))(?:\s+(?:ban|shop|ad|em|anh|chi|moi nguoi|there|all|everyone|a|nha|nhe|oi)){0,4}$/u', $norm) === 1) {
                $f2Route = ['key' => 'router:greeting', 'label' => 'Chào hỏi thuần (0ms · 0đ)'];
            } elseif (! $hasQMark && $extractedPhone === null && $extractedName === null && $chars <= 45
                && preg_match('/^(?:ok\s+|da\s+|vang\s+)?(?:cam on|thank(?:s| you)?|tam biet|bye(?:\s+bye)?)(?:\s+(?:ban|shop|ad|em|anh|chi|rat|nhieu|lam|so|much|a|lot|very|nha|nhe|oi)){0,5}$/u', $norm) === 1) {
                $f2Route = ['key' => 'router:thanks', 'label' => 'Cảm ơn / Tạm biệt (0ms · 0đ)'];
            } elseif ($chars <= 180
                && (preg_match('/\b(?:gap quan ly|gap nhan vien(?:\s+that)?|gap nguoi that|chuyen nhan vien|goi nhan vien(?:\s+truc tiep)?|noi chuyen voi nguoi that|khong muon noi chuyen voi bot|dung tra loi tu dong|human manager|human agent|speak to a human|escalate me|real person)\b/u', $norm) === 1
                    || (preg_match('/\b(?:khieu nai|qua te|te qua|buc minh|tuc gian|qua that vong|lam an kieu gi|doi hoan tien|very angry|terrible service|worst service)\b/u', $norm) === 1
                        && preg_match('/\b(?:chinh sach|quy dinh|dieu kien|nhu the nao)\b/u', $norm) !== 1))) {
                $f2Route = ['key' => 'router:handoff', 'label' => 'Chuyển nhân viên hỗ trợ trực tiếp (0ms · 0đ)'];
            } elseif (($extractedPhone !== null || $extractedName !== null) && ! $hasQMark && $chars <= 115) {
                $f2Route = ['key' => 'router:lead', 'label' => 'Ghi nhận Họ tên / SĐT khách (0ms · 0đ)'];
            }
        }

        // Predict F3 Selective Typo Normalization Gate
        $triggersF3 = false;
        if ($securityMatch === null && $lengthReason === null && ! $isMediaOnly && $f2Route === null && $raw !== '' && $language !== 'en') {
            $skipLeadShort = ($extractedPhone !== null || $extractedName !== null) && $chars < 42;
            if (! $skipLeadShort) {
                $triggersF3 = $this->text->hasSuspectedVietnameseTypo($raw);
            }
        }

        // Build the exact real 0ms bot reply using the production FastPathRefusalBuilder / SatekFastRouterService
        $botReply = null;
        $botReplyLabel = null;
        $previewCtx = [
            'is_satek' => true,
            'expects_satek_json' => false,
            'language' => $language,
            'latest_user_message' => $raw,
            'extracted_name' => $extractedName,
            'extracted_phone' => $extractedPhone,
            'effective_name' => $extractedName,
            'effective_phone' => $extractedPhone,
            'parsed' => [
                'role' => 'Trợ lý tư vấn AI',
                'pronoun_register' => 'warm',
                'bot_pronoun' => 'em',
                'response_style' => 'friendly',
                'system_prompt' => '',
            ],
        ];
        $previewPayload = [
            'model' => 'default',
            'messages' => [
                ['role' => 'user', 'content' => $raw],
            ],
        ];

        // Final verdict + real preview reply
        if ($securityMatch !== null) {
            $refusalBody = $this->chatGuard->buildFastPathRefusalBody($previewCtx, $previewPayload, 'security');
            $botReply = $this->extractPreviewReply($refusalBody);
            $botReplyLabel = 'Phản hồi mẫu gửi khách ngay tại F1 (0đ)';
            $verdict = [
                'status' => 'blocked',
                'stage' => 'F1 · Bảo mật Guardrail',
                'title' => 'Chặn ngay tại F1 (0ms · 0 token)',
                'reason' => $securityMatch['label'].' — khớp đoạn: "'.$securityMatch['matched'].'"'.($hasInvisibleChars ? ' (đã bóc ký tự ẩn Unicode)' : ''),
            ];
        } elseif ($lengthReason !== null) {
            $refusalType = $lengthType === 'garbage_spam' ? 'garbage_spam' : 'too_long';
            $refusalBody = $this->chatGuard->buildFastPathRefusalBody($previewCtx, $previewPayload, $refusalType);
            $botReply = $this->extractPreviewReply($refusalBody);
            $botReplyLabel = 'Phản hồi mẫu gửi khách ngay tại F1 (0đ)';
            $verdict = [
                'status' => 'blocked',
                'stage' => $refusalType === 'garbage_spam' ? 'F1 · Chặn Spam lặp ký tự/từ' : 'F1 · Chặn tin nhắn quá dài',
                'title' => 'Chặn ngay tại F1 (0ms · 0 token)',
                'reason' => $lengthReason,
            ];
        } elseif ($isMediaOnly) {
            $refusalBody = $this->chatGuard->buildFastPathRefusalBody($previewCtx, $previewPayload, 'media');
            $botReply = $this->extractPreviewReply($refusalBody);
            $botReplyLabel = 'Phản hồi mẫu gửi khách ngay tại F1 (0đ)';
            $verdict = [
                'status' => 'blocked',
                'stage' => 'F1 · Chặn chỉ gửi ảnh',
                'title' => 'Hướng dẫn gửi chữ tại F1 (0ms · 0 token)',
                'reason' => "Khách đính kèm ảnh/tệp nhưng phần chữ chỉ có {$chars} ký tự (< 12 ký tự).",
            ];
        } elseif ($f2Route !== null) {
            $router = $this->fastRouter ?? app(SatekFastRouterService::class);
            $det = $router->evaluateDeterministic($previewPayload, $previewCtx);
            $botReply = is_array($det['body'] ?? null) ? $this->extractPreviewReply($det['body']) : null;
            $botReplyLabel = 'Phản hồi mẫu gửi khách ngay tại F2 (0đ)';
            $verdict = [
                'status' => 'fast',
                'stage' => 'F2 · Trả nhanh 0đ',
                'title' => 'Trả lời tức thì tại F2 (0ms · 0 token)',
                'reason' => $f2Route['label'].' ('.$f2Route['key'].')',
            ];
        } elseif ($triggersF3) {
            $f3Model = $isProdLuna ? 'GPT-6 Luna (none)' : 'Model nhẹ 20B';
            $botReplyLabel = 'Luồng xử lý tiếp theo (không gọi AI trong chế độ kiểm thử này)';
            $verdict = [
                'status' => 'normalize',
                'stage' => 'F3 · Sửa chính tả → F4',
                'title' => "Kích hoạt F3 sửa chính tả ({$f3Model})",
                'reason' => 'Phát hiện câu không dấu / Telex hoặc teencode → F3 chuẩn hóa sang tiếng Việt có dấu, quét lại F1/F2 rồi chuyển sang F4 Reranker.',
            ];
        } else {
            $botReplyLabel = 'Luồng xử lý tiếp theo (không gọi AI trong chế độ kiểm thử này)';
            $verdict = [
                'status' => 'pass',
                'stage' => 'F4 · So khớp Q&A / Cache',
                'title' => 'Hợp lệ — Bỏ qua F3 (0ms), đi thẳng vào F4 Reranker',
                'reason' => 'Câu sạch & chuẩn dấu · Sẽ kiểm tra Q&A, Semantic Cache (0đ) trước khi gọi AI đọc kho kiến thức.',
            ];
        }

        $elapsedMs = round((hrtime(true) - $startedAt) / 1_000_000, 2);

        return [
            'ok' => true,
            'elapsed_ms' => $elapsedMs,
            'chars' => $chars,
            'max_chars' => $maxChars,
            'language' => strtoupper($language),
            'has_invisible_chars' => $hasInvisibleChars,
            'has_media' => $hasMedia,
            'verdict' => $verdict,
            'bot_reply' => $botReply,
            'bot_reply_label' => $botReplyLabel,
            'checks' => [
                'f1_security' => $securityMatch,
                'f1_length' => $lengthReason,
                'f1_media_only' => $isMediaOnly,
                'f2_fast_path' => $f2Route,
                'f3_typo_trigger' => $triggersF3,
                'extracted_name' => $extractedName,
                'extracted_phone' => $extractedPhone,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function extractPreviewReply(array $body): ?string
    {
        $raw = $body['choices'][0]['message']['content'] ?? null;
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $decoded = $this->chatGuard->decodeJsonContent($raw);
        if (is_array($decoded) && is_string($decoded['reply'] ?? null) && trim($decoded['reply']) !== '') {
            return trim($decoded['reply']);
        }

        return trim($raw);
    }

    /**
     * @param  callable(): int  $callback
     */
    private function safeCount(string $table, callable $callback): int
    {
        try {
            if (! Schema::hasTable($table)) {
                return 0;
            }

            return $callback();
        } catch (Throwable) {
            return 0;
        }
    }
}
