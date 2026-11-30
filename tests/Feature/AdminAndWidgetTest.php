<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WidgetClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAndWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_env_keys_rotate_and_fail_over_without_db_cf_keys(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
                ['name' => 'KEY2', 'account_id' => 'bbbb2222bbbb2222bbbb2222bbbb2222', 'api_token' => 'env-token-2'],
            ],
        ]);

        Http::fake([
            'https://api.cloudflare.com/client/v4/accounts/aaaa1111aaaa1111aaaa1111aaaa1111/*' => Http::response([
                'errors' => [['code' => 4006, 'message' => 'you have used up your daily free allocation of 10,000 neurons']],
            ], 429),
            'https://api.cloudflare.com/client/v4/accounts/bbbb2222bbbb2222bbbb2222bbbb2222/*' => Http::response([
                'id' => 'chatcmpl-env-2',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [
                    ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Tu KEY2'], 'finish_reason' => 'stop'],
                ],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15],
            ], 200),
        ]);

        $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ])->assertOk()
            ->assertHeader('X-CF-Pool-Key', 'KEY2')
            ->assertJsonPath('choices.0.message.content', 'Tu KEY2');

        $this->assertDatabaseHas('cf_request_logs', [
            'cf_key_label' => 'KEY2',
            'status_code' => 200,
            'total_tokens' => 15,
        ]);
    }

    public function test_admin_requires_authentication_and_rejects_wrong_env_credentials(): void
    {
        config([
            'admin.accounts' => [
                'admin@admin.com' => [
                    'email' => 'admin@admin.com',
                    'password' => 'admin',
                ],
            ],
        ]);

        $this->get('/admin')->assertRedirect('/admin/login');

        $this->post('/admin/login', [
            'email' => 'admin@admin.com',
            'password' => 'wrong-pass',
        ])->assertSessionHasErrors('email');

        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_admin_can_login_via_env_create_widget_and_does_not_leak_cf_secrets(): void
    {
        config([
            'admin.accounts' => [
                'admin@admin.com' => [
                    'email' => 'admin@admin.com',
                    'password' => 'admin',
                ],
            ],
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => '1234567890abcdef1234567890abcdef', 'api_token' => 'cfut_super_secret_token_9999'],
            ],
        ]);

        $this->post('/admin/login', [
            'email' => 'admin@admin.com',
            'password' => 'admin',
        ])->assertRedirect('/admin');

        $page = $this->get('/admin')->assertOk();
        $page->assertSee('KEY1');
        $page->assertSee('admin@admin.com');
        $page->assertDontSee('cfut_super_secret_token_9999');

        $this->post('/admin/widgets', [
            'name' => 'Shop Ca Phe',
            'allowed_domains' => 'shopcaphe.vn, *.shopcaphe.vn',
            'allow_localhost' => '1',
            'bot_name' => 'Barista AI',
            'welcome_message' => 'Xin chao quy khach!',
            'placeholder_text' => 'Hoi ve menu...',
            'primary_color' => '#2563eb',
            'position' => 'bottom-right',
            'system_prompt' => 'Ban la nhan vien quan ca phe.',
            'reasoning_effort' => 'low',
            'daily_limit' => 200,
        ])->assertRedirect('/admin');

        $widget = WidgetClient::where('name', 'Shop Ca Phe')->firstOrFail();
        $this->assertStringStartsWith('cw_live_', $widget->site_code);
        $this->assertTrue($widget->is_active);
    }

    public function test_widget_api_enforces_allowed_domains_and_daily_limit_and_replies(): void
    {
        config([
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
            ],
        ]);

        $widget = WidgetClient::create([
            'name' => 'Shop A',
            'site_code' => 'cw_live_testsite123',
            'allowed_domains' => 'shopa.vn, *.shopa.vn',
            'allow_localhost' => true,
            'bot_name' => 'Shop A Bot',
            'welcome_message' => 'Hi!',
            'placeholder_text' => 'Ask...',
            'primary_color' => '#2563eb',
            'position' => 'bottom-right',
            'system_prompt' => 'Only answer about Shop A.',
            'reasoning_effort' => 'low',
            'daily_limit' => 1,
            'is_active' => true,
        ]);

        // Disallowed external origin -> 403
        $this->withHeaders(['Origin' => 'https://evil.com'])
            ->getJson('/api/widget/config?code=cw_live_testsite123')
            ->assertForbidden();

        // Allowed subdomain -> 200 without leaking system_prompt
        $configRes = $this->withHeaders(['Origin' => 'https://www.shopa.vn'])
            ->getJson('/api/widget/config?code=cw_live_testsite123')
            ->assertOk()
            ->assertJsonPath('bot_name', 'Shop A Bot');
        $this->assertStringNotContainsString('Only answer about Shop A.', $configRes->getContent());

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-w1',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [
                    ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Chao ban tu Shop A!'], 'finish_reason' => 'stop'],
                ],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 8, 'total_tokens' => 28],
            ], 200),
        ]);

        // First widget chat request succeeds from localhost
        $this->withHeaders(['Origin' => 'http://127.0.0.1:8000'])
            ->postJson('/api/widget/chat', [
                'code' => 'cw_live_testsite123',
                'messages' => [
                    ['role' => 'user', 'content' => 'Shop co ban gi?'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('reply', 'Chao ban tu Shop A!');

        Http::assertSent(function (Request $request): bool {
            $messages = $request->data()['messages'];

            return $messages[0]['role'] === 'system'
                && $messages[0]['content'] === 'Only answer about Shop A.'
                && $messages[1]['role'] === 'user';
        });

        $this->assertSame(1, $widget->fresh()->request_count);

        // Second request hits daily_limit=1 -> 429
        $this->withHeaders(['Origin' => 'http://127.0.0.1:8000'])
            ->postJson('/api/widget/chat', [
                'code' => 'cw_live_testsite123',
                'messages' => [
                    ['role' => 'user', 'content' => 'Hoi tiep'],
                ],
            ])
            ->assertStatus(429);
    }

    public function test_demo_page_renders_widget_script(): void
    {
        $widget = WidgetClient::create([
            'name' => 'Demo Local',
            'site_code' => 'cw_live_democode999',
            'allow_localhost' => true,
            'is_active' => true,
        ]);

        $this->get('/demo')
            ->assertOk()
            ->assertSee('/cdn/widget.iife.js')
            ->assertSee('data-widget-id')
            ->assertSee($widget->site_code);
    }

    public function test_env_keys_rotate_and_track_stats_on_database_cache_store(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cache.default' => 'database',
            'cloudflare.cache_store' => 'database',
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
                ['name' => 'KEY2', 'account_id' => 'bbbb2222bbbb2222bbbb2222bbbb2222', 'api_token' => 'env-token-2'],
            ],
        ]);

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-dbcache',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [
                    ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'OK'], 'finish_reason' => 'stop'],
                ],
            ], 200),
        ]);

        $k1 = $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => '1']],
        ])->assertOk()->headers->get('X-CF-Pool-Key');

        $k2 = $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => '2']],
        ])->assertOk()->headers->get('X-CF-Pool-Key');

        $this->assertSame('KEY1', $k1);
        $this->assertSame('KEY2', $k2);

        $this->getJson('/api/pool/status')
            ->assertOk()
            ->assertJsonPath('keys.0.success_count', 1)
            ->assertJsonPath('keys.1.success_count', 1);
    }

    public function test_pool_tracks_per_key_and_total_neurons_percentage_including_exhausted_100_percent(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.pool_strategy' => 'round_robin',
            'cloudflare.daily_neurons_per_key' => 10000,
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
                ['name' => 'KEY2', 'account_id' => 'bbbb2222bbbb2222bbbb2222bbbb2222', 'api_token' => 'env-token-2'],
            ],
        ]);

        Http::fake([
            'https://api.cloudflare.com/client/v4/accounts/aaaa1111aaaa1111aaaa1111aaaa1111/*' => Http::sequence()
                ->push([
                    'id' => 'c1',
                    'object' => 'chat.completion',
                    'created' => 1764468000,
                    'model' => '@cf/openai/gpt-oss-120b',
                    'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'OK1'], 'finish_reason' => 'stop']],
                    'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 20, 'total_tokens' => 70, 'neurons' => 500.0],
                ], 200)
                ->push([
                    'errors' => [['code' => 4006, 'message' => 'you have used up your daily free allocation of 10,000 neurons']],
                ], 429),
            'https://api.cloudflare.com/client/v4/accounts/bbbb2222bbbb2222bbbb2222bbbb2222/*' => Http::response([
                'id' => 'c2',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'OK2'], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 20, 'total_tokens' => 70, 'neurons' => 250.0],
            ], 200),
        ]);

        // Call 1 -> KEY1 uses 500 neurons (5%)
        $this->postJson('/api/chat/completions', ['messages' => [['role' => 'user', 'content' => '1']]])
            ->assertOk()
            ->assertHeader('X-CF-Pool-Key', 'KEY1');

        // Call 2 -> KEY2 uses 250 neurons (2.5%)
        $this->postJson('/api/chat/completions', ['messages' => [['role' => 'user', 'content' => '2']]])
            ->assertOk()
            ->assertHeader('X-CF-Pool-Key', 'KEY2');

        // Call 3 -> KEY1 hits 4006 -> failover to KEY2 (+250 => 500 neurons = 5%); KEY1 becomes 100%
        $this->postJson('/api/chat/completions', ['messages' => [['role' => 'user', 'content' => '3']]])
            ->assertOk()
            ->assertHeader('X-CF-Pool-Key', 'KEY2');

        $status = $this->getJson('/api/pool/status')->assertOk();
        $status->assertJsonPath('keys.0.usage_percent', 100)
            ->assertJsonPath('keys.0.usage_state', 'full')
            ->assertJsonPath('keys.1.neurons_used', 500)
            ->assertJsonPath('keys.1.usage_percent', 5)
            ->assertJsonPath('keys.1.usage_state', 'partial')
            ->assertJsonPath('pool_usage.neurons_used', 10500)
            ->assertJsonPath('pool_usage.neurons_limit', 20000)
            ->assertJsonPath('pool_usage.percent', 52.5)
            ->assertJsonPath('pool_usage.partial_keys', 1)
            ->assertJsonPath('pool_usage.exhausted_keys', 1);
    }

    public function test_logs_store_prompt_reply_reasoning_and_admin_shows_and_filters_them(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'admin.accounts' => [
                'admin@admin.com' => ['email' => 'admin@admin.com', 'password' => 'admin'],
            ],
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
            ],
        ]);

        Http::fake([
            '*' => Http::response([
                'id' => 'c-log-1',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Tra loi day du tu gpt-oss-120b.',
                        'reasoning' => 'Suy luan chi tiet.',
                    ],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 15, 'completion_tokens' => 10, 'total_tokens' => 25, 'neurons' => 1.5],
            ], 200),
        ]);

        $this->postJson('/api/chat/completions', [
            'messages' => [
                ['role' => 'user', 'content' => 'Cau hoi dac biet can kiem tra'],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('cf_request_logs', [
            'response_text' => 'Tra loi day du tu gpt-oss-120b.',
            'reasoning_text' => 'Suy luan chi tiet.',
        ]);

        $this->post('/admin/login', ['email' => 'admin@admin.com', 'password' => 'admin'])
            ->assertRedirect('/admin');

        $this->get('/admin?per_page=all')
            ->assertOk()
            ->assertSee('Cau hoi dac biet can kiem tra')
            ->assertSee('Tra loi day du tu gpt-oss-120b.')
            ->assertSee('Suy luan chi tiet.');

        $this->get('/admin?q=khong_ton_tai_xyz')
            ->assertOk()
            ->assertDontSee('Cau hoi dac biet can kiem tra');
    }

    public function test_least_neurons_strategy_picks_lowest_usage_key_first(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'cloudflare.pool_strategy' => 'least_neurons',
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
                ['name' => 'KEY2', 'account_id' => 'bbbb2222bbbb2222bbbb2222bbbb2222', 'api_token' => 'env-token-2'],
                ['name' => 'KEY3', 'account_id' => 'cccc3333cccc3333cccc3333cccc3333', 'api_token' => 'env-token-3'],
            ],
        ]);

        Http::fake([
            'https://api.cloudflare.com/client/v4/accounts/aaaa1111aaaa1111aaaa1111aaaa1111/*' => Http::response([
                'id' => 'k1',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'OK'], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15, 'neurons' => 40.0],
            ], 200),
            'https://api.cloudflare.com/client/v4/accounts/bbbb2222bbbb2222bbbb2222bbbb2222/*' => Http::response([
                'id' => 'k2',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'OK'], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15, 'neurons' => 100.0],
            ], 200),
            'https://api.cloudflare.com/client/v4/accounts/cccc3333cccc3333cccc3333cccc3333/*' => Http::response([
                'id' => 'k3',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'OK'], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15, 'neurons' => 50.0],
            ], 200),
        ]);

        // Initial 3 calls hit KEY1 (40), KEY2 (100), KEY3 (50)
        $this->postJson('/api/chat/completions', ['messages' => [['role' => 'user', 'content' => '1']]])
            ->assertOk()->assertHeader('X-CF-Pool-Key', 'KEY1');
        $this->postJson('/api/chat/completions', ['messages' => [['role' => 'user', 'content' => '2']]])
            ->assertOk()->assertHeader('X-CF-Pool-Key', 'KEY2');
        $this->postJson('/api/chat/completions', ['messages' => [['role' => 'user', 'content' => '3']]])
            ->assertOk()->assertHeader('X-CF-Pool-Key', 'KEY3');

        // 4th call must pick KEY1 (40 < 50 < 100), NOT KEY2 (100)
        $this->postJson('/api/chat/completions', ['messages' => [['role' => 'user', 'content' => '4']]])
            ->assertOk()->assertHeader('X-CF-Pool-Key', 'KEY1');

        // Now KEY1=80, KEY3=50, KEY2=100 -> 5th call must pick KEY3 (50)
        $this->postJson('/api/chat/completions', ['messages' => [['role' => 'user', 'content' => '5']]])
            ->assertOk()->assertHeader('X-CF-Pool-Key', 'KEY3');
    }

    public function test_groq_key_routes_to_groq_endpoint_tracks_headers_and_fails_over_to_cloudflare(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'admin.accounts' => [
                'admin@admin.com' => ['email' => 'admin@admin.com', 'password' => 'admin'],
            ],
            'cloudflare.env_keys' => [
                ['provider' => 'groq', 'name' => 'GROQ1', 'account_id' => 'groq', 'api_token' => 'gsk_test_groq_12345678'],
                ['provider' => 'cloudflare', 'name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'cfut_test_cf_12345678'],
            ],
        ]);

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
                ->push([
                    'id' => 'chatcmpl-groq-1',
                    'object' => 'chat.completion',
                    'created' => 1764468000,
                    'model' => 'openai/gpt-oss-120b',
                    'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Fast from Groq'], 'finish_reason' => 'stop']],
                    'usage' => ['prompt_tokens' => 15, 'completion_tokens' => 8, 'total_tokens' => 23],
                ], 200, [
                    'x-ratelimit-limit-requests' => '1000',
                    'x-ratelimit-remaining-requests' => '995',
                ])
                ->push([
                    'error' => ['message' => 'Request too large for 8000 TPM', 'type' => 'tokens'],
                ], 413),
            'https://api.cloudflare.com/client/v4/accounts/aaaa1111aaaa1111aaaa1111aaaa1111/ai/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-cf-fallback',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Recovered by Cloudflare'], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 10, 'total_tokens' => 30, 'neurons' => 5.0],
            ], 200),
        ]);

        // Call 1 uses GROQ1 -> maps model to openai/gpt-oss-120b and reads ratelimit headers
        $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'Hi Groq']],
        ])->assertOk()
            ->assertHeader('X-CF-Pool-Key', 'GROQ1')
            ->assertJsonPath('choices.0.message.content', 'Fast from Groq');

        // Call 2 hits KEY1 (0% < 0.5% used on GROQ1) or if GROQ1 returns 413 it fails over to KEY1
        $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'Next call']],
        ])->assertOk()
            ->assertHeader('X-CF-Pool-Key', 'KEY1')
            ->assertJsonPath('choices.0.message.content', 'Recovered by Cloudflare');

        $status = $this->getJson('/api/pool/status')->assertOk();
        $status->assertJsonPath('keys.0.provider', 'groq')
            ->assertJsonPath('keys.0.used', 5)
            ->assertJsonPath('keys.0.limit', 1000)
            ->assertJsonPath('keys.1.provider', 'cloudflare')
            ->assertJsonPath('pool_usage.groq_keys', 1)
            ->assertJsonPath('pool_usage.cloudflare_keys', 1);

        $this->post('/admin/login', ['email' => 'admin@admin.com', 'password' => 'admin'])
            ->assertRedirect('/admin');

        $this->get('/admin')
            ->assertOk()
            ->assertSee('GROQ1')
            ->assertSee('GROQ')
            ->assertSee('CLOUDFLARE');
    }

    public function test_smart_balance_routes_large_prompt_to_cloudflare_and_respects_groq_tpd_and_tpm(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        config([
            'admin.accounts' => [
                'admin@admin.com' => ['email' => 'admin@admin.com', 'password' => 'admin'],
            ],
            'cloudflare.pool_strategy' => 'smart_balance',
            'cloudflare.groq_daily_requests_per_key' => 1000,
            'cloudflare.groq_daily_tokens_per_key' => 200000,
            'cloudflare.groq_max_input_tokens_per_call' => 100,
            'cloudflare.env_keys' => [
                ['provider' => 'groq', 'name' => 'GROQ1', 'account_id' => 'groq', 'api_token' => 'gsk_test_groq_12345678'],
                ['provider' => 'cloudflare', 'name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'cfut_test_cf_12345678'],
            ],
        ]);

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-g-heavy',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => 'openai/gpt-oss-120b',
                'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'OK'], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 100000, 'total_tokens' => 100040],
            ], 200, [
                'x-ratelimit-limit-requests' => '1000',
                'x-ratelimit-remaining-requests' => '999',
                'x-ratelimit-remaining-tokens' => '500',
                'x-ratelimit-reset-tokens' => '10s',
            ]),
            'https://api.cloudflare.com/client/v4/accounts/aaaa1111aaaa1111aaaa1111aaaa1111/ai/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-cf-large',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Large handled by CF'], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 500, 'completion_tokens' => 20, 'total_tokens' => 520, 'neurons' => 10.0],
            ], 200),
        ]);

        // Oversized prompt (> 100 est. tokens) skips GROQ1 and goes straight to KEY1
        $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => str_repeat('Noi dung rat dai ', 40)]],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'KEY1');

        // Short prompt now picks GROQ1 (0% < 0.1% on KEY1), which burns 100,040 tokens (50.02% TPD) and triggers TPM micro-cooldown (<1500 rem)
        $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'Hi']],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'GROQ1');

        $status = $this->getJson('/api/pool/status')->assertOk();
        $status->assertJsonPath('keys.0.status', 'cooldown')
            ->assertJsonPath('keys.0.tokens_used', 100040)
            ->assertJsonPath('keys.0.usage_percent', 50.02)
            ->assertJsonPath('pool_usage.strategy', 'smart_balance');

        // Admin can switch strategy to groq_first
        $this->post('/admin/login', ['email' => 'admin@admin.com', 'password' => 'admin'])
            ->assertRedirect('/admin');

        $this->post('/admin/pool/strategy', ['strategy' => 'groq_first'])
            ->assertRedirect('/admin');

        $this->getJson('/api/pool/status')
            ->assertOk()
            ->assertJsonPath('pool_usage.strategy', 'groq_first');
    }
}
