<?php

namespace Tests\Feature;

use App\Models\CfKey;
use App\Models\CfRequestLog;
use App\Models\User;
use App\Services\Cloudflare\CfKeyPoolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatCompletionsPoolTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_ok(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'default_model' => '@cf/openai/gpt-oss-120b',
                'database' => 'connected',
            ]);
    }

    public function test_chat_completions_requires_sanctum_token(): void
    {
        $this->postJson('/api/chat/completions', [
            'messages' => [
                ['role' => 'user', 'content' => 'Hello'],
            ],
        ])->assertUnauthorized();
    }

    public function test_chat_completions_uses_default_gpt_oss_120b_and_logs_usage(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $key = CfKey::create([
            'name' => 'acc-1',
            'account_id' => '11111111111111111111111111111111',
            'api_token' => 'cf-secret-token-1111',
            'is_active' => true,
        ]);

        Http::fake([
            'https://api.cloudflare.com/client/v4/accounts/11111111111111111111111111111111/ai/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-test-1',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [
                    [
                        'index' => 0,
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Xin chao! Day la phan hoi tu gpt-oss-120b.',
                        ],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => [
                    'prompt_tokens' => 12,
                    'completion_tokens' => 18,
                    'total_tokens' => 30,
                ],
            ], 200),
        ]);

        $response = $this->postJson('/api/chat/completions', [
            'messages' => [
                ['role' => 'user', 'content' => 'Chao ban'],
            ],
        ]);

        $response->assertOk()
            ->assertHeader('X-CF-Pool-Key', 'acc-1')
            ->assertJsonPath('model', '@cf/openai/gpt-oss-120b')
            ->assertJsonPath('choices.0.message.content', 'Xin chao! Day la phan hoi tu gpt-oss-120b.');

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->hasHeader('Authorization', 'Bearer cf-secret-token-1111')
                && $data['model'] === '@cf/openai/gpt-oss-120b'
                && $data['reasoning_effort'] === 'low'
                && $data['stream'] === false;
        });

        $this->assertSame(1, $key->fresh()->success_count);
        $this->assertDatabaseHas('cf_request_logs', [
            'cf_key_id' => $key->id,
            'model' => '@cf/openai/gpt-oss-120b',
            'status_code' => 200,
            'total_tokens' => 30,
        ]);
    }

    public function test_v1_alias_route_and_model_alias_work(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        CfKey::create([
            'name' => 'acc-alias',
            'account_id' => '22222222222222222222222222222222',
            'api_token' => 'cf-secret-token-2222',
            'is_active' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-alias',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [
                    ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'OK'], 'finish_reason' => 'stop'],
                ],
            ], 200),
        ]);

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'gpt-oss-120b',
            'reasoning_effort' => 'medium',
            'messages' => [
                ['role' => 'user', 'content' => 'Ping'],
            ],
        ])->assertOk();

        Http::assertSent(fn (Request $request): bool => $request->data()['model'] === '@cf/openai/gpt-oss-120b'
            && $request->data()['reasoning_effort'] === 'medium');
    }

    public function test_stream_true_is_rejected_with_422(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $this->postJson('/api/chat/completions', [
            'stream' => true,
            'messages' => [
                ['role' => 'user', 'content' => 'Hello'],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'unsupported_stream');
    }

    public function test_pool_rotates_round_robin_across_active_keys(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        CfKey::create([
            'name' => 'acc-1',
            'account_id' => '11111111111111111111111111111111',
            'api_token' => 'token-1',
            'is_active' => true,
        ]);

        CfKey::create([
            'name' => 'acc-2',
            'account_id' => '22222222222222222222222222222222',
            'api_token' => 'token-2',
            'is_active' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-rr',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [
                    ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'OK'], 'finish_reason' => 'stop'],
                ],
            ], 200),
        ]);

        $first = $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => '1']],
        ])->assertOk()->headers->get('X-CF-Pool-Key');

        $second = $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => '2']],
        ])->assertOk()->headers->get('X-CF-Pool-Key');

        $this->assertSame('acc-1', $first);
        $this->assertSame('acc-2', $second);
    }

    public function test_pool_fails_over_on_4006_exhaustion_and_skips_exhausted_key(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $key1 = CfKey::create([
            'name' => 'acc-1',
            'account_id' => '11111111111111111111111111111111',
            'api_token' => 'token-1',
            'is_active' => true,
        ]);

        $key2 = CfKey::create([
            'name' => 'acc-2',
            'account_id' => '22222222222222222222222222222222',
            'api_token' => 'token-2',
            'is_active' => true,
        ]);

        Http::fake([
            'https://api.cloudflare.com/client/v4/accounts/11111111111111111111111111111111/*' => Http::response([
                'success' => false,
                'errors' => [
                    ['code' => 4006, 'message' => 'AiError: you have used up your daily free allocation of 10,000 neurons'],
                ],
            ], 429),
            'https://api.cloudflare.com/client/v4/accounts/22222222222222222222222222222222/*' => Http::response([
                'id' => 'chatcmpl-failover',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [
                    ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Recovered by acc-2'], 'finish_reason' => 'stop'],
                ],
            ], 200),
        ]);

        $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'Test failover']],
        ])->assertOk()
            ->assertHeader('X-CF-Pool-Key', 'acc-2')
            ->assertJsonPath('choices.0.message.content', 'Recovered by acc-2');

        $key1->refresh();
        $this->assertNotNull($key1->exhausted_until);
        $this->assertSame('4006', $key1->last_error_code);
        $this->assertSame('exhausted', app(CfKeyPoolService::class)->statusOf($key1));
        $this->assertSame(1, $key2->fresh()->success_count);

        // Next call should go directly to acc-2 without hitting acc-1 again
        $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'Second call']],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'acc-2');

        $this->assertSame(1, CfRequestLog::where('cf_key_id', $key1->id)->count());
        $this->assertSame(2, CfRequestLog::where('cf_key_id', $key2->id)->count());
    }

    public function test_pool_marks_429_cooldown_and_401_disabled(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $key1 = CfKey::create([
            'name' => 'acc-bad',
            'account_id' => '11111111111111111111111111111111',
            'api_token' => 'bad-token',
            'is_active' => true,
        ]);

        $key2 = CfKey::create([
            'name' => 'acc-rate',
            'account_id' => '22222222222222222222222222222222',
            'api_token' => 'rate-token',
            'is_active' => true,
        ]);

        $key3 = CfKey::create([
            'name' => 'acc-good',
            'account_id' => '33333333333333333333333333333333',
            'api_token' => 'good-token',
            'is_active' => true,
        ]);

        Http::fake([
            'https://api.cloudflare.com/client/v4/accounts/11111111111111111111111111111111/*' => Http::response([
                'errors' => [['code' => 10000, 'message' => 'Authentication error']],
            ], 401),
            'https://api.cloudflare.com/client/v4/accounts/22222222222222222222222222222222/*' => Http::response([
                'errors' => [['code' => 429, 'message' => 'Rate limit exceeded']],
            ], 429),
            'https://api.cloudflare.com/client/v4/accounts/33333333333333333333333333333333/*' => Http::response([
                'id' => 'chatcmpl-ok',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [
                    ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Handled by acc-good'], 'finish_reason' => 'stop'],
                ],
            ], 200),
        ]);

        $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ])->assertOk()->assertHeader('X-CF-Pool-Key', 'acc-good');

        $this->assertFalse($key1->fresh()->is_active);
        $this->assertNotNull($key2->fresh()->cooldown_until);
        $this->assertSame(1, $key3->fresh()->success_count);
    }

    public function test_returns_503_when_no_pool_keys_are_available(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $this->postJson('/api/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ])->assertStatus(503)
            ->assertJsonPath('error.code', 'pool_exhausted');
    }

    public function test_pool_status_and_models_endpoints_do_not_expose_raw_secrets(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        CfKey::create([
            'name' => 'acc-secret',
            'account_id' => 'abcdef1234567890abcdef1234567890',
            'api_token' => 'super-secret-cf-token-xyz9',
            'is_active' => true,
        ]);

        $statusResponse = $this->getJson('/api/pool/status')->assertOk();
        $statusResponse->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('keys.0.account_id_masked', 'abcd...7890')
            ->assertJsonPath('keys.0.token_masked', 'supe...xyz9');

        $this->assertStringNotContainsString('super-secret-cf-token-xyz9', $statusResponse->getContent());

        $this->getJson('/api/v1/models')
            ->assertOk()
            ->assertJsonPath('data.0.id', '@cf/openai/gpt-oss-120b');
    }
}
