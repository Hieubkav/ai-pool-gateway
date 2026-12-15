<?php

namespace Tests\Feature;

use App\Models\CfRequestLog;
use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Satek\SatekChatGuardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PoolHydrationAndTokenBudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_pool_hydrates_daily_usage_and_exhausted_cf_keys_from_logs_after_cache_flush(): void
    {
        config()->set('cloudflare.env_keys', [
            [
                'provider' => 'cloudflare',
                'name' => 'KEY1',
                'account_id' => 'acc-1',
                'api_token' => 'tok-1',
            ],
            [
                'provider' => 'cloudflare',
                'name' => 'KEY2',
                'account_id' => 'acc-2',
                'api_token' => 'tok-2',
            ],
            [
                'provider' => 'groq',
                'name' => 'GROQ1',
                'account_id' => 'groq',
                'api_token' => 'gsk_test_key_1',
            ],
        ]);
        config()->set('cloudflare.daily_neurons_per_key', 10000);
        config()->set('cloudflare.groq_daily_tokens_per_key', 200000);
        config()->set('cloudflare.groq_daily_requests_per_key', 1000);

        // Earlier 429 on KEY1 followed by a newer 200 OK must keep KEY1 active!
        CfRequestLog::query()->create([
            'cf_key_label' => 'KEY1',
            'model' => '@cf/openai/gpt-oss-20b',
            'status_code' => 429,
            'duration_ms' => 150,
            'error_message' => 'AiError: you have used up your daily free allocation of 10,000 neurons',
        ]);

        CfRequestLog::query()->create([
            'cf_key_label' => 'KEY1',
            'model' => '@cf/openai/gpt-oss-20b',
            'status_code' => 200,
            'total_tokens' => 3000,
            'neurons' => 4500.0,
            'duration_ms' => 900,
        ]);

        CfRequestLog::query()->create([
            'cf_key_label' => 'KEY2',
            'model' => '@cf/openai/gpt-oss-20b',
            'status_code' => 429,
            'duration_ms' => 200,
            'error_message' => 'AiError: you have used up your daily free allocation of 10,000 neurons',
        ]);

        CfRequestLog::query()->create([
            'cf_key_label' => 'GROQ1',
            'model' => 'openai/gpt-oss-20b',
            'status_code' => 200,
            'total_tokens' => 60000,
            'neurons' => 0.0,
            'duration_ms' => 700,
        ]);

        CfRequestLog::query()->create([
            'cf_key_label' => 'GROQ1',
            'model' => 'openai/gpt-oss-120b',
            'status_code' => 200,
            'total_tokens' => 40000,
            'neurons' => 0.0,
            'duration_ms' => 1100,
        ]);

        // Simulate `php artisan optimize:clear` wiping all cache counters
        Cache::flush();

        $pool = new CfKeyPoolService();
        $keys = $pool->allKeys()->keyBy('name');

        $k1Usage = $pool->usageOf($keys['KEY1']);
        $this->assertSame(4500.0, $k1Usage['neurons_used']);
        $this->assertSame(45.0, $k1Usage['percent']);
        $this->assertSame('active', $pool->statusOf($keys['KEY1']));

        $this->assertSame('exhausted', $pool->statusOf($keys['KEY2']));
        $this->assertSame(100.0, $pool->usageOf($keys['KEY2'])['percent']);

        $g1Usage20b = $pool->usageOf($keys['GROQ1'], 'openai/gpt-oss-20b');
        $g1Usage120b = $pool->usageOf($keys['GROQ1'], 'openai/gpt-oss-120b');
        $g1Overall = $pool->usageOf($keys['GROQ1']);
        $this->assertSame(60000, $g1Usage20b['tokens_used']);
        $this->assertSame(40000, $g1Usage120b['tokens_used']);
        $this->assertSame(100000, $g1Overall['tokens_used']);
        // Multi-bucket Groq key scales combined limit to 2 x 200,000 = 400,000 tok and 2 x 1,000 = 2,000 req
        $this->assertSame(400000, $g1Overall['tokens_limit']);
        $this->assertSame(2000, $g1Overall['limit']);
        $this->assertSame(25.0, $g1Overall['percent']);

        // Exhausted KEY2 must be skipped automatically on candidate selection
        $pickedNames = $pool->pickCandidates(5, [], '@cf/openai/gpt-oss-20b')->pluck('name')->all();
        $this->assertNotContains('KEY2', $pickedNames);
        $this->assertContains('KEY1', $pickedNames);
        $this->assertContains('GROQ1', $pickedNames);

        // Explicit admin resetAll() must unlock KEY2 without immediately re-hydrating exhaustion
        $pool->resetAll();
        $this->assertSame('active', $pool->statusOf($keys['KEY2']));
    }

    public function test_preprocessor_trims_long_history_and_compacts_older_assistant_turns_multi_tenant(): void
    {
        config()->set('cloudflare.max_history_messages', 6);

        /** @var SatekChatGuardService $guard */
        $guard = app(SatekChatGuardService::class);

        $verboseOldReply = str_repeat('Bảng giá niềng răng mắc cài kim loại 25.000.000đ, mắc cài sứ 35.000.000đ, Invisalign 65.000.000đ. ', 6);
        $immediatePrevReply = str_repeat('Gói tẩy trắng răng Laser Whitening có giá 2.500.000đ, bảo hành 12 tháng tại phòng khám. ', 6);

        $payload = [
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'chat_reply',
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
            'messages' => [
                [
                    'role' => 'system',
                    'content' => "# VAI TRÒ\nBạn là: Chuyên viên tư vấn Nha khoa Tâm An.\n- Cách xưng hô: Em/ Anh-Chị\n- Phong cách trả lời: Chuyên nghiệp, súc tích\n\n# TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ\n[KH: Minh - 0912345678] Chốt: niềng răng, ngân sách 30 triệu\n\n<knowledge_base>\nTẩy trắng răng: 2.500.000đ.\n</knowledge_base>",
                ],
                ['role' => 'user', 'content' => 'Tin cũ 1'],
                ['role' => 'assistant', 'content' => $verboseOldReply],
                ['role' => 'user', 'content' => 'Tin cũ 2'],
                ['role' => 'assistant', 'content' => $verboseOldReply],
                ['role' => 'user', 'content' => 'Tin cũ 3'],
                ['role' => 'assistant', 'content' => $verboseOldReply],
                ['role' => 'user', 'content' => 'Tin cũ 4'],
                ['role' => 'assistant', 'content' => $verboseOldReply],
                ['role' => 'user', 'content' => 'Tẩy trắng răng giá bao nhiêu?'],
                ['role' => 'assistant', 'content' => $immediatePrevReply],
                ['role' => 'user', 'content' => 'Làm mất bao lâu vậy em?'],
            ],
        ];

        $ctx = $guard->analyze($payload);
        $processed = $guard->preProcessPayload($payload, $ctx);
        $msgs = $processed['messages'];

        // 1 system + 6 history + 1 latest user = 8 messages (trimmed from 12!)
        $this->assertCount(8, $msgs);
        $this->assertSame('system', $msgs[0]['role']);
        $this->assertSame('Làm mất bao lâu vậy em?', $msgs[7]['content']);

        // Immediately preceding assistant turn stays intact (> 400 chars)
        $this->assertSame($immediatePrevReply, $msgs[6]['content']);

        // Older assistant turns are compacted (<= 325 chars with ellipsis)
        $this->assertLessThanOrEqual(325, mb_strlen($msgs[4]['content'], 'UTF-8'));
        $this->assertStringEndsWith('…', $msgs[4]['content']);

        // Clean turn without typo omits Telex boilerplate
        $this->assertStringNotContainsString('CHỊU LỖI CHÍNH TẢ', $msgs[0]['content']);
    }
}
