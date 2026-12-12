<?php

namespace Tests\Feature;

use App\Models\AiFaqCache;
use App\Models\CfKey;
use App\Models\CfRequestLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SatekGatewayOptimizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function satekResponseFormat(): array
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

    private function buildSatekSystemPrompt(?string $phone = null, ?string $name = null, ?string $summary = null, ?string $kbContent = null): string
    {
        $kb = $kbContent ?? "<file name=\"satek.txt\">\n## Email Doanh Nghiep\nSatek cung cap 6 goi Email Server dung luong lon, bao mat cao.\n## Thiet Ke Website\nLanding Page 900.000d, Website gioi thieu 7.900.000d.\n</file>";

        $prompt = <<<EOT
# VAI TRÒ VÀ ĐỊNH DANH
Bạn là: Chuyên viên tư vấn Satek.
Cách xưng hô với khách hàng: Bạn - Mình.

# QUY TẮC VÀ ĐỊNH DẠNG PHẢN HỒI
- Hướng dẫn cụ thể: Chủ động xin thông tin liên hệ khi khách cần báo giá chi tiết.

# CÂU HỎI THƯỜNG GẶP (Q&A)
<qna_list>
- Q: Các dịch vụ của Satek là gì?
  A: Satek cung cấp Tên miền, Email doanh nghiệp, Thiết kế Website, VPS/Hosting và SSL.
</qna_list>

# KHO KIẾN THỨC NGUỒN
<knowledge_base>
{$kb}
</knowledge_base>
EOT;

        $known = [];
        if ($name !== null) {
            $known[] = "- Tên khách hàng: {$name}";
        }
        if ($phone !== null) {
            $known[] = "- Số điện thoại: {$phone}";
        }
        if ($known !== []) {
            $prompt .= "\n\n# THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT\n".implode("\n", $known);
        }

        if ($summary !== null) {
            $prompt .= "\n\n# TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ\n{$summary}";
        }

        return $prompt;
    }

    public function test_chat_146_guard_strips_repeated_phone_ask_in_history_and_reply_and_preserves_summary(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        CfKey::create([
            'name' => 'cf-guard-1',
            'account_id' => '11111111111111111111111111111111',
            'api_token' => 'cf-secret-guard',
            'is_active' => true,
        ]);

        // Simulate upstream model ignoring system prompt and still appending phone ask CTA + forgetting phone in summary
        $leakedJson = json_encode([
            'name' => null,
            'phone' => null,
            'summary' => 'Khách hàng hỏi về dịch vụ Email doanh nghiệp của Satek.',
            'reply' => "**Dịch vụ Email doanh nghiệp** của Satek cung cấp 6 gói Email Server với dung lượng và bảo mật đa dạng.\n\nVui lòng để lại **Họ tên + SĐT hoặc Email** để chúng tôi gửi báo giá chi tiết và tư vấn gói phù hợp nhất.",
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-guard-146',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => $leakedJson],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 400, 'completion_tokens' => 120, 'total_tokens' => 520],
            ], 200),
        ]);

        $response = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekResponseFormat(),
            'messages' => [
                [
                    'role' => 'system',
                    'content' => $this->buildSatekSystemPrompt(phone: '0988434937', name: null, summary: 'Khách hỏi thiết kế web.'),
                ],
                ['role' => 'user', 'content' => 'tư vấn cho tôi đi nè'],
                [
                    'role' => 'assistant',
                    'content' => "**Website doanh nghiệp** gồm Trang chủ, Giới thiệu, Liên hệ.\n\nVui lòng để lại **Họ tên + SĐT hoặc Email** để chúng tôi gửi báo giá chi tiết.",
                ],
                ['role' => 'user', 'content' => 'email thì sao'],
            ],
        ])->assertOk();

        // 1. Upstream request had old assistant CTA stripped and OVERRIDE injected
        Http::assertSent(function (Request $request): bool {
            $msgs = $request->data()['messages'] ?? [];
            $system = (string) ($msgs[0]['content'] ?? '');
            $assistantHistory = (string) ($msgs[2]['content'] ?? '');

            return str_contains($system, 'KHÁCH HÀNG ĐÃ CUNG CẤP SỐ ĐIỆN THOẠI: "0988434937"')
                && str_contains($system, 'TUYỆT ĐỐI KHÔNG xin lại SĐT')
                && ! str_contains($assistantHistory, 'Vui lòng để lại **Họ tên + SĐT hoặc Email**');
        });

        // 2. Final JSON returned to Satek BE has CTA stripped from reply and phone preserved in summary
        $content = json_decode((string) $response->json('choices.0.message.content'), true);
        $this->assertIsArray($content);
        $this->assertStringContainsString('Dịch vụ Email doanh nghiệp', $content['reply']);
        $this->assertStringNotContainsString('SĐT hoặc Email', $content['reply']);
        $this->assertStringContainsString('0988434937', $content['summary']);
    }

    public function test_guard_backfills_missed_name_and_phone_extraction_and_enforces_english_directive(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        CfKey::create([
            'name' => 'cf-guard-2',
            'account_id' => '22222222222222222222222222222222',
            'api_token' => 'cf-secret-guard-2',
            'is_active' => true,
        ]);

        // Test 1: Backfill missed name + phone when upstream returns null
        $upstreamJson = json_encode([
            'name' => null,
            'phone' => null,
            'summary' => 'Khách muốn tư vấn website.',
            'reply' => 'Cảm ơn anh Hùng đã cung cấp thông tin, bên em đã ghi nhận và sẽ liên hệ sớm ạ.',
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            '*/chat/completions' => Http::sequence()
                ->push([
                    'id' => 'chatcmpl-lead',
                    'object' => 'chat.completion',
                    'created' => time(),
                    'model' => '@cf/openai/gpt-oss-120b',
                    'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $upstreamJson], 'finish_reason' => 'stop']],
                    'usage' => ['prompt_tokens' => 200, 'completion_tokens' => 50, 'total_tokens' => 250],
                ], 200)
                ->push([
                    'id' => 'chatcmpl-en',
                    'object' => 'chat.completion',
                    'created' => time(),
                    'model' => '@cf/openai/gpt-oss-120b',
                    'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => json_encode([
                        'name' => null,
                        'phone' => null,
                        'summary' => 'Customer asks about real estate website.',
                        'reply' => "Our real estate website packages start from 7.9M VND.\n\nPlease share your **full name and phone number or email** so we can send a quote.",
                    ])], 'finish_reason' => 'stop']],
                    'usage' => ['prompt_tokens' => 200, 'completion_tokens' => 60, 'total_tokens' => 260],
                ], 200),
            '*/ai/run/@cf/baai/bge-reranker-base' => Http::response(['result' => ['response' => []], 'success' => true], 200),
        ]);

        $res1 = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekResponseFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $this->buildSatekSystemPrompt()],
                ['role' => 'user', 'content' => 'Mình tên Hùng, sđt 0988434937 cần tư vấn web'],
            ],
        ])->assertOk();

        $decoded1 = json_decode((string) $res1->json('choices.0.message.content'), true);
        $this->assertSame('Hùng', $decoded1['name']);
        $this->assertSame('0988434937', $decoded1['phone']);
        $this->assertStringContainsString('0988434937', $decoded1['summary']);

        // Test 2: English user query injects strict English language directive + strips English phone ask when phone known
        $res2 = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekResponseFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $this->buildSatekSystemPrompt(phone: '0988434937')],
                ['role' => 'user', 'content' => 'I want to build a real estate website.'],
            ],
        ])->assertOk();

        $decoded2 = json_decode((string) $res2->json('choices.0.message.content'), true);
        $this->assertStringContainsString('real estate website', $decoded2['reply']);
        $this->assertStringNotContainsString('phone number or email', $decoded2['reply']);

        Http::assertSent(function (Request $request): bool {
            $msgs = $request->data()['messages'] ?? [];
            $system = (string) ($msgs[0]['content'] ?? '');
            $lastUser = (string) ($msgs[count($msgs) - 1]['content'] ?? '');

            return $lastUser === 'I want to build a real estate website.'
                && str_contains($system, 'BẮT BUỘC trả lời 100% bằng tiếng Anh');
        });
    }

    public function test_cloud_rag_compresses_15k_token_satek_kb_and_unlocks_groq_pool(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.pool_strategy' => 'groq_first',
            'cloudflare.groq_max_input_tokens_per_call' => 4500,
            'cloudflare.cloud_rag_min_tokens' => 3500,
            'cloudflare.env_keys' => [
                ['provider' => 'groq', 'name' => 'GROQ1', 'account_id' => 'groq', 'api_token' => 'gsk_test_groq_key_123'],
                ['provider' => 'cloudflare', 'name' => 'KEY1', 'account_id' => '33333333333333333333333333333333', 'api_token' => 'cf-token-333'],
            ],
        ]);

        // Build a huge > 15,000-token knowledge base across multiple services
        $fillerHosting = str_repeat("Gói Web Hosting NVMe tốc độ cao backup tự động hàng ngày miễn phí SSL cho doanh nghiệp. ", 180);
        $fillerVps = str_repeat("Gói VPS Premium Gold CPU Xeon Platinum băng thông không giới hạn uptime 99.9%. ", 180);
        $fillerAds = str_repeat("Dịch vụ chạy quảng cáo Google Ads tối ưu chuyển đổi minh bạch ngân sách hàng tuần. ", 180);
        $bigKb = <<<EOT
<file name="hosting.txt">
## Web Hosting NVMe
{$fillerHosting}
</file>

<file name="vps.txt">
## VPS Premium Gold
{$fillerVps}
</file>

<file name="email.txt">
## Email Doanh Nghiệp Satek
Dịch vụ Email doanh nghiệp Satek có 6 gói Email Server từ 5GB đến 500GB, chống spam, hỗ trợ DKIM/SPF/DMARC, ưu đãi 3 năm.
</file>

<file name="ads.txt">
## Quảng Cáo Google Ads
{$fillerAds}
</file>
EOT;

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-groq-rag',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => 'openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => json_encode([
                        'name' => null,
                        'phone' => null,
                        'summary' => 'Khách hỏi Email doanh nghiệp.',
                        'reply' => 'Satek cung cấp 6 gói Email Server từ 5GB đến 500GB, hỗ trợ DKIM/SPF/DMARC.',
                    ], JSON_UNESCAPED_UNICODE)],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 1100, 'completion_tokens' => 60, 'total_tokens' => 1160],
            ], 200),
        ]);

        $response = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekResponseFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $this->buildSatekSystemPrompt(kbContent: $bigKb)],
                ['role' => 'user', 'content' => 'Cho tôi hỏi thông tin chi tiết về dịch vụ Email doanh nghiệp của Satek'],
            ],
        ]);

        // Must have been compressed below 4500 tokens and routed straight to GROQ1!
        $response->assertOk()->assertHeader('X-CF-Pool-Key', 'GROQ1');

        Http::assertSent(function (Request $request): bool {
            $systemSent = (string) ($request->data()['messages'][0]['content'] ?? '');
            $sentTokens = (int) ceil(mb_strlen($systemSent, 'UTF-8') / 3.5);

            return str_starts_with($request->url(), 'https://api.groq.com/')
                && $sentTokens < 4500
                && str_contains($systemSent, '<catalog_index>')
                && str_contains($systemSent, 'Email Server từ 5GB đến 500GB');
        });

        $log = CfRequestLog::query()->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('[CloudRAG', (string) $log->reasoning_text);
    }

    public function test_faq_cache_hits_on_similar_stateless_question_skips_contextual_and_invalidates_on_kb_change(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        CfKey::create([
            'name' => 'cf-faq-1',
            'account_id' => '44444444444444444444444444444444',
            'api_token' => 'cf-secret-faq',
            'is_active' => true,
        ]);

        $upstreamCalls = 0;
        Http::fake(function (Request $request) use (&$upstreamCalls) {
            if (str_contains($request->url(), '/ai/run/@cf/baai/bge-reranker-base')) {
                return Http::response(['result' => ['response' => []], 'success' => true], 200);
            }

            $upstreamCalls++;

            return Http::response([
                'id' => 'chatcmpl-faq-'.$upstreamCalls,
                'object' => 'chat.completion',
                'created' => time(),
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => json_encode([
                        'name' => null,
                        'phone' => null,
                        'summary' => 'Khách hỏi dịch vụ Satek.',
                        'reply' => "**Dịch vụ Satek** gồm: Tên miền, Email doanh nghiệp, Thiết kế Website, VPS/Hosting và chứng chỉ SSL.\n\nVui lòng để lại **Họ tên + SĐT hoặc Email** để nhận báo giá chi tiết.",
                    ], JSON_UNESCAPED_UNICODE)],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 80, 'total_tokens' => 380],
            ], 200);
        });

        // Turn 1 (Customer A, no phone): MISS -> calls upstream (1), stores clean reply (CTA stripped) in ai_faq_caches
        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekResponseFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $this->buildSatekSystemPrompt()],
                ['role' => 'user', 'content' => 'Các dịch vụ của Satek là gì?'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'cf-faq-1');

        $this->assertSame(1, $upstreamCalls);
        $this->assertSame(1, AiFaqCache::query()->count());
        $this->assertStringNotContainsString('SĐT hoặc Email', (string) AiFaqCache::query()->first()->reply_clean);

        // Turn 2 (Customer B with phone 0988434937, polite paraphrase): HIT cache -> 0 upstream calls!
        $hitRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekResponseFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $this->buildSatekSystemPrompt(phone: '0988434937', name: 'Anh Hùng')],
                ['role' => 'user', 'content' => 'Cho hỏi các dịch vụ của satek là gì ạ'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'cache:faq');

        $this->assertSame(1, $upstreamCalls);
        $hitJson = json_decode((string) $hitRes->json('choices.0.message.content'), true);
        $this->assertStringContainsString('Dịch vụ Satek', $hitJson['reply']);
        $this->assertStringNotContainsString('SĐT hoặc Email', $hitJson['reply']);
        $this->assertStringContainsString('0988434937', $hitJson['summary']);
        $this->assertSame(1, AiFaqCache::query()->first()->hit_count);

        // Turn 3 (Contextual follow-up "email thì sao"): MUST bypass FAQ cache and call upstream (2)
        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekResponseFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $this->buildSatekSystemPrompt(phone: '0988434937')],
                ['role' => 'user', 'content' => 'email thì sao'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'cf-faq-1');

        $this->assertSame(2, $upstreamCalls);

        // Turn 4 (KB updated by customer on CRM): kb_hash changes -> auto-invalidates old cache, calls upstream (3)
        $updatedKb = "<file name=\"satek.txt\">\n## Dich Vu Moi 2027\nSatek bo sung goi Cloud AI Enterprise.\n</file>";
        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'response_format' => $this->satekResponseFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $this->buildSatekSystemPrompt(kbContent: $updatedKb)],
                ['role' => 'user', 'content' => 'Các dịch vụ của Satek là gì?'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'cf-faq-1');

        $this->assertSame(3, $upstreamCalls);
    }

    public function test_model_reasoning_effort_suffix_overrides_default_effort(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        CfKey::create([
            'name' => 'cf-suffix-1',
            'account_id' => '55555555555555555555555555555555',
            'api_token' => 'cf-secret-suffix',
            'is_active' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-suffix',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'OK'], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15],
            ], 200),
        ]);

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'default:medium',
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ])->assertOk();

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'gpt-oss-120b:high',
            'messages' => [['role' => 'user', 'content' => 'Hello again']],
        ])->assertOk();

        Http::assertSent(fn (Request $request): bool => ($request->data()['model'] ?? '') === '@cf/openai/gpt-oss-120b'
            && ($request->data()['reasoning_effort'] ?? '') === 'medium'
            && ($request->data()['messages'][0]['content'] ?? '') === 'Hello');

        Http::assertSent(fn (Request $request): bool => ($request->data()['model'] ?? '') === '@cf/openai/gpt-oss-120b'
            && ($request->data()['reasoning_effort'] ?? '') === 'high'
            && ($request->data()['messages'][0]['content'] ?? '') === 'Hello again');
    }
}
