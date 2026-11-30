<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\User;
use App\Models\WidgetClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SatekSharedChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_simple_widget_form_and_serve_config_for_cdn(): void
    {
        config([
            'admin.accounts' => [
                'admin@admin.com' => [
                    'email' => 'admin@admin.com',
                    'password' => 'admin',
                ],
            ],
        ]);

        $this->post('/admin/login', [
            'email' => 'admin@admin.com',
            'password' => 'admin',
        ])->assertRedirect('/admin');

        $this->post('/admin/widgets', [
            'name' => 'Vi Tra Sau',
            'allowed_domains' => 'vitrasau.info.vn',
            'allow_localhost' => '1',
            'bot_name' => 'Tư vấn ViTraSau',
            'welcome_message' => 'Xin chào anh/chị!',
            'primary_color' => '#10b981',
            'position' => 'bottom-left',
            'reasoning_effort' => 'medium',
            'daily_limit' => 300,
            'system_prompt' => 'Chỉ tư vấn về ViTraSau.',
        ])->assertRedirect('/admin');

        $widget = WidgetClient::where('widget_id', 'vi-tra-sau')->firstOrFail();

        $this->assertSame('bottom-left', $widget->position);
        $this->assertSame('#10b981', $widget->primary_color);
        $chatbox = $widget->resolvedChatboxConfig();
        $this->assertSame('bottom_left', $chatbox['position']);
        $this->assertSame('Tư vấn ViTraSau', $chatbox['assistantName']);
        $this->assertSame('Xin chào anh/chị!', $chatbox['welcomeMessage']);

        $this->get('/admin')
            ->assertOk()
            ->assertSee($widget->site_code)
            ->assertSee('widget.iife.js');

        // Verify /v1/shared/chats/config returns matching Satek config including www subdomain match
        $res = $this->withHeaders([
            'code' => $widget->site_code,
            'Referer' => 'https://www.vitrasau.info.vn/sim-dep',
        ])->getJson('/v1/shared/chats/config')
            ->assertOk()
            ->assertJsonPath('data.assistantName', 'Tư vấn ViTraSau')
            ->assertJsonPath('data.brandColor', '#10b981')
            ->assertJsonPath('data.position', 'bottom_left')
            ->assertJsonPath('data.realtime.namespace', '')
            ->assertJsonPath('data.realtime.token', '');

        $this->assertStringNotContainsString('Chỉ tư vấn về ViTraSau.', $res->getContent());
    }

    public function test_shared_chat_two_step_flow_and_descending_history_pagination(): void
    {
        config([
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
            ],
        ]);

        $widget = WidgetClient::create([
            'name' => 'Vi Tra Sau',
            'site_code' => 'AIIAnNk6oKDusFM8Ho8V',
            'widget_id' => 'vitrasau-info-vn',
            'allowed_domains' => 'vitrasau.info.vn',
            'allow_localhost' => true,
            'bot_name' => 'ViTraSau Bot',
            'primary_color' => '#3b82f6',
            'position' => 'bottom-right',
            'system_prompt' => 'Trả lời ngắn gọn bằng tiếng Việt.',
            'reasoning_effort' => 'low',
            'daily_limit' => 2,
            'is_active' => true,
        ]);

        // 1. Disallowed external origin -> 403
        $this->withHeaders([
            'code' => 'AIIAnNk6oKDusFM8Ho8V',
            'Origin' => 'https://attacker.example',
        ])->postJson('/v1/shared/chats/0/messages', [
            'role' => 'user',
            'content' => 'Xin chao',
        ])->assertForbidden();

        // 2. Step A: Widget sends user message with chatId=0
        $userRes = $this->withHeaders([
            'code' => 'AIIAnNk6oKDusFM8Ho8V',
            'Origin' => 'https://vitrasau.info.vn',
        ])->postJson('/v1/shared/chats/0/messages', [
            'role' => 'user',
            'content' => '0912345678 tư vấn giúp tôi',
        ])->assertCreated()
            ->assertJsonPath('data.role', 'user')
            ->assertJsonPath('data.chat.data.bot', true);

        $chatId = (int) $userRes->json('data.chat_id');
        $this->assertGreaterThan(0, $chatId);

        // Next turn pure phone captures chat.phone
        $this->withHeaders([
            'code' => 'AIIAnNk6oKDusFM8Ho8V',
            'Origin' => 'https://vitrasau.info.vn',
        ])->postJson("/v1/shared/chats/{$chatId}/messages", [
            'role' => 'user',
            'content' => '0912345678',
        ])->assertCreated();

        $this->assertSame('0912345678', Chat::findOrFail($chatId)->phone);

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-satek-1',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [
                    ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Chào anh/chị, em đã ghi nhận số 0912345678 ạ!'], 'finish_reason' => 'stop'],
                ],
                'usage' => ['prompt_tokens' => 25, 'completion_tokens' => 18, 'total_tokens' => 43],
            ], 200),
        ]);

        // 3. Step B: Widget triggers AI reply (role=system, no content)
        $this->withHeaders([
            'code' => 'AIIAnNk6oKDusFM8Ho8V',
            'Origin' => 'https://vitrasau.info.vn',
        ])->postJson("/v1/shared/chats/{$chatId}/messages?include=chat.user,user", [
            'role' => 'system',
        ])->assertCreated()
            ->assertJsonPath('data.role', 'system')
            ->assertJsonPath('data.chat_id', $chatId)
            ->assertJsonPath('data.token_used', 43)
            ->assertJsonPath('data.content', 'Chào anh/chị, em đã ghi nhận số 0912345678 ạ!');

        Http::assertSent(function (Request $req): bool {
            $msgs = $req->data()['messages'];

            return $msgs[0]['role'] === 'system'
                && $msgs[0]['content'] === 'Trả lời ngắn gọn bằng tiếng Việt.'
                && $msgs[1]['role'] === 'user';
        });

        // 4. GET history returns descending order + pagination metadata
        $history = $this->withHeaders([
            'code' => 'AIIAnNk6oKDusFM8Ho8V',
            'Origin' => 'https://vitrasau.info.vn',
        ])->getJson("/v1/shared/chats/{$chatId}/messages?limit=2&page=1&orderBy=id&sortedBy=desc")
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 3)
            ->assertJsonPath('meta.pagination.total_pages', 2);

        $ids = array_column($history->json('data'), 'id');
        $this->assertGreaterThan($ids[1], $ids[0]);
        $this->assertSame('system', $history->json('data.0.role'));

        // 5. Also test /api/v1/shared/chats/config route works identically
        $this->withHeaders([
            'code' => 'AIIAnNk6oKDusFM8Ho8V',
            'Origin' => 'https://vitrasau.info.vn',
        ])->getJson('/api/v1/shared/chats/config?chat_id='.$chatId)
            ->assertOk()
            ->assertJsonPath('data.chat.data.id', $chatId);

        // 6. Hitting daily limit returns 429 on AI turn so widget can trigger fallback UX
        $this->withHeaders([
            'code' => 'AIIAnNk6oKDusFM8Ho8V',
            'Origin' => 'https://vitrasau.info.vn',
        ])->postJson("/v1/shared/chats/{$chatId}/messages", ['role' => 'system'])
            ->assertCreated();

        $this->withHeaders([
            'code' => 'AIIAnNk6oKDusFM8Ho8V',
            'Origin' => 'https://vitrasau.info.vn',
        ])->postJson("/v1/shared/chats/{$chatId}/messages", ['role' => 'system'])
            ->assertStatus(429);

        $this->assertDatabaseCount('chat_messages', 4);
        $this->assertGreaterThan(0, ChatMessage::where('chat_id', $chatId)->where('role', 'system')->firstOrFail()->token_used);
    }

    public function test_shared_media_upload_endpoint(): void
    {
        WidgetClient::create([
            'name' => 'Media Site',
            'site_code' => 'MEDIA123',
            'widget_id' => 'media-site',
            'allowed_domains' => 'vitrasau.info.vn',
            'allow_localhost' => true,
            'is_active' => true,
        ]);

        $file = UploadedFile::fake()->image('photo.png', 100, 100);

        $response = $this->withHeaders([
            'Origin' => 'https://vitrasau.info.vn',
            'X-Widget-ID' => 'media-site',
        ])->post('/v1/media', [
            'files' => [$file],
        ]);

        $response->assertCreated();
        $url = (string) $response->json('data.0.url');
        $this->assertStringContainsString('/uploads/chat-media/', $url);

        $relativePath = ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        $fullPath = public_path($relativePath);
        $this->assertFileExists($fullPath);
        File::delete($fullPath);
    }

    public function test_gemini_dropin_addon_translates_satek_gemini_service_payload_and_schema(): void
    {
        $user = User::factory()->create();
        $plainToken = $user->createToken('satek-gemini-addon')->plainTextToken;

        config([
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
            ],
        ]);

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-gem-1',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [
                    [
                        'index' => 0,
                        'message' => [
                            'role' => 'assistant',
                            'content' => '{"reply":"Chào anh Hùng!","name":"Hùng","phone":"0912345678","summary":"Khách để lại SĐT"}',
                        ],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 25, 'total_tokens' => 75],
            ], 200),
        ]);

        $response = $this->postJson('/v1beta/models/gemini-2.5-flash:generateContent?key='.urlencode($plainToken), [
            'system_instruction' => [
                'parts' => [
                    'text' => 'Bạn là trợ lý tư vấn của Satek.',
                ],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => 'Mình là Hùng 0912345678'],
                        ['inlineData' => ['mimeType' => 'image/png', 'data' => 'ZmFrZQ==']],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.2,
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
        ])->assertOk()
            ->assertHeader('X-CF-Pool-Key', 'KEY1')
            ->assertJsonPath('usageMetadata.totalTokenCount', 75);

        $jsonText = (string) $response->json('candidates.0.content.parts.0.text');
        $parsed = json_decode($jsonText, true);
        $this->assertSame('Chào anh Hùng!', $parsed['reply']);
        $this->assertSame('Hùng', $parsed['name']);
        $this->assertSame('0912345678', $parsed['phone']);

        Http::assertSent(function (Request $req): bool {
            $body = $req->data();

            return $body['model'] === '@cf/openai/gpt-oss-120b'
                && $body['messages'][0]['role'] === 'system'
                && str_contains($body['messages'][1]['content'], 'Mình là Hùng')
                && str_contains($body['messages'][1]['content'], 'image/png')
                && $body['response_format']['type'] === 'json_schema'
                && $body['response_format']['json_schema']['schema']['properties']['name']['type'] === ['string', 'null'];
        });

        // Reject invalid API key with Gemini 401 format
        $this->postJson('/v1beta/models/gemini-2.5-flash:generateContent?key=bad-token', [
            'contents' => [['role' => 'user', 'parts' => [['text' => 'Hi']]]],
        ])->assertStatus(401)->assertJsonPath('error.status', 'UNAUTHENTICATED');
    }

    public function test_openai_addon_normalizes_image_url_parts_for_gpt_oss(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        config([
            'cloudflare.env_keys' => [
                ['name' => 'KEY1', 'account_id' => 'aaaa1111aaaa1111aaaa1111aaaa1111', 'api_token' => 'env-token-1'],
            ],
        ]);

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-oai-1',
                'object' => 'chat.completion',
                'created' => 1764468000,
                'model' => '@cf/openai/gpt-oss-120b',
                'choices' => [
                    ['index' => 0, 'message' => ['role' => 'assistant', 'content' => '{"reply":"Đã nhận ảnh"}'], 'finish_reason' => 'stop'],
                ],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 10, 'total_tokens' => 30],
            ], 200),
        ]);

        $this->postJson('/api/v1/chat/completions', [
            'model' => '@cf/openai/gpt-oss-120b',
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        ['type' => 'text', 'text' => 'Xem giúp mình ảnh này'],
                        ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,ZmFrZQ==']],
                    ],
                ],
            ],
        ])->assertOk();

        Http::assertSent(function (Request $req): bool {
            $sentContent = $req->data()['messages'][0]['content'];

            return is_string($sentContent)
                && str_contains($sentContent, 'Xem giúp mình ảnh này')
                && str_contains($sentContent, 'đính kèm 1 hình ảnh')
                && ($req->data()['max_tokens'] ?? null) === 2048;
        });
    }

    public function test_demo_page_renders_satek_mode_with_code_only(): void
    {
        $this->get('/demo?code=AIIAnNk6oKDusFM8Ho8V&mode=satek')
            ->assertOk()
            ->assertSee('/cdn/widget.iife.js')
            ->assertSee('AIIAnNk6oKDusFM8Ho8V')
            ->assertDontSee('data-api-url');

        $this->assertFileExists(public_path('cdn/ai-chat.js'));
        $this->assertFileExists(public_path('cdn/widget.iife.js'));
    }
}
