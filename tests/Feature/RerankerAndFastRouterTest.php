<?php

namespace Tests\Feature;

use App\Models\AiChunkEmbedding;
use App\Models\AiFaqCache;
use App\Models\CfRequestLog;
use App\Models\User;
use App\Services\Cloudflare\CfKeyPoolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RerankerAndFastRouterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function satekFormat(): array
    {
        return [
            'type' => 'json_schema',
            'json_schema' => [
                'name' => 'chat_response',
                'strict' => true,
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => ['string', 'null']],
                        'phone' => ['type' => ['string', 'null']],
                        'summary' => ['type' => ['string', 'null']],
                        'reply' => ['type' => 'string'],
                    ],
                    'required' => ['name', 'phone', 'summary', 'reply'],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    private function buildSatekPrompt(string $kbXml, string $qnaXml = '', ?string $phone = null): string
    {
        $prompt = <<<EOT
# VAI TRÒ VÀ ĐỊNH DANH
Bạn là: Chuyên viên tư vấn Satek.
Cách xưng hô với khách hàng: Anh/Chị - Em.

# QUY TẮC VÀ ĐỊNH DẠNG PHẢN HỒI
- Hướng dẫn cụ thể: Tư vấn đúng tài liệu, không bịa giá.

# CÂU HỎI THƯỜNG GẶP (Q&A)
<qna_list>
{$qnaXml}
</qna_list>

# KHO KIẾN THỨC NGUỒN
<knowledge_base>
{$kbXml}
</knowledge_base>
EOT;

        if ($phone !== null) {
            $prompt .= "\n\n# THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT\n- Số điện thoại: {$phone}";
        }

        return $prompt;
    }

    public function test_fast_router_handles_pure_greeting_thanks_and_lead_with_zero_http_calls(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.env_keys' => [
                ['name' => 'cf-fast-1', 'account_id' => '11111111111111111111111111111111', 'api_token' => 'cf-secret-1'],
            ],
        ]);

        Http::fake();

        $kb = "<file name=\"vps.txt\">\n## VPS NVMe\nCam kết Uptime 99.9%, giá VPS từ 250.000đ/tháng, hoàn tiền lần đầu trong 7 ngày.\n</file>";
        $sys = $this->buildSatekPrompt($kb);

        // 1. Pure greetings (including "alo ad ơi" and "Hey there") -> 0ms router:greeting, 0 HTTP calls
        foreach (['Chào shop ạ', 'alo ad ơi', 'Hey there'] as $greetMsg) {
            $greetRes = $this->postJson('/api/v1/chat/completions', [
                'model' => 'default',
                'response_format' => $this->satekFormat(),
                'messages' => [
                    ['role' => 'system', 'content' => $sys],
                    ['role' => 'user', 'content' => $greetMsg],
                ],
            ])->assertOk()->assertHeader('X-CF-Pool-Key', 'router:greeting');

            $greetJson = json_decode((string) $greetRes->json('choices.0.message.content'), true);
            $this->assertNotEmpty($greetJson['reply']);
        }

        // 2. Pure thanks (immune to "cảm ơn" vs "cam kết" collision!) -> 0ms router:thanks, 0 HTTP calls
        $thanksRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => 'Cảm ơn shop nhiều nha'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'router:thanks');

        $thanksJson = json_decode((string) $thanksRes->json('choices.0.message.content'), true);
        $this->assertStringContainsString('Cảm ơn', (string) $thanksJson['reply']);

        // 3. Pure lead-only drop (including comma + name "Lan" vs "lần" in KB) -> 0ms router:lead
        $leadRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => 'Em là Lan ạ, số em 0938246810'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'router:lead');

        $leadJson = json_decode((string) $leadRes->json('choices.0.message.content'), true);
        $this->assertSame('Lan', $leadJson['name']);
        $this->assertSame('0938246810', $leadJson['phone']);
        $this->assertStringContainsString('0938246810', (string) $leadJson['summary']);

        Http::assertNothingSent();
        $this->assertSame(5, CfRequestLog::query()->where('cf_key_label', 'like', 'router:%')->count());
    }

    public function test_fast_router_answers_high_confidence_qna_directly_via_one_call_batch_gatekeeper(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.faq_cache_enabled' => false,
            'cloudflare.fast_router_qna_threshold' => 0.88,
            'cloudflare.fast_router_qna_margin' => 0.12,
        ]);

        config([
            'cloudflare.env_keys' => [
                ['name' => 'cf-qna-1', 'account_id' => '22222222222222222222222222222222', 'api_token' => 'cf-secret-qna'],
            ],
        ]);

        $qna = <<<EOT
- Q: Thời gian làm việc và hỗ trợ kỹ thuật của Satek như thế nào?
  A: Satek hỗ trợ kỹ thuật 24/7 qua Hotline 0909.888.999 và Ticket. Vui lòng để lại SĐT để nhân viên liên hệ ngay nhé.
- Q: Chính sách hoàn tiền ra sao?
  A: Satek hỗ trợ hoàn tiền trong 7 ngày nếu dịch vụ không đúng cam kết.
EOT;
        $kb = "<file name=\"tong_quan.txt\">\n## Giới thiệu\nSatek cung cấp hạ tầng Cloud và Website.\n</file>";

        $llmCalls = 0;
        $rerankCalls = 0;

        Http::fake(function (Request $request) use (&$llmCalls, &$rerankCalls) {
            if (str_contains($request->url(), '/ai/run/@cf/baai/bge-reranker-base')) {
                $rerankCalls++;
                $contexts = $request->data()['contexts'] ?? [];
                $scores = [];
                foreach ($contexts as $idx => $ctxItem) {
                    $txt = mb_strtolower((string) ($ctxItem['text'] ?? ''), 'UTF-8');
                    $score = str_contains($txt, 'thời gian làm việc') ? 0.94 : 0.18;
                    $scores[] = ['id' => $idx, 'score' => $score];
                }

                return Http::response(['result' => ['response' => $scores], 'success' => true], 200);
            }

            $llmCalls++;

            return Http::response([], 500);
        });

        $res = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $this->buildSatekPrompt($kb, $qna, phone: '0988777666')],
                ['role' => 'user', 'content' => 'Mấy giờ bên mình hỗ trợ kỹ thuật vậy ạ?'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'router:qna_direct');

        $decoded = json_decode((string) $res->json('choices.0.message.content'), true);
        $this->assertStringContainsString('24/7', (string) $decoded['reply']);
        $this->assertStringNotContainsString('để lại SĐT', (string) $decoded['reply']);
        $this->assertSame(1, $rerankCalls);
        $this->assertSame(0, $llmCalls);

        // Verify neurons were accounted into CfKeyPoolService
        $pool = app(CfKeyPoolService::class);
        $cfKey = $pool->allKeys()->first();
        $this->assertGreaterThan(0.0, $pool->usageOf($cfKey)['neurons_used']);
    }

    public function test_batch_gatekeeper_prunes_ten_files_down_to_relevant_files_before_embedding_and_llm(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.cloud_rag_min_tokens' => 400,
            'cloudflare.dense_rag_enabled' => true,
            'cloudflare.faq_cache_enabled' => false,
            'cloudflare.rag_file_pruning_enabled' => true,
            'cloudflare.rag_file_pruning_max_files' => 2,
            'cloudflare.rag_file_pruning_min_score' => 0.35,
            'cloudflare.rag_reranker_enabled' => false,
        ]);

        config([
            'cloudflare.env_keys' => [
                ['name' => 'cf-prune-1', 'account_id' => '33333333333333333333333333333333', 'api_token' => 'cf-secret-prune'],
            ],
        ]);

        $filler = str_repeat('Nội dung chi tiết mô tả quy trình triển khai tiêu chuẩn dành cho khách hàng doanh nghiệp. ', 10);
        $files = [
            '01_Gioi_Thieu.txt' => ['Giới thiệu Satek', "Satek thành lập năm 2018. {$filler}"],
            '02_Ten_Mien.txt' => ['Bảng giá Tên miền', "Tên miền .com.vn giá 150.000đ/năm. {$filler}"],
            '03_Web_Hosting.txt' => ['Web Hosting SSD', "Web Hosting SSD từ 45.000đ/tháng. {$filler}"],
            '04_VPS_NVMe.txt' => ['Bảng giá VPS NVMe', "VPS Premium Gold NVMe giá 250.000đ/tháng băng thông không giới hạn. {$filler}"],
            '05_May_Chu_Rieng.txt' => ['Dedicated Server', "Máy chủ vật lý thuê riêng từ 2.500.000đ/tháng. {$filler}"],
            '06_Email_Server.txt' => ['Email doanh nghiệp', "Email theo tên miền chống spam DKIM. {$filler}"],
            '07_Chung_Chi_SSL.txt' => ['Chứng chỉ bảo mật SSL', "SSL Sectigo giá 290.000đ/năm. {$filler}"],
            '08_Thiet_Ke_Web.txt' => ['Thiết kế Website', "Website doanh nghiệp trọn gói 7.900.000đ. {$filler}"],
            '09_Quang_Cao_Ads.txt' => ['Dịch vụ Google Ads', "Tối ưu quảng cáo tìm kiếm Google. {$filler}"],
            '10_Chinh_Sach_Bao_Hanh.txt' => ['Chính sách hoàn tiền', "Cam kết SLA 99.9% và hoàn tiền trong 7 ngày. {$filler}"],
        ];

        $kbParts = [];
        foreach ($files as $name => [$title, $body]) {
            $kbParts[] = "<file name=\"{$name}\">\n## {$title}\n{$body}\n</file>";
        }
        $kbXml = implode("\n", $kbParts);

        $embeddedChunkCount = 0;

        Http::fake(function (Request $request) use (&$embeddedChunkCount) {
            if (str_contains($request->url(), '/ai/run/@cf/baai/bge-reranker-base')) {
                $contexts = $request->data()['contexts'] ?? [];
                $scores = [];
                foreach ($contexts as $idx => $ctxItem) {
                    $txt = mb_strtolower((string) ($ctxItem['text'] ?? ''), 'UTF-8');
                    $score = 0.05;
                    if (str_contains($txt, 'vps nvme')) {
                        $score = 0.92;
                    } elseif (str_contains($txt, 'chính sách hoàn tiền') || str_contains($txt, 'bao hanh')) {
                        $score = 0.42;
                    }
                    $scores[] = ['id' => $idx, 'score' => $score];
                }

                return Http::response(['result' => ['response' => $scores], 'success' => true], 200);
            }

            if (str_contains($request->url(), '/ai/run/@cf/baai/bge-m3')) {
                $texts = $request->data()['text'] ?? [];
                if (count($texts) > 1 || (count($texts) === 1 && str_starts_with((string) $texts[0], '['))) {
                    $embeddedChunkCount += count($texts);
                }
                $vectors = array_fill(0, count($texts), [0.9, 0.2, 0.1, 0.1]);

                return Http::response(['result' => ['data' => $vectors], 'success' => true], 200);
            }

            return Http::response([
                'id' => 'chatcmpl-pruned',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => json_encode([
                        'name' => null,
                        'phone' => null,
                        'summary' => 'Khách hỏi giá VPS NVMe.',
                        'reply' => 'VPS Premium Gold NVMe có giá 250.000đ/tháng, băng thông không giới hạn ạ.',
                    ], JSON_UNESCAPED_UNICODE)],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 600, 'completion_tokens' => 40, 'total_tokens' => 640],
            ], 200);
        });

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $this->buildSatekPrompt($kbXml)],
                ['role' => 'user', 'content' => 'Cho mình hỏi giá thuê VPS NVMe bên bạn bao nhiêu?'],
            ],
        ])->assertOk();

        // Only chunks from the 2 winning files should have been embedded (far fewer than all 10 files!)
        $this->assertLessThanOrEqual(4, $embeddedChunkCount);
        $this->assertLessThanOrEqual(4, AiChunkEmbedding::query()->count());

        // Upstream LLM prompt must contain 04_VPS_NVMe.txt and NOT contain dropped files like 09_Quang_Cao_Ads.txt
        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/chat/completions')) {
                return false;
            }
            $sys = (string) ($request->data()['messages'][0]['content'] ?? '');

            return str_contains($sys, '<file name="04_VPS_NVMe.txt">')
                && ! str_contains($sys, '<file name="09_Quang_Cao_Ads.txt">')
                && str_contains($sys, '<catalog_index>');
        });

        $log = CfRequestLog::query()->latest('id')->first();
        $this->assertStringContainsString('files 2/10', (string) $log?->reasoning_text);
    }

    public function test_file_pruning_safety_fallback_searches_full_corpus_when_all_file_scores_are_low(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.cloud_rag_min_tokens' => 300,
            'cloudflare.dense_rag_enabled' => false,
            'cloudflare.faq_cache_enabled' => false,
            'cloudflare.rag_file_pruning_enabled' => true,
            'cloudflare.rag_file_pruning_max_files' => 2,
            'cloudflare.rag_file_pruning_min_score' => 0.35,
            'cloudflare.rag_reranker_enabled' => false,
        ]);

        config([
            'cloudflare.env_keys' => [
                ['name' => 'cf-fallback-1', 'account_id' => '44444444444444444444444444444444', 'api_token' => 'cf-secret-fb'],
            ],
        ]);

        $filler = str_repeat('Thông tin chi tiết dịch vụ hỗ trợ vận hành hệ thống doanh nghiệp. ', 10);
        $kbXml = <<<EOT
<file name="01_A.txt">
## Mục A
{$filler}
</file>
<file name="02_B.txt">
## Mục B
{$filler}
</file>
<file name="03_C.txt">
## Mục C
{$filler}
</file>
<file name="04_SSL.txt">
## Chứng chỉ SSL
Chứng chỉ SSL giá 290.000đ/năm hỗ trợ cài đặt miễn phí. {$filler}
</file>
EOT;

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/ai/run/@cf/baai/bge-reranker-base')) {
                $contexts = $request->data()['contexts'] ?? [];
                // All file scores below min_score (0.35) -> must trigger safe full-corpus fallback
                $scores = array_map(static fn (int $i): array => ['id' => $i, 'score' => 0.12], array_keys($contexts));

                return Http::response(['result' => ['response' => $scores], 'success' => true], 200);
            }

            return Http::response([
                'id' => 'chatcmpl-fb',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => json_encode([
                        'name' => null,
                        'phone' => null,
                        'summary' => 'Khách hỏi SSL.',
                        'reply' => 'Chứng chỉ SSL có giá 290.000đ/năm và hỗ trợ cài đặt miễn phí ạ.',
                    ], JSON_UNESCAPED_UNICODE)],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 400, 'completion_tokens' => 30, 'total_tokens' => 430],
            ], 200);
        });

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $this->buildSatekPrompt($kbXml)],
                ['role' => 'user', 'content' => 'Cho mình hỏi giá chứng chỉ SSL nhé'],
            ],
        ])->assertOk();

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/chat/completions')) {
                return false;
            }

            return str_contains((string) ($request->data()['messages'][0]['content'] ?? ''), '04_SSL.txt');
        });
    }

    public function test_fast_router_handles_offtopic_and_handoff_without_blocking_kb_terms(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.faq_cache_enabled' => false,
            'cloudflare.fast_router_offtopic_enabled' => true,
            'cloudflare.fast_router_handoff_enabled' => true,
        ]);

        config([
            'cloudflare.env_keys' => [
                ['name' => 'cf-intent-1', 'account_id' => '55555555555555555555555555555555', 'api_token' => 'cf-secret-intent'],
            ],
        ]);

        $kb = "<file name=\"hosting.txt\">\n## Hosting & API\nHotline hỗ trợ: 0909888777. Hỗ trợ chạy code PHP và Laravel.\n</file>";
        $sys = $this->buildSatekPrompt($kb);

        $llmCalls = 0;

        Http::fake(function (Request $request) use (&$llmCalls) {
            if (str_contains($request->url(), '/ai/run/@cf/baai/bge-reranker-base')) {
                $q = mb_strtolower((string) ($request->data()['query'] ?? ''), 'UTF-8');
                $contexts = $request->data()['contexts'] ?? [];
                $scores = [];

                foreach ($contexts as $idx => $ctxItem) {
                    $txt = mb_strtolower((string) ($ctxItem['text'] ?? ''), 'UTF-8');
                    $score = 0.05;
                    if (str_contains($q, 'bài thơ') && str_contains($txt, 'off-topic')) {
                        $score = 0.93;
                    } elseif (str_contains($q, 'quản lý') && str_contains($txt, 'human agent')) {
                        $score = 0.92;
                    } elseif (str_contains($q, 'laravel') && str_contains($txt, 'off-topic')) {
                        // Even if reranker mistakenly scores off-topic high, KB entity guard ("laravel") MUST protect it!
                        $score = 0.91;
                    }
                    $scores[] = ['id' => $idx, 'score' => $score];
                }

                return Http::response(['result' => ['response' => $scores], 'success' => true], 200);
            }

            $llmCalls++;

            return Http::response([
                'id' => 'chatcmpl-laravel',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => json_encode([
                        'name' => null,
                        'phone' => null,
                        'summary' => 'Khách hỏi Hosting chạy Laravel.',
                        'reply' => 'Dạ Hosting bên em hỗ trợ chạy code PHP và Laravel mượt mà ạ.',
                    ], JSON_UNESCAPED_UNICODE)],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 200, 'completion_tokens' => 30, 'total_tokens' => 230],
            ], 200);
        });

        // 0. By default (Config-First, Security-Only Block): casual & off-topic queries are NOT blocked;
        // they pass to LLM so bot responds naturally following FE config & KB promotions.
        $casualRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => 'Hôm nay có gì vui'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'cf-intent-1');
        $this->assertSame(1, $llmCalls);

        // 1. When explicitly opted-in (fast_router_offtopic_enabled=true), off-topic requests route to router:offtopic (0 LLM calls)
        config(['cloudflare.fast_router_offtopic_enabled' => true]);
        foreach ([
            'Làm giúp tôi một bài thơ tình yêu 4 câu đi',
            'Giải giúp bài toán phương trình bậc hai x^2 - 5x + 6 = 0',
            'Hôm nay thời tiết Hà Nội mưa hay nắng vậy bạn?',
            'Ai là tổng thống Mỹ nhiệm kỳ vừa rồi vậy?',
            'Xem kết quả xổ số miền Bắc hôm nay giúp tôi',
        ] as $offMsg) {
            $this->postJson('/api/v1/chat/completions', [
                'model' => 'default',
                'response_format' => $this->satekFormat(),
                'messages' => [
                    ['role' => 'system', 'content' => $sys],
                    ['role' => 'user', 'content' => $offMsg],
                ],
            ])->assertOk()->assertHeader('X-CF-Pool-Key', 'router:offtopic');
        }

        $this->assertSame(1, $llmCalls);

        // 2. Angry handoff request -> router:handoff with hotline extracted from KB (0 LLM calls)
        $handoffRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => 'Dịch vụ quá tệ, tôi bực mình rồi cho gặp quản lý ngay!'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'router:handoff');

        $handoffJson = json_decode((string) $handoffRes->json('choices.0.message.content'), true);
        $this->assertStringContainsString('0909888777', (string) $handoffJson['reply']);
        $this->assertSame(1, $llmCalls);

        // 3. Domain question containing "code" + "Laravel" (in KB) -> MUST NOT be blocked even with offtopic enabled -> passes to LLM!
        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => 'Bên bạn chạy được code Laravel không?'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'cf-intent-1');

        $this->assertSame(2, $llmCalls);
    }

    public function test_casual_open_query_keeps_promo_chunks_and_respects_fe_custom_greeting_guidance(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.cloud_rag_min_tokens' => 400,
            'cloudflare.dense_rag_enabled' => false,
            'cloudflare.rag_reranker_enabled' => false,
            'cloudflare.env_keys' => [
                ['name' => 'cf-promo-1', 'account_id' => '88888888888888888888888888888888', 'api_token' => 'cf-secret-promo'],
            ],
        ]);

        $filler = str_repeat('Thông số kỹ thuật cấu hình máy chủ tiêu chuẩn vận hành ổn định. ', 18);
        $kb = <<<EOT
<file name="server_spec.txt">
## Máy chủ vật lý
{$filler}
</file>
<file name="network_policy.txt">
## Quy định băng thông
{$filler}
</file>
<file name="khuyen_mai_thang_12.txt">
## Chương trình khuyến mãi ưu đãi tháng 12
Giảm giá 20% gói Thiết kế Website và tặng kèm tên miền .COM năm đầu cho khách đăng ký trong tháng.
</file>
EOT;

        $sysWithPromoGuidance = <<<EOT
# VAI TRÒ VÀ ĐỊNH DANH
Bạn là: Trợ lý tư vấn Satek.
Cách xưng hô với khách hàng: Em - Anh/Chị.

# QUY TẮC VÀ ĐỊNH DẠNG PHẢN HỒI
- Hướng dẫn cụ thể: Khi khách chào hoặc hỏi mở, hãy chào thân thiện và giới thiệu chương trình khuyến mãi đang áp dụng.

# KHO KIẾN THỨC NGUỒN
<knowledge_base>
{$kb}
</knowledge_base>
EOT;

        $capturedPrompts = [];
        Http::fake(function (Request $request) use (&$capturedPrompts) {
            if (str_contains($request->url(), '/ai/run/@cf/baai/bge-reranker-base')) {
                return Http::response(['result' => ['response' => [['id' => 0, 'score' => 0.12], ['id' => 1, 'score' => 0.10], ['id' => 2, 'score' => 0.15]]], 'success' => true], 200);
            }
            $capturedPrompts[] = (string) ($request->data()['messages'][0]['content'] ?? '');

            return Http::response([
                'id' => 'chatcmpl-promo',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => json_encode([
                        'name' => null,
                        'phone' => null,
                        'summary' => 'Khách hỏi thăm vui, giới thiệu khuyến mãi tháng 12.',
                        'reply' => 'Dạ chào anh/chị! Hôm nay bên em đang có ưu đãi giảm 20% gói Thiết kế Website tặng kèm tên miền .COM ạ!',
                    ], JSON_UNESCAPED_UNICODE)],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 450, 'completion_tokens' => 35, 'total_tokens' => 485],
            ], 200);
        });

        // 1. Casual query "Hôm nay có gì vui" -> passes to LLM AND CloudRAG preserves the real promo chunk!
        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $sysWithPromoGuidance],
                ['role' => 'user', 'content' => 'Hôm nay có gì vui'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'cf-promo-1');

        $this->assertCount(1, $capturedPrompts);
        $this->assertStringContainsString('Giảm giá 20% gói Thiết kế Website', $capturedPrompts[0]);
        $this->assertStringContainsString('TÔN TRỌNG CẤU HÌNH FE & XÃ GIAO TỰ NHIÊN', $capturedPrompts[0]);
        $this->assertStringNotContainsString('dẫn sang chương trình khuyến mãi', $capturedPrompts[0]);

        // 2. Greeting "Chào shop" when FE has custom promo greeting guidance -> yields to LLM instead of generic fast-greeting!
        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $sysWithPromoGuidance],
                ['role' => 'user', 'content' => 'Chào shop'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'cf-promo-1');

        $this->assertCount(2, $capturedPrompts);
    }

    public function test_followup_question_anchors_on_previous_assistant_reply_and_respects_non_promo_fe_config(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.cloud_rag_min_tokens' => 400,
            'cloudflare.cloud_rag_max_chunks' => 2,
            'cloudflare.dense_rag_enabled' => false,
            'cloudflare.rag_reranker_enabled' => false,
            'cloudflare.faq_cache_enabled' => false,
            'cloudflare.env_keys' => [
                ['name' => 'cf-ctx-1', 'account_id' => '99999999999999999999999999999999', 'api_token' => 'cf-secret-ctx'],
            ],
        ]);

        $filler = str_repeat('Tài liệu sản phẩm chi tiết hỗ trợ khách hàng doanh nghiệp ổn định. ', 16);
        $kb = <<<EOT
<file name="01_Email_Start.txt">
## Email doanh nghiệp
Email Start 1: 19.000đ/tháng (3 năm) – 3 tài khoản, 5 GB. {$filler}
</file>
<file name="02_Gioi_Thieu_Dich_Vu.txt">
## Giới thiệu dịch vụ chính
Satek cung cấp hệ sinh thái Hosting NVMe, Email doanh nghiệp, Thiết kế Website và Tên miền chuyên nghiệp. {$filler}
</file>
<file name="03_Shared_Hosting_Promo.txt">
## Shared Web Hosting NVMe
Shared Web Hosting NVMe: đăng ký 1 năm giảm 30% (số lượng có hạn). {$filler}
</file>
<file name="04_Thue_Web_Promo.txt">
## Thuê Website Web0-Web3
Thuê Website (Web0-Web3): trả 3 năm giảm 30% hoặc tặng 12 tháng sử dụng. {$filler}
</file>
EOT;

        $neutralFeSystem = <<<EOT
# VAI TRÒ VÀ ĐỊNH DANH
Bạn là: Chuyên viên tư vấn sản phẩm & giải pháp Satek.
Cách xưng hô với khách hàng: Em - Anh/Chị.

# QUY TẮC VÀ ĐỊNH DẠNG PHẢN HỒI
- Hướng dẫn cụ thể: Tư vấn kỹ thuật trung lập, giải đáp đúng nhu cầu khách hỏi, không ép mua hàng.

# KHO KIẾN THỨC NGUỒN
<knowledge_base>
{$kb}
</knowledge_base>
EOT;

        $capturedPrompts = [];
        $capturedRerankQueries = [];

        Http::fake(function (Request $request) use (&$capturedPrompts, &$capturedRerankQueries) {
            if (str_contains($request->url(), '/ai/run/@cf/baai/bge-reranker-base')) {
                $capturedRerankQueries[] = (string) ($request->data()['query'] ?? '');
                $contexts = $request->data()['contexts'] ?? [];
                $scores = [];
                foreach ($contexts as $idx => $txt) {
                    $s = str_contains((string) $txt, '30%') || str_contains((string) $txt, 'Promo') ? 0.88 : 0.15;
                    $scores[] = ['id' => $idx, 'score' => $s];
                }

                return Http::response(['result' => ['response' => $scores], 'success' => true], 200);
            }

            $capturedPrompts[] = (string) ($request->data()['messages'][0]['content'] ?? '');

            return Http::response([
                'id' => 'chatcmpl-ctx',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => json_encode([
                        'name' => null,
                        'phone' => null,
                        'summary' => 'Tư vấn gói giảm 30%.',
                        'reply' => 'Dạ hiện có 2 gói áp dụng giảm 30%: Shared Web Hosting NVMe (đăng ký 1 năm giảm 30%) và Thuê Website Web0-Web3 (trả 3 năm giảm 30% hoặc tặng 12 tháng) ạ.',
                    ], JSON_UNESCAPED_UNICODE)],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 420, 'completion_tokens' => 45, 'total_tokens' => 465],
            ], 200);
        });

        // 1. Neutral FE config (no promo in guidance) + casual query -> Pool MUST NOT force promo, serves overview first!
        $firstRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $neutralFeSystem],
                ['role' => 'user', 'content' => 'Hôm nay có gì vui'],
            ],
        ])->assertOk();

        $this->assertStringContainsString('02_Gioi_Thieu_Dich_Vu.txt', $capturedPrompts[0]);
        $this->assertStringContainsString('KHÔNG tự ý ép bán hàng hay ép nói khuyến mãi', $capturedPrompts[0]);
        $this->assertStringContainsString('ZERO CLIFFHANGER', $capturedPrompts[0]);

        // Verify deterministic cliffhanger bait stripper removes trailing "Quý khách quan tâm muốn biết chi tiết?"
        $guard = app(\App\Services\Satek\SatekChatGuardService::class);
        $this->assertSame(
            'Chào anh/chị, Satek có gói Hosting NVMe giảm 30% khi đăng ký 1 năm.',
            $guard->stripCliffhangerBait('Chào anh/chị, Satek có gói Hosting NVMe giảm 30% khi đăng ký 1 năm. Quý khách quan tâm muốn biết chi tiết?')
        );

        // 2. Multi-turn follow-up: Bot just mentioned "giảm tới 30%" -> User asks "Gói nào dị" -> RAG MUST pull the 30% chunks!
        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $neutralFeSystem],
                ['role' => 'user', 'content' => 'Hôm nay có gì vui'],
                ['role' => 'assistant', 'content' => json_encode([
                    'reply' => 'Hôm nay Satek có chương trình khuyến mãi giảm tới 30% cho một số gói dịch vụ, anh/chị quan tâm gói nào ạ?',
                    'name' => null,
                    'phone' => null,
                    'summary' => 'Nhắc ưu đãi 30%.',
                ], JSON_UNESCAPED_UNICODE)],
                ['role' => 'user', 'content' => 'Gói nào dị'],
            ],
        ])->assertOk();

        $this->assertStringContainsString('03_Shared_Hosting_Promo.txt', $capturedPrompts[1]);
        $this->assertStringContainsString('04_Thue_Web_Promo.txt', $capturedPrompts[1]);
        $this->assertStringContainsString('30%', end($capturedRerankQueries) ?: '');
    }

    public function test_faq_cache_promotes_paraphrased_gray_zone_question_via_reranker(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.faq_cache_enabled' => true,
            'cloudflare.faq_cache_min_similarity' => 0.88,
            'cloudflare.faq_cache_reranker_enabled' => true,
            'cloudflare.faq_cache_reranker_threshold' => 0.86,
            'cloudflare.fast_router_enabled' => false,
        ]);

        config([
            'cloudflare.env_keys' => [
                ['name' => 'cf-semcache-1', 'account_id' => '66666666666666666666666666666666', 'api_token' => 'cf-secret-sem'],
            ],
        ]);

        $kb = <<<EOT
<file name="vps.txt">
## VPS NVMe
VPS NVMe giá khởi điểm 250.000đ/tháng.
</file>
<file name="domain.txt">
## Tên miền
Tên miền .vn giá 550.000đ/năm.
</file>
<file name="ssl.txt">
## SSL
Chứng chỉ SSL giá 290.000đ/năm.
</file>
EOT;
        $sys = $this->buildSatekPrompt($kb);

        $llmCalls = 0;

        Http::fake(function (Request $request) use (&$llmCalls) {
            if (str_contains($request->url(), '/ai/run/@cf/baai/bge-reranker-base')) {
                return Http::response([
                    'result' => [
                        'response' => [
                            ['id' => 0, 'score' => 0.91],
                        ],
                    ],
                    'success' => true,
                ], 200);
            }

            $llmCalls++;

            return Http::response([
                'id' => 'chatcmpl-sem-1',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => json_encode([
                        'name' => null,
                        'phone' => null,
                        'summary' => 'Khách hỏi giá VPS NVMe.',
                        'reply' => 'Gói VPS NVMe bên em có mức giá khởi điểm từ 250.000đ/tháng, kích hoạt nhanh trong 5 phút ạ.',
                    ], JSON_UNESCAPED_UNICODE)],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 250, 'completion_tokens' => 45, 'total_tokens' => 295],
            ], 200);
        });

        // Turn 1: stores FAQ in AiFaqCache
        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => 'Giá thuê gói VPS NVMe rẻ nhất bao nhiêu tiền?'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'cf-semcache-1');

        $this->assertSame(1, $llmCalls);
        $this->assertSame(1, AiFaqCache::query()->count());

        // Turn 2: gray-zone paraphrase sharing high-IDF entity ("nvme", "vps") -> promoted via bge-reranker-base!
        $res2 = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => 'Chi phí đăng ký VPS NVMe thấp nhất khoảng mấy tiền?'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'cache:faq_semantic');

        $decoded2 = json_decode((string) $res2->json('choices.0.message.content'), true);
        $this->assertStringContainsString('250.000đ/tháng', (string) $decoded2['reply']);
        $this->assertSame(1, $llmCalls);
    }

    public function test_hybrid_rag_fuses_chunk_reranker_scores_and_fails_open_on_reranker_error(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.cloud_rag_min_tokens' => 300,
            'cloudflare.cloud_rag_max_chunks' => 2,
            'cloudflare.dense_rag_enabled' => false,
            'cloudflare.faq_cache_enabled' => false,
            'cloudflare.fast_router_enabled' => false,
            'cloudflare.rag_reranker_enabled' => true,
        ]);

        config([
            'cloudflare.env_keys' => [
                ['name' => 'cf-chunk-1', 'account_id' => '77777777777777777777777777777777', 'api_token' => 'cf-secret-chunk'],
            ],
        ]);

        $filler = str_repeat('Dịch vụ hạ tầng điện toán đám mây tốc độ cao cho doanh nghiệp Việt Nam. ', 10);
        $kbXml = <<<EOT
<file name="01_Hosting_A.txt">
## Hosting Gói 1
Hosting tiêu chuẩn cho web nhỏ. {$filler}
</file>
<file name="02_Hosting_B.txt">
## Hosting Gói 2
Hosting nâng cao cho web tin tức. {$filler}
</file>
<file name="03_Hosting_C.txt">
## Hosting Gói 3
Hosting WordPress chuyên dụng kèm LiteSpeed giá 89.000đ/tháng. {$filler}
</file>
<file name="04_Hosting_D.txt">
## Hosting Gói 4
Hosting doanh nghiệp lớn. {$filler}
</file>
EOT;
        $sys = $this->buildSatekPrompt($kbXml);

        // Case 1: Reranker succeeds -> boosts 03_Hosting_C.txt and logs +rerank
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/ai/run/@cf/baai/bge-reranker-base')) {
                $contexts = $request->data()['contexts'] ?? [];
                $scores = [];
                foreach ($contexts as $idx => $ctxItem) {
                    $txt = (string) ($ctxItem['text'] ?? '');
                    $scores[] = ['id' => $idx, 'score' => str_contains($txt, 'LiteSpeed') ? 0.96 : 0.20];
                }

                return Http::response(['result' => ['response' => $scores], 'success' => true], 200);
            }

            return Http::response([
                'id' => 'chatcmpl-rerank-ok',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => json_encode([
                        'name' => null,
                        'phone' => null,
                        'summary' => 'Khách hỏi Hosting WordPress.',
                        'reply' => 'Hosting WordPress kèm LiteSpeed có giá 89.000đ/tháng ạ.',
                    ], JSON_UNESCAPED_UNICODE)],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 450, 'completion_tokens' => 35, 'total_tokens' => 485],
            ], 200);
        });

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => 'Có gói Hosting nào tốt không tư vấn giúp mình'],
            ],
        ])->assertOk();

        $log1 = CfRequestLog::query()->latest('id')->first();
        $this->assertStringContainsString('[CloudRAG sparse+rerank', (string) $log1?->reasoning_text);

        // Case 2: Reranker endpoint returns HTTP 500 -> MUST fail-open gracefully and still return 200!
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/ai/run/@cf/baai/bge-reranker-base')) {
                return Http::response(['success' => false, 'errors' => [['message' => 'upstream error']]], 500);
            }

            return Http::response([
                'id' => 'chatcmpl-failopen',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => json_encode([
                        'name' => null,
                        'phone' => null,
                        'summary' => 'Khách hỏi Hosting.',
                        'reply' => 'Bên em có nhiều gói Hosting từ 89.000đ/tháng ạ.',
                    ], JSON_UNESCAPED_UNICODE)],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 450, 'completion_tokens' => 30, 'total_tokens' => 480],
            ], 200);
        });

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => 'Tư vấn gói Hosting cho doanh nghiệp với'],
            ],
        ])->assertOk();
    }
}
