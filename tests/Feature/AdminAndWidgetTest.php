<?php

namespace Tests\Feature;

use App\Models\CfRequestLog;
use App\Models\SimulatorProfile;
use App\Models\User;
use App\Models\WidgetClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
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

    public function test_admin_fe_simulator_requires_auth_and_reproduces_satek_fe_config_live(): void
    {
        config([
            'admin.accounts' => [
                'admin@admin.com' => ['email' => 'admin@admin.com', 'password' => 'admin'],
            ],
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
            ],
        ]);

        // Unauthenticated caller cannot access simulator
        $this->post('/admin/simulator/chat', [
            'messages' => [['role' => 'user', 'content' => 'Hello']],
            'config' => ['role' => 'Bot'],
        ])->assertRedirect('/admin/login');

        $this->post('/admin/login', ['email' => 'admin@admin.com', 'password' => 'admin'])
            ->assertRedirect('/admin');

        $this->get('/admin?tab=simulator')
            ->assertOk()
            ->assertSee('FE Config Simulator')
            ->assertSee('Danh sách Cấu hình Giả lập FE')
            ->assertSee('Satek CRM (Khuyến mãi + Bảng giá)')
            ->assertSee('id="sq-overall-pct"', false)
            ->assertSee('CF Neurons');

        // Create a new Dental preset profile -> redirects straight into its Workbench
        $createRes = $this->post('/admin/simulator/profiles', [
            'preset' => 'dental',
            'name' => 'Nha khoa Test Live',
        ]);
        $dental = SimulatorProfile::where('name', 'Nha khoa Test Live')->firstOrFail();
        $createRes->assertRedirect(route('admin.dashboard', ['tab' => 'simulator', 'profile' => $dental->id]));

        // Upload a persistent Knowledge Base .txt file to DB
        $kbUpload = UploadedFile::fake()->createWithContent(
            'bang_gia_nieng_rang.txt',
            "## Bảng giá Niềng răng\n- Niềng răng Invisalign: 65.000.000đ.\n- Giảm ngay 10% khi thanh toán trọn gói."
        );
        $uploadRes = $this->postJson("/admin/simulator/profiles/{$dental->id}/kb-files", [
            'files' => [$kbUpload],
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('added.0', 'bang_gia_nieng_rang.txt');

        $savedFiles = $dental->fresh()->normalizedKbFiles();
        $this->assertCount(2, $savedFiles);
        $uploadedFileId = $savedFiles[1]['id'];

        // Update profile settings + Q&A persistently
        $this->putJson("/admin/simulator/profiles/{$dental->id}", [
            'name' => 'Nha khoa Test Live Updated',
            'role' => 'Tư vấn Nha khoa Test',
            'pronoun' => 'Em/ Anh-Chị (Thân mật, CSKH)',
            'tone' => 'friendly',
            'responseLength' => '4',
            'temperature' => 0.4,
            'reasoningEffort' => 'low',
            'fallbackAction' => 'info',
            'businessGuidance' => 'Luôn báo đúng giá niềng răng.',
            'useKnowledge' => true,
            'useQa' => true,
            'simulateSatekSchema' => true,
            'qnaItems' => [['question' => 'Có trả góp không?', 'answer' => 'Có trả góp 0% ạ.']],
            'kbFiles' => $savedFiles,
        ])->assertOk()
            ->assertJsonPath('profile.name', 'Nha khoa Test Live Updated');

        // Delete the uploaded KB file
        $this->deleteJson("/admin/simulator/profiles/{$dental->id}/kb-files/{$uploadedFileId}")
            ->assertOk();
        $this->assertCount(1, $dental->fresh()->normalizedKbFiles());

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-sim-1',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => json_encode([
                            'reply' => 'Dạ chào anh/chị! Tháng này bên em đang giảm 20% gói Website ạ.',
                            'name' => null,
                            'phone' => null,
                            'summary' => 'Giới thiệu khuyến mãi tháng 12.',
                        ], JSON_UNESCAPED_UNICODE),
                    ],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 30, 'total_tokens' => 150],
            ], 200),
        ]);

        $res = $this->postJson('/admin/simulator/chat', [
            'messages' => [
                ['role' => 'user', 'content' => 'Hôm nay có gì vui'],
            ],
            'config' => [
                'role' => 'Trợ lý tư vấn bán hàng Satek',
                'pronoun' => 'Em/ Anh-Chị (Thân mật, CSKH)',
                'tone' => 'friendly',
                'responseLength' => '4',
                'temperature' => 0.4,
                'businessGuidance' => 'Khi khách hỏi mở hãy giới thiệu khuyến mãi.',
                'useKnowledge' => true,
                'useQa' => true,
                'fallbackAction' => 'info',
                'knownName' => 'Anh Hiển',
                'qnaText' => "- Q: Giá web?\n  A: Từ 4.900.000đ.",
                'kbText' => 'Giảm 20% gói Thiết kế Website tháng 12.',
                'simulateSatekSchema' => true,
                'reasoningEffort' => 'low',
            ],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('key_name', 'KEY1')
            ->assertJsonPath('reply', 'Dạ chào anh/chị! Tháng này bên em đang giảm 20% gói Website ạ.')
            ->assertJsonPath('parsed.summary', '[KH: Anh Hiển] Giới thiệu khuyến mãi tháng 12.');

        $sysPrompt = (string) $res->json('system_prompt');
        $this->assertStringContainsString('Bạn là: Trợ lý tư vấn bán hàng Satek.', $sysPrompt);
        $this->assertStringContainsString('Em/ Anh-Chị (Thân mật, CSKH)', $sysPrompt);
        $this->assertStringContainsString('hỏi thêm nhu cầu chi tiết', $sysPrompt);
        $this->assertStringContainsString('<qna_list>', $sysPrompt);
        $this->assertStringContainsString('<knowledge_base>', $sysPrompt);
    }

    public function test_simulator_imports_and_exports_satek_fe_qna_txt_docs_zip_and_json_bundle(): void
    {
        config([
            'admin.accounts' => [
                'admin@admin.com' => ['email' => 'admin@admin.com', 'password' => 'admin'],
            ],
        ]);

        $this->post('/admin/login', ['email' => 'admin@admin.com', 'password' => 'admin'])
            ->assertRedirect('/admin');

        $profile = SimulatorProfile::query()->create(SimulatorProfile::presetAttributes('blank'));

        // 1. Import Satek-Client-FE structured Q&A .txt (#1 / Q: / A: separated by ---)
        $feQaTxt = "#1\nQ: Giá gói Website là bao nhiêu?\nA: Gói Website chuẩn SEO bên em từ 4.900.000đ trọn gói ạ.\n\n---\n\n#2\nQ: Có xuất hóa đơn VAT không?\nA: Dạ có, bên em xuất hóa đơn VAT đầy đủ theo thông tin công ty ạ.";
        $qaFile = UploadedFile::fake()->createWithContent('qa-ai-002.txt', $feQaTxt);

        $this->postJson("/admin/simulator/profiles/{$profile->id}/import", [
            'files' => [$qaFile],
            'target' => 'qna',
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('stats.added_qas', 2);

        $this->assertCount(2, $profile->fresh()->normalizedQnaItems());

        // Export Q&A .txt must match exact Satek-Client-FE formatAiQasAsTxt()
        $qnaExport = $this->get("/admin/simulator/profiles/{$profile->id}/export/qna")
            ->assertOk();
        $this->assertSame($feQaTxt, $qnaExport->getContent());

        // 2. Import Satek-Client-FE Documents Archive (.zip)
        $tmpZip = tempnam(sys_get_temp_dir(), 'test_fe_docs_').'.zip';
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $zip->addFromString('bang_gia_hosting.txt', 'Hosting NVMe từ 99.000đ/tháng.');
        $zip->addFromString('chinh_sach_bao_hanh.md', '# Bảo hành trọn đời');
        $zip->addFromString('__MACOSX/._ignored.txt', 'should be skipped');
        $zip->close();

        $zipUpload = new UploadedFile($tmpZip, 'knowledge-docs-ai-002.zip', 'application/zip', null, true);

        $this->postJson("/admin/simulator/profiles/{$profile->id}/import", [
            'files' => [$zipUpload],
            'target' => 'kb',
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('stats.added_docs', 2);
        @unlink($tmpZip);

        $this->assertCount(2, $profile->fresh()->normalizedKbFiles());

        // Export KB .zip must contain both documents
        $kbExport = $this->get("/admin/simulator/profiles/{$profile->id}/export/kb")
            ->assertOk();
        $exportedZipPath = $kbExport->getFile()->getPathname();
        $verifyZip = new \ZipArchive;
        $this->assertTrue($verifyZip->open($exportedZipPath) === true);
        $this->assertSame('Hosting NVMe từ 99.000đ/tháng.', $verifyZip->getFromName('bang_gia_hosting.txt'));
        $this->assertSame('# Bảo hành trọn đời', $verifyZip->getFromName('chinh_sach_bao_hanh.md'));
        $verifyZip->close();

        // 3. Import Satek-Client-FE JSON Bundle v1 (documents + qas + cors_blocked warning + idempotent update)
        $bundleJson = json_encode([
            'version' => 1,
            'exportedAt' => '2026-12-14T10:00:00Z',
            'sourceServiceId' => 'ai-002',
            'sourceServiceName' => 'Chat ai 2',
            'documents' => [
                [
                    'name' => 'khuyen_mai_tet.txt',
                    'content' => 'Giảm 30% toàn bộ gói dịch vụ dịp Tết.',
                    'contentStatus' => 'embedded',
                ],
                [
                    'name' => 'bang_gia_hosting.txt',
                    'content' => 'Hosting NVMe từ 89.000đ/tháng (giá mới).',
                    'contentStatus' => 'embedded',
                ],
                [
                    'name' => 'file_bi_chan_cors.txt',
                    'url' => 'https://cdn.example.com/file_bi_chan_cors.txt',
                    'content' => null,
                    'contentStatus' => 'cors_blocked',
                ],
            ],
            'qas' => [
                ['question' => 'Giá gói Website là bao nhiêu?', 'answer' => 'Gói Website chuẩn SEO bên em từ 4.900.000đ trọn gói ạ.'],
                ['question' => 'Thời gian bàn giao bao lâu?', 'answer' => 'Từ 5 đến 7 ngày làm việc ạ.'],
            ],
        ], JSON_UNESCAPED_UNICODE);

        $bundleFile = UploadedFile::fake()->createWithContent('knowledge-bundle-ai-002.json', (string) $bundleJson);

        $bundleRes = $this->postJson("/admin/simulator/profiles/{$profile->id}/import", [
            'files' => [$bundleFile],
            'target' => 'auto',
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('stats.added_docs', 1)
            ->assertJsonPath('stats.updated_docs', 1)
            ->assertJsonPath('stats.added_qas', 1)
            ->assertJsonPath('stats.skipped_qas', 1);

        $this->assertNotEmpty($bundleRes->json('warnings'));

        // Export JSON Bundle v1 must include all 3 docs & 3 Q&As in Satek schema
        $exportedBundle = $this->get("/admin/simulator/profiles/{$profile->id}/export/bundle")
            ->assertOk()
            ->json();
        $this->assertSame(1, $exportedBundle['version']);
        $this->assertCount(3, $exportedBundle['documents']);
        $this->assertCount(3, $exportedBundle['qas']);
        $this->assertSame('embedded', $exportedBundle['documents'][0]['contentStatus']);
    }

    public function test_logs_modal_tabs_satek_fields_and_rolling_summary_memory(): void
    {
        config([
            'admin.accounts' => [
                'admin@admin.com' => ['email' => 'admin@admin.com', 'password' => 'admin'],
            ],
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
            ],
            'cloudflare.satek_guard_enabled' => true,
        ]);

        // 1. Upstream drops `summary` to null while previous_summary had customer preference -> guard must preserve prior facts
        $guard = app(\App\Services\Satek\SatekChatGuardService::class);
        $ctx = $guard->analyze([
            'messages' => [
                [
                    'role' => 'system',
                    'content' => "# VAI TRÒ VÀ ĐỊNH DANH\nBạn là: Trợ lý Satek.\n\n# THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT\n- Tên khách hàng: Hiếu\n\n# TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ\nKhách: Hiếu | Thích website màu đỏ, ngân sách 8 triệu\n\n<knowledge_base>\nGói Website Giới Thiệu: 7.900.000đ.\n</knowledge_base>",
                ],
                ['role' => 'user', 'content' => 'Cho xem thời gian bàn giao với ạ'],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['schema' => ['properties' => ['reply' => ['type' => 'string'], 'name' => ['type' => ['string', 'null']], 'phone' => ['type' => ['string', 'null']], 'summary' => ['type' => ['string', 'null']]]]],
            ],
        ]);
        $postBody = $guard->postProcessResponseBody([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'reply' => 'Hiếu ạ, thời gian bàn giao từ 5 đến 7 ngày làm việc.',
                        'name' => null,
                        'phone' => null,
                        'summary' => null,
                    ], JSON_UNESCAPED_UNICODE),
                ],
            ]],
        ], $ctx);
        $decodedPost = json_decode((string) $postBody['choices'][0]['message']['content'], true);
        $this->assertStringContainsString('Hiếu', (string) ($decodedPost['summary'] ?? ''));
        $this->assertStringContainsString('màu đỏ', (string) ($decodedPost['summary'] ?? ''));

        // 2. Simulator chat forwards previousSummary into # TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ
        $this->post('/admin/login', ['email' => 'admin@admin.com', 'password' => 'admin'])
            ->assertRedirect('/admin');

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-roll-1',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [[
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => json_encode([
                            'reply' => 'Hiếu ạ, bên em giữ đúng tông đỏ cho giao diện Website Giới Thiệu ạ.',
                            'name' => 'Hiếu',
                            'phone' => null,
                            'summary' => 'Khách: Hiếu | Thích website màu đỏ | Chọn gói Website Giới Thiệu.',
                        ], JSON_UNESCAPED_UNICODE),
                    ],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 210, 'completion_tokens' => 45, 'total_tokens' => 255],
            ], 200),
        ]);

        $simRes = $this->postJson('/admin/simulator/chat', [
            'messages' => [
                ['role' => 'user', 'content' => 'Nhớ màu mình chọn chưa?'],
            ],
            'config' => [
                'role' => 'Chuyên viên Satek',
                'knownName' => 'Hiếu',
                'previousSummary' => 'Khách: Hiếu | Thích website màu đỏ',
                'kbText' => 'Gói Website Giới Thiệu: đa trang, tùy chỉnh màu, giá 7.900.000đ.',
                'simulateSatekSchema' => true,
            ],
        ])->assertOk()
            ->assertJsonPath('parsed.name', 'Hiếu')
            ->assertJsonPath('parsed.summary', 'Khách: Hiếu | Thích website màu đỏ | Chọn gói Website Giới Thiệu.');

        $this->assertStringContainsString("# TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ\nKhách: Hiếu | Thích website màu đỏ", (string) $simRes->json('system_prompt'));

        // 3. Logs table & tabbed Detail Modal render Satek fields cleanly
        $satekLog = CfRequestLog::query()->latest('id')->firstOrFail();
        $parsed = $satekLog->parsedSatekResponse();
        $this->assertNotNull($parsed);
        $this->assertSame('Hiếu', $parsed['name']);
        $this->assertSame('Khách: Hiếu | Thích website màu đỏ | Chọn gói Website Giới Thiệu.', $parsed['summary']);

        $this->get('/admin?tab=logs')
            ->assertOk()
            ->assertSee('data-log-tab="summary"', false)
            ->assertSee('data-log-tab="messages"', false)
            ->assertSee('data-log-tab="reasoning"', false)
            ->assertSee('id="log-val-summary"', false)
            ->assertSee('id="log-summary-status-pill"', false)
            ->assertSee('id="log-prev-summary-wrap"', false)
            ->assertSee('id="log-val-name"', false)
            ->assertSee('id="log-val-phone"', false)
            ->assertSee('Lead: Hiếu')
            ->assertSee('Summary:');
    }

    public function test_logs_filter_by_quick_ranges_and_custom_date_range(): void
    {
        config([
            'admin.accounts' => [
                'admin@example.com' => [
                    'email' => 'admin@example.com',
                    'password' => 'secret123',
                ],
            ],
        ]);
        $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'secret123',
        ])->assertRedirect('/admin');

        $now = now();
        $samples = [
            ['msg' => 'LOG_30MIN_AGO', 'at' => $now->copy()->subMinutes(30)],
            ['msg' => 'LOG_12H_AGO', 'at' => $now->copy()->subHours(12)],
            ['msg' => 'LOG_3DAYS_AGO', 'at' => $now->copy()->subDays(3)],
            ['msg' => 'LOG_15DAYS_AGO', 'at' => $now->copy()->subDays(15)],
            ['msg' => 'LOG_90DAYS_AGO', 'at' => $now->copy()->subDays(90)],
            ['msg' => 'LOG_400DAYS_AGO', 'at' => $now->copy()->subDays(400)],
        ];

        foreach ($samples as $row) {
            $log = CfRequestLog::query()->create([
                'cf_key_label' => 'LUNA1',
                'model' => 'gpt-6-luna',
                'status_code' => 200,
                'duration_ms' => 120,
                'request_messages' => [['role' => 'user', 'content' => $row['msg']]],
                'response_text' => 'OK '.$row['msg'],
            ]);
            CfRequestLog::query()->whereKey($log->id)->update(['created_at' => $row['at']]);
        }

        // Mặc định để Tất cả trong dropdown khoảng thời gian
        $this->get('/admin?tab=logs')
            ->assertOk()
            ->assertSee('id="log-range-select"', false)
            ->assertSee('<option value="all" selected>Tất cả</option>', false)
            ->assertSee('LOG_400DAYS_AGO');

        // 1 giờ gần nhất
        $this->get('/admin?tab=logs&range=1h')
            ->assertOk()
            ->assertSee('LOG_30MIN_AGO')
            ->assertDontSee('LOG_12H_AGO');

        // 1 ngày gần nhất -> KPI Card 4 vẫn giữ tổng 6 lượt chat và hiện badge Lọc 2
        $this->get('/admin?tab=logs&range=1d')
            ->assertOk()
            ->assertSee('LOG_30MIN_AGO')
            ->assertSee('LOG_12H_AGO')
            ->assertDontSee('LOG_3DAYS_AGO')
            ->assertSee('Lọc 2')
            ->assertSee('Đang lọc 2 dòng');

        // 1 tuần gần nhất
        $this->get('/admin?tab=logs&range=7d')
            ->assertOk()
            ->assertSee('LOG_3DAYS_AGO')
            ->assertDontSee('LOG_15DAYS_AGO');

        // 1 tháng gần nhất
        $this->get('/admin?tab=logs&range=30d')
            ->assertOk()
            ->assertSee('LOG_15DAYS_AGO')
            ->assertDontSee('LOG_90DAYS_AGO');

        // 1 năm gần nhất
        $this->get('/admin?tab=logs&range=1y')
            ->assertOk()
            ->assertSee('LOG_90DAYS_AGO')
            ->assertDontSee('LOG_400DAYS_AGO');

        // Tất cả
        $this->get('/admin?tab=logs&range=all')
            ->assertOk()
            ->assertSee('LOG_400DAYS_AGO');

        // Lọc theo ngày tùy chọn (VN GMT+7)
        $targetDay = $now->copy()->subDays(15)->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d');
        $this->get("/admin?tab=logs&date_from={$targetDay}&date_to={$targetDay}")
            ->assertOk()
            ->assertSee('LOG_15DAYS_AGO')
            ->assertDontSee('LOG_30MIN_AGO')
            ->assertDontSee('LOG_90DAYS_AGO');
    }

    public function test_settings_tab_persists_luna_billing_to_db_and_updates_pool_summary(): void
    {
        config([
            'admin.accounts' => [
                'admin@example.com' => [
                    'email' => 'admin@example.com',
                    'password' => 'secret123',
                ],
            ],
            'cloudflare.env_keys' => [
                ['provider' => 'luna', 'name' => 'LUNA1', 'account_id' => 'openai', 'api_token' => 'sk-test-settings'],
            ],
            'cloudflare.luna_budget_usd' => 5.0,
            'cloudflare.luna_usd_to_vnd' => 25500,
        ]);

        $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'secret123',
        ])->assertRedirect('/admin');

        $this->get('/admin?tab=settings')
            ->assertOk()
            ->assertSee('Ngân sách &amp; Đơn giá OpenAI Luna', false)
            ->assertSee('data-log-tab="context"', false);

        $this->post('/admin/settings/luna-billing', [
            'budget_usd' => '20',
            'usd_to_vnd' => '26000',
            'budget_since' => '2026-12-01',
            'price_input_per_1m' => '0.12',
            'price_cached_input_per_1m' => '0.02',
            'price_output_per_1m' => '0.60',
        ])->assertRedirect(route('admin.dashboard', ['tab' => 'settings']));

        $summary = app(\App\Services\Cloudflare\CfKeyPoolService::class)->poolUsageSummary();
        $this->assertSame(20.0, (float) $summary['luna_budget_usd']);
        $this->assertSame(520000, (int) $summary['luna_budget_vnd']);
        $this->assertSame(26000, (int) $summary['luna_usd_to_vnd']);

        // Reset back to .env defaults cleanly
        $this->post('/admin/settings/luna-billing', [
            'reset_defaults' => '1',
        ])->assertRedirect(route('admin.dashboard', ['tab' => 'settings']));

        $afterReset = app(\App\Services\Cloudflare\CfKeyPoolService::class)->poolUsageSummary();
        $this->assertSame(5.0, (float) $afterReset['luna_budget_usd']);
        $this->assertSame(127500, (int) $afterReset['luna_budget_vnd']);
    }
}
