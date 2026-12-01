<?php

namespace Tests\Feature;

use App\Models\CfKey;
use App\Models\User;
use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\LocalAi\LocalAiSettingsService;
use App\Services\LocalAi\LocalLlamaEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LocalModelGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_only_strategy_intercepts_default_model_and_answers_satek_crm_contract_without_upstream_calls(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.pool_strategy' => 'local_only',
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
            ],
        ]);

        Http::fake();

        $systemPrompt = <<<'EOT'
# VAI TRÒ VÀ ĐỊNH DANH
Bạn là: Chuyên viên tư vấn Satek.
Cách xưng hô với khách hàng: Em - Anh/Chị

# HÀNH VI KHI KHÔNG TÌM THẤY DỮ LIỆU
- Nếu không tìm thấy thông tin phù hợp, hãy thông báo lịch sự rằng vấn đề đã được ghi nhận và yêu cầu khách hàng chờ nhân viên hỗ trợ liên hệ lại.

# CÂU HỎI THƯỜNG GẶP (Q&A)
<qna_list>
- Q: Giá gói thiết kế website chuẩn SEO bao nhiêu?
  A: Gói thiết kế website chuẩn SEO bên Satek hiện có giá từ 4.900.000đ trọn gói năm đầu (tặng tên miền và hosting NVMe).
</qna_list>

# KHO KIẾN THỨC NGUỒN
<knowledge_base>
<file name="satek-crm.txt">
## Giải pháp Satek CRM
Satek CRM giúp quản lý khách hàng đa kênh, tự động chăm sóc lead và tích hợp chatbot AI trên website.
</file>
</knowledge_base>
EOT;

        $response = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'temperature' => 0.2,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                [
                    'role' => 'user',
                    'content' => [
                        ['type' => 'text', 'text' => 'Chào shop, mình tên Nguyễn Văn Hùng sđt 0912.345.678, chi phi lam website chuan seo ben ban the nao?'],
                    ],
                ],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'chat_response',
                    'strict' => true,
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'reply' => ['type' => 'string'],
                            'name' => ['type' => ['string', 'null']],
                            'phone' => ['type' => ['string', 'null']],
                            'summary' => ['type' => ['string', 'null']],
                        ],
                        'required' => ['reply', 'name', 'phone', 'summary'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
        ]);

        $response->assertOk()
            ->assertHeader('X-CF-Pool-Key', 'local:php_rag')
            ->assertJsonPath('model', 'vitrasau-local');

        Http::assertNothingSent();

        $rawContent = (string) $response->json('choices.0.message.content');
        $parsed = json_decode($rawContent, true);

        $this->assertIsArray($parsed);
        $this->assertStringContainsString('4.900.000đ', $parsed['reply']);
        $this->assertSame('Nguyễn Văn Hùng', $parsed['name']);
        $this->assertSame('0912345678', $parsed['phone']);
        $this->assertNotEmpty($parsed['summary']);
        $this->assertGreaterThan(0, (int) $response->json('usage.total_tokens'));

        $this->assertDatabaseHas('cf_request_logs', [
            'cf_key_label' => 'local:php_rag',
            'model' => 'vitrasau-local',
            'status_code' => 200,
        ]);
    }

    public function test_local_engine_handles_knowledge_base_fallback_and_non_lead_questions_cleanly(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config(['cloudflare.pool_strategy' => 'local_only']);

        $systemPrompt = <<<'EOT'
# VAI TRÒ VÀ ĐỊNH DANH
Bạn là: Trợ lý Satek.
Cách xưng hô với khách hàng: Em - Anh/Chị

# HÀNH VI KHI KHÔNG TÌM THẤY DỮ LIỆU
- Nếu không tìm thấy thông tin phù hợp, hãy thông báo lịch sự rằng vấn đề đã được ghi nhận và yêu cầu khách hàng chờ nhân viên hỗ trợ liên hệ lại.

# KHO KIẾN THỨC NGUỒN
<knowledge_base>
<file name="guide.md">
## Bảo hành trọn đời
Hệ thống website được bảo hành kỹ thuật trọn đời và hỗ trợ backup dữ liệu hằng ngày.
</file>
</knowledge_base>
EOT;

        // Knowledge base match without false-positive name extraction
        $kbRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => 'Chính sách bảo hành website bên bạn là gì vậy?'],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'chat_response',
                    'strict' => true,
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'reply' => ['type' => 'string'],
                            'name' => ['type' => ['string', 'null']],
                            'phone' => ['type' => ['string', 'null']],
                            'summary' => ['type' => ['string', 'null']],
                        ],
                    ],
                ],
            ],
        ])->assertOk();

        $kbJson = json_decode((string) $kbRes->json('choices.0.message.content'), true);
        $this->assertStringContainsString('bảo hành kỹ thuật trọn đời', $kbJson['reply']);
        $this->assertNull($kbJson['name']);
        $this->assertNull($kbJson['phone']);

        // Unmatched question respects staff fallback rule
        $fallbackRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => 'Bên bạn có cho thuê máy xúc công trình ở Đà Lạt không?'],
            ],
            'response_format' => ['type' => 'json_object'],
        ])->assertOk();

        $fallbackJson = json_decode((string) $fallbackRes->json('choices.0.message.content'), true);
        $this->assertStringContainsString('nhân viên hỗ trợ', $fallbackJson['reply']);
    }

    public function test_smart_balance_fallback_rescues_exhausted_or_empty_pool_with_local_model(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.pool_strategy' => 'smart_balance_fallback',
            'cloudflare.env_keys' => [],
        ]);

        CfKey::create([
            'name' => 'acc-exhausted',
            'account_id' => '11111111111111111111111111111111',
            'api_token' => 'tok-1',
            'is_active' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'errors' => [['code' => 4006, 'message' => 'Daily allocation exhausted']],
            ], 429),
        ]);

        $res = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'messages' => [
                ['role' => 'user', 'content' => 'Xin chào, tư vấn giúp tôi'],
            ],
        ]);

        $res->assertOk()
            ->assertHeader('X-CF-Pool-Key', 'local:php_rag');

        $this->assertNotEmpty($res->json('choices.0.message.content'));
    }

    public function test_explicit_local_models_work_even_under_smart_balance_and_llama_gracefully_falls_back_to_php(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.pool_strategy' => 'smart_balance',
            'cloudflare.local_llama_bin' => storage_path('app/local-ai/non-existent-llama-cli'),
            'cloudflare.local_llama_model' => storage_path('app/local-ai/non-existent.gguf'),
        ]);

        Http::fake();

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'vitrasau-local',
            'messages' => [
                ['role' => 'user', 'content' => 'Chào bạn'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'local:php_rag');

        // Requesting local-llama when binary is missing cleanly falls back to php_rag instead of 500
        $this->postJson('/api/v1/chat/completions', [
            'model' => 'local-llama',
            'messages' => [
                ['role' => 'user', 'content' => 'Chào bạn'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'local:php_rag');

        Http::assertNothingSent();

        $models = $this->getJson('/api/v1/models')->assertOk();
        $ids = array_column((array) $models->json('data'), 'id');
        $this->assertSame('@cf/openai/gpt-oss-120b', $ids[0]);
        $this->assertContains('vitrasau-local', $ids);
        $this->assertContains('local-php', $ids);
        $this->assertContains('local-llama', $ids);
    }

    public function test_admin_can_switch_proactive_local_mode_save_default_knowledge_and_run_interactive_test(): void
    {
        config([
            'admin.accounts' => [
                'admin@admin.com' => ['email' => 'admin@admin.com', 'password' => 'admin'],
            ],
        ]);

        $this->post('/admin/login', [
            'email' => 'admin@admin.com',
            'password' => 'admin',
        ])->assertRedirect('/admin');

        $this->post('/admin/local-ai', [
            'strategy' => 'local_only',
            'engine' => LocalAiSettingsService::ENGINE_PHP_RAG,
            'default_knowledge' => "# Bảng giá tên miền\nTên miền .vn phí đăng ký 750.000đ/năm tại VitraSau.",
        ])->assertRedirect('/admin');

        $this->assertSame('local_only', app(CfKeyPoolService::class)->activeStrategy());
        $this->assertStringContainsString('750.000đ', app(LocalAiSettingsService::class)->defaultKnowledge());

        // Clearing runtime cache must NOT erase DB-persisted gateway settings
        Cache::flush();
        $this->assertSame('local_only', app(CfKeyPoolService::class)->activeStrategy());
        $this->assertStringContainsString('750.000đ', app(LocalAiSettingsService::class)->defaultKnowledge());

        $this->get('/admin')
            ->assertOk()
            ->assertSee('Đang chạy: Model Nhà Làm 100%');

        $testRes = $this->postJson('/admin/local-ai/test', [
            'message' => 'Tên tôi là Lan sđt 0987654321 cho hỏi giá tên miền .vn',
            'simulate_satek' => true,
        ])->assertOk();

        $testRes->assertJsonPath('ok', true)
            ->assertJsonPath('key_name', 'local:php_rag')
            ->assertJsonPath('parsed.name', 'Lan')
            ->assertJsonPath('parsed.phone', '0987654321');

        $this->assertStringContainsString('750.000đ', (string) $testRes->json('parsed.reply'));
    }

    public function test_gemini_dropin_endpoint_also_routes_to_local_model_under_local_only_strategy(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('crm-gem')->plainTextToken;

        config(['cloudflare.pool_strategy' => 'local_only']);
        Http::fake();

        $res = $this->postJson('/v1beta/models/gemini-2.5-flash:generateContent?key='.urlencode($token), [
            'system_instruction' => [
                'parts' => [
                    'text' => "Bạn là: Trợ lý Satek.\n<qna_list>\n- Q: Thời gian làm việc?\n  A: Satek làm việc từ 8h00 đến 17h30 thứ 2 đến thứ 7 ạ.\n</qna_list>",
                ],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => 'Cho hỏi thời gian làm việc bên bạn?']]],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'reply' => ['type' => 'STRING'],
                        'name' => ['type' => 'STRING', 'nullable' => true],
                        'phone' => ['type' => 'STRING', 'nullable' => true],
                        'summary' => ['type' => 'STRING', 'nullable' => true],
                    ],
                    'required' => ['reply', 'name', 'phone', 'summary'],
                ],
            ],
        ]);

        $res->assertOk()->assertHeader('X-CF-Pool-Key', 'local:php_rag');
        Http::assertNothingSent();

        $parsed = json_decode((string) $res->json('candidates.0.content.parts.0.text'), true);
        $this->assertStringContainsString('8h00 đến 17h30', $parsed['reply']);
    }

    public function test_plain_satek_prompt_with_vietnamese_bytes_like_vinh_vien_never_corrupts_utf8_on_split(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config(['cloudflare.pool_strategy' => 'local_only']);

        $prompt = "Bạn là Trợ lý AI chính thức của CÔNG TY TNHH SATEK (https://satek.vn).\n\n"
            ."# BẢNG GIÁ & DỊCH VỤ (satek.vn)\n"
            ."1. TÊN MIỀN: .com 245k/năm.\n\n"
            ."4. THIẾT KẾ WEB, LANDING PAGE & WEB APP (Chuẩn SEO, bảo hành 12 tháng hoặc vĩnh viễn khi dùng Hosting Satek):\n"
            ."• Web0: 99k/tháng | Web Giới thiệu: 4.900.000đ.\n\n"
            ."# NGUYÊN TẮC TRẢ LỜI\n"
            .'- Xưng "mình" hoặc "Satek", gọi khách "anh/chị".';

        $res = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $prompt],
                ['role' => 'user', 'content' => 'có web k'],
            ],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'local:php_rag');

        $content = (string) $res->json('choices.0.message.content');
        $this->assertTrue(mb_check_encoding($content, 'UTF-8'));
        $this->assertStringContainsString('vĩnh viễn', $content);
        $this->assertStringContainsString('4.900.000đ', $content);
    }

    public function test_llama_clean_output_strips_interactive_banner_prompt_echo_and_footer(): void
    {
        $engine = app(LocalLlamaEngine::class);
        $prompt = "Tài liệu:\n- Web0: 99k\n\nCâu hỏi của khách: có web k";
        $raw = "Loading model...\n\n▄▄ ▄▄\nbuild: b1\navailable commands:\n  /glob <pattern> add files\n\n> Tài liệu:\n- Web0: 99k (m\xE1\xBA... (truncated)\nCâ ... (truncated)\nChào anh/chị, Satek có gói **Web0** chỉ 99k/tháng ạ.\n\n[ Prompt: 101.7 t/s | Generation: 19.1 t/s ]\n\nExiting...\n";

        $cleaned = $engine->cleanOutput($raw, $prompt);

        $this->assertSame('Chào anh/chị, Satek có gói **Web0** chỉ 99k/tháng ạ.', $cleaned);
    }

    public function test_short_tu_van_web_query_with_name_extracts_name_and_ranks_web_above_contact(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config(['cloudflare.pool_strategy' => 'local_only']);

        $prompt = "Bạn là Trợ lý AI chính thức của CÔNG TY TNHH SATEK (https://satek.vn). Tư vấn chính xác.\n\n"
            ."# CÔNG TY & LIÊN HỆ\n"
            ."- Hotline: 0933.902.502 | Zalo: 0933902502 | Email: contact@satek.vn\n\n"
            ."# BẢNG GIÁ & DỊCH VỤ (satek.vn)\n"
            ."4. THIẾT KẾ WEB, LANDING PAGE & WEB APP:\n"
            ."• Web0: 99k/tháng | Web Giới thiệu: 4.900.000đ.\n";

        $res = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $prompt],
                ['role' => 'user', 'content' => 'chào shop, tên Hùng 0912345678 tư vấn web'],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'chat_response',
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'reply' => ['type' => 'string'],
                            'name' => ['type' => 'string'],
                            'phone' => ['type' => 'string'],
                            'summary' => ['type' => 'string'],
                        ],
                        'required' => ['reply'],
                    ],
                ],
            ],
        ])->assertOk();

        $json = json_decode((string) $res->json('choices.0.message.content'), true);
        $this->assertSame('Hùng', $json['name']);
        $this->assertSame('0912345678', $json['phone']);
        $this->assertStringContainsString('Web0', (string) $json['reply']);
        $this->assertStringNotContainsString('Đã phản hồi: CÔNG TY & LIÊN HỆ', (string) $json['summary']);

        $domainRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $prompt],
                ['role' => 'user', 'content' => 'cho hỏi tên miền .vn giá sao'],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'chat_response',
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'reply' => ['type' => 'string'],
                            'name' => ['type' => 'string'],
                        ],
                        'required' => ['reply'],
                    ],
                ],
            ],
        ])->assertOk();

        $domainJson = json_decode((string) $domainRes->json('choices.0.message.content'), true);
        $this->assertNull($domainJson['name']);
    }

    public function test_mua_website_matches_website_knowledge_file_not_domain_registration_and_rejects_empty_llama_greetings(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);
        config(['cloudflare.pool_strategy' => 'local_only']);

        $prompt = "# VAI TRÒ VÀ ĐỊNH DANH\n"
            ."Bạn là: Chuyên viên tư vấn sản phẩm & giải pháp.\n"
            ."Cách xưng hô với khách hàng: Tôi/ Bạn.\n\n"
            ."# KHO KIẾN THỨC NGUỒN\n"
            ."<knowledge_base>\n"
            ."<file name=\"Dịch vụ tên miền của satek\">\n"
            ."### 2. Lợi ích khi đăng ký\n"
            ."* Tên miền giúp khách hàng truy cập website của bạn dễ dàng và bảo vệ thương hiệu khi đăng ký.\n"
            ."</file>\n\n"
            ."<file name=\"Dịch vụ website của Satek\">\n"
            ."### 1. Bảng giá & Các gói thiết kế trọn gói\n"
            ."* Landing Page: 900.000 đ — Tặng domain quốc tế.\n"
            ."* Website Giới thiệu: 7.900.000 đ.\n"
            ."* Website Bán hàng: 14.900.000 đ.\n"
            ."</file>\n"
            .'</knowledge_base>';

        $res = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $prompt],
                ['role' => 'user', 'content' => 'tôi muốn mua website'],
            ],
        ])->assertOk();

        $content = (string) $res->json('choices.0.message.content');
        $this->assertStringContainsString('7.900.000', $content);
        $this->assertStringNotContainsString('Lợi ích khi đăng ký', $content);

        $llama = app(LocalLlamaEngine::class);
        $this->assertTrue($llama->isUnhelpfulRefusalOrGreeting(
            'Xin chào! Tôi có thể giúp gì cho bạn?',
            'tôi muốn mua website',
            ['top_score' => 2.5],
        ));
        $this->assertTrue($llama->isUnhelpfulRefusalOrGreeting(
            'Tôi là trợ lý AI và không có khả năng bán sản phẩm hoặc dịch vụ.',
            'bạn có bán web không',
            ['top_score' => 2.1],
        ));
        $this->assertTrue($llama->isUnhelpfulRefusalOrGreeting(
            'Xin lỗi, nhưng tôi không thể hỗ trợ hoặc tư vấn về việc bán sản phẩm.',
            'bạn có bán web không',
            ['top_score' => 2.1],
        ));
        $this->assertFalse($llama->isUnhelpfulRefusalOrGreeting(
            'Xin chào! Tôi là trợ lý AI của Satek, tôi có thể giúp gì cho bạn?',
            'chào shop',
            ['top_score' => 1.0],
        ));
        $this->assertFalse($llama->isUnhelpfulRefusalOrGreeting(
            'Satek có gói Website Giới thiệu giá 7.900.000 đ và Landing Page 900.000 đ.',
            'tôi muốn mua website',
            ['top_score' => 2.5],
        ));
    }

    public function test_universal_system_prompt_works_across_unrelated_industries_without_hardcoding(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);
        config(['cloudflare.pool_strategy' => 'local_only']);

        $spaPrompt = "Bạn là lễ tân Spa Hoa Hồng tại Quận 1. Xưng em, gọi khách là chị.\n"
            ."Mở cửa 9h-21h hàng ngày. Luôn nhắc đặt lịch trước 2 tiếng.\n\n"
            ."- Trị mụn chuyên sâu: 350.000đ/buổi\n"
            ."- Gội đầu dưỡng sinh: 120.000đ/lượt\n"
            .'- Tắm trắng phi thuyền: 890.000đ/buổi';

        $menuRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $spaPrompt],
                ['role' => 'user', 'content' => 'bên mình có dịch vụ gì vậy em?'],
            ],
        ])->assertOk();

        $menuContent = (string) $menuRes->json('choices.0.message.content');
        $this->assertStringContainsString('350.000đ', $menuContent);
        $this->assertStringNotContainsString('**System Prompt**', $menuContent);
        $this->assertStringNotContainsString('Bạn là lễ tân', $menuContent);

        $priceRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $spaPrompt],
                ['role' => 'user', 'content' => 'trị mụn giá bao nhiêu?'],
            ],
        ])->assertOk();
        $this->assertStringContainsString('350.000đ', (string) $priceRes->json('choices.0.message.content'));

        $phoneShopPrompt = "Vai trò: Tư vấn sửa chữa Điện thoại Minh Tuấn\n\n"
            ."# Thay pin iPhone\n"
            ."- Pin iPhone 13 chính hãng: 650.000đ (bảo hành 12 tháng)\n\n"
            ."# Ép kính màn hình\n"
            .'- Ép kính iPhone 14 Pro: 950.000đ';

        $shopOverview = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $phoneShopPrompt],
                ['role' => 'user', 'content' => 'shop bán gì thế?'],
            ],
        ])->assertOk();

        $shopOverviewText = (string) $shopOverview->json('choices.0.message.content');
        $this->assertStringContainsString('Thay pin iPhone', $shopOverviewText);
        $this->assertStringContainsString('Ép kính màn hình', $shopOverviewText);

        $batteryRes = $this->postJson('/api/v1/chat/completions', [
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $phoneShopPrompt],
                ['role' => 'user', 'content' => 'mình tên Vy 0909888777 hỏi thay pin iPhone'],
            ],
            'response_format' => ['type' => 'json_object'],
        ])->assertOk();

        $batteryJson = json_decode((string) $batteryRes->json('choices.0.message.content'), true);
        $this->assertSame('Vy', $batteryJson['name']);
        $this->assertSame('0909888777', $batteryJson['phone']);
        $this->assertStringContainsString('650.000đ', (string) $batteryJson['reply']);
    }
}
