<?php

namespace Tests\Feature;

use App\Models\SimulatorProfile;
use App\Services\Satek\GuardPromptDirectiveBuilder;
use App\Services\Satek\ReplyPostProcessors\ToneWarmthGuardProcessor;
use App\Services\Satek\SatekChatGuardService;
use App\Services\Satek\ToneWarmthSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ToneWarmthGuardAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_tone_warmth_processor_softens_robotic_refusal_hides_doc_leak_and_strips_gpt_sycophancy(): void
    {
        $processor = new ToneWarmthGuardProcessor;

        $ctxFormalFriendly = [
            'language' => 'vi',
            'tone_warmth_enabled' => true,
            'tone_warmth_mode' => ToneWarmthSettingsService::MODE_BALANCED,
            'parsed' => [
                'pronoun_register' => 'formal_peer',
                'response_style' => 'friendly',
            ],
        ];

        $coldRefusal = 'Tôi chưa có thông tin chi tiết về dịch vụ này trong tài liệu hiện có nên không thể xác nhận. Bạn có thể liên hệ hotline; nếu Bạn cần thêm thông tin hãy báo lại.';
        $out = $processor->inspectAndProcess($coldRefusal, $ctxFormalFriendly);

        $this->assertStringContainsString('Cảm ơn bạn đã quan tâm! Rất tiếc', $out['reply']);
        $this->assertStringNotContainsString('trong tài liệu hiện có', $out['reply']);
        $this->assertStringNotContainsString('nếu Bạn cần', $out['reply']);
        $this->assertStringContainsString('nếu bạn cần', $out['reply']);
        $this->assertNotEmpty($out['changes']);

        $sycophantic = 'Ồ, một câu hỏi cực kỳ xuất sắc! Tôi có thể giới thiệu gói tẩy trắng răng tại phòng khám với mức giá 2.500.000đ.';
        $outGpt = $processor->inspectAndProcess($sycophantic, $ctxFormalFriendly);

        $this->assertStringNotContainsString('cực kỳ xuất sắc', $outGpt['reply']);
        $this->assertStringContainsString('Tôi xin phép giới thiệu', $outGpt['reply']);
        $this->assertStringContainsString('2.500.000đ', $outGpt['reply']);
    }

    public function test_tone_warmth_processor_respects_toggle_off_direct_style_en_and_multi_tenant_warm_register(): void
    {
        $processor = new ToneWarmthGuardProcessor;
        $cold = 'Tôi chưa có dữ liệu xác nhận dịch vụ nha khoa nào được ưa chuộng nhất.';

        // Disabled -> exact passthrough
        $off = $processor->inspectAndProcess($cold, [
            'language' => 'vi',
            'tone_warmth_enabled' => false,
            'parsed' => ['pronoun_register' => 'formal_peer', 'response_style' => 'friendly'],
        ]);
        $this->assertSame($cold, $off['reply']);
        $this->assertSame([], $off['changes']);

        // Direct style -> exact passthrough (Zero Fluff honored)
        $direct = $processor->inspectAndProcess($cold, [
            'language' => 'vi',
            'tone_warmth_enabled' => true,
            'parsed' => ['pronoun_register' => 'formal_peer', 'response_style' => 'direct'],
        ]);
        $this->assertSame($cold, $direct['reply']);

        // Non-web multi-tenant Dental clinic with `warm` register (`Em/Anh-Chị`) -> adds polite "Dạ"
        $dentalRaw = 'Em gửi anh/chị bảng giá niềng răng mắc cài sứ từ 35.000.000đ.';
        $dentalWarm = $processor->inspectAndProcess($dentalRaw, [
            'language' => 'vi',
            'tone_warmth_enabled' => true,
            'tone_warmth_mode' => ToneWarmthSettingsService::MODE_GENTLE,
            'parsed' => ['pronoun_register' => 'warm', 'response_style' => 'friendly'],
        ]);
        $this->assertStringStartsWith('Dạ em gửi anh/chị', $dentalWarm['reply']);
        $this->assertStringEndsWith('ạ.', $dentalWarm['reply']);
    }

    public function test_f6_static_directive_and_kb_hash_isolate_warmth_toggle_for_prompt_and_faq_cache(): void
    {
        /** @var SatekChatGuardService $guard */
        $guard = app(SatekChatGuardService::class);
        /** @var GuardPromptDirectiveBuilder $builder */
        $builder = app(GuardPromptDirectiveBuilder::class);

        $payload = [
            'messages' => [
                [
                    'role' => 'system',
                    'content' => "# VAI TRÒ VÀ ĐỊNH DANH\nBạn là: Chuyên viên tư vấn Nha khoa Tâm An.\nCách xưng hô với khách hàng: Tôi/ Bạn (Trang Trọng, tiêu chuẩn).\nPhong cách trả lời: Thân thiện, nhiệt tình, ấm áp.\n\n<knowledge_base>\n<file name=\"bang_gia.txt\">Tẩy trắng răng: 2.500.000đ.</file>\n</knowledge_base>",
                ],
                ['role' => 'user', 'content' => 'Có dịch vụ dán sứ không bạn?'],
            ],
        ];

        $ctxOff = $guard->analyze($payload, ['tone_warmth_enabled' => false]);
        $ctxOn = $guard->analyze($payload, ['tone_warmth_enabled' => true]);

        $this->assertNotSame($ctxOff['kb_hash'], $ctxOn['kb_hash']);

        $splitOff = $builder->buildSplit($ctxOff);
        $splitOn = $builder->buildSplit($ctxOn);

        $this->assertStringNotContainsString('THÁI ĐỘ PHỤC VỤ', $splitOff['static']);
        $this->assertStringContainsString('THÁI ĐỘ PHỤC VỤ', $splitOn['static']);
        $this->assertStringNotContainsString('THÁI ĐỘ PHỤC VỤ', $splitOn['dynamic']);
    }

    public function test_admin_can_toggle_tone_warmth_and_run_real_ab_comparison_in_settings_tab(): void
    {
        config([
            'admin.accounts' => [
                'admin@example.com' => [
                    'email' => 'admin@example.com',
                    'password' => 'secret123',
                ],
            ],
            'cloudflare.env_keys' => [
                ['provider' => 'luna', 'name' => 'LUNA1', 'account_id' => 'openai-luna', 'api_token' => 'sk-test-luna'],
            ],
            'cloudflare.pool_strategy' => 'prod',
            'cloudflare.reranker_enabled' => false,
            'cloudflare.fast_router_enabled' => true,
            'cloudflare.hallucination_guard_enabled' => false,
            'cloudflare.output_quality_guard_enabled' => false,
        ]);

        $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'secret123',
        ])->assertRedirect('/admin');

        $this->get('/admin?tab=settings')
            ->assertOk()
            ->assertSee('Hiệu đính sự &ldquo;Ngoan&rdquo; (F6 + F7b)', false)
            ->assertSee('So sánh thực tế (Token thật)')
            ->assertSee('Ngân sách &amp; Đơn giá OpenAI Luna', false);

        // Toggle OFF via AJAX JSON
        $this->postJson(route('admin.settings.tone_warmth'), [
            'enabled' => false,
            'mode' => 'gentle',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('settings.enabled', false)
            ->assertJsonPath('settings.mode', 'gentle');

        $svc = app(ToneWarmthSettingsService::class);
        $svc->clearMemo();
        $this->assertFalse($svc->isEnabled());
        $this->assertSame('gentle', $svc->mode());

        // Toggle ON back
        $this->postJson(route('admin.settings.tone_warmth'), [
            'enabled' => true,
            'mode' => 'balanced',
        ])->assertOk()
            ->assertJsonPath('settings.enabled', true);

        $profile = SimulatorProfile::query()->create(SimulatorProfile::presetAttributes('dental'));

        $capturedPrompts = [];
        $callIdx = 0;
        Http::fake(function ($request) use (&$capturedPrompts, &$callIdx) {
            $body = $request->data();
            $sysMsg = '';
            foreach ((array) ($body['messages'] ?? []) as $m) {
                if (($m['role'] ?? '') === 'system') {
                    $sysMsg .= (string) ($m['content'] ?? '');
                }
            }
            $capturedPrompts[] = $sysMsg;
            $callIdx++;

            $replyText = $callIdx === 1
                ? 'Tôi chưa có thông tin chi tiết về dịch vụ cấy ghép AI trong tài liệu hiện có. Bạn có thể gọi hotline.'
                : 'Cảm ơn bạn đã quan tâm! Rất tiếc hiện tôi chưa có bảng thông tin chi tiết cho hạng mục này. Nếu tiện, bạn có thể để lại SĐT để chuyên viên liên hệ tư vấn kỹ hơn.';

            return Http::response([
                'id' => 'chatcmpl-ab-'.$callIdx,
                'model' => 'gpt-6-luna',
                'choices' => [[
                    'index' => 0,
                    'finish_reason' => 'stop',
                    'message' => [
                        'role' => 'assistant',
                        'content' => json_encode([
                            'reply' => $replyText,
                            'name' => null,
                            'phone' => null,
                            'summary' => null,
                        ], JSON_UNESCAPED_UNICODE),
                    ],
                ]],
                'usage' => [
                    'prompt_tokens' => 1200,
                    'completion_tokens' => 60,
                    'total_tokens' => 1260,
                    'prompt_tokens_details' => ['cached_tokens' => $callIdx === 2 ? 900 : 0],
                ],
            ], 200);
        });

        $resp = $this->postJson(route('admin.settings.tone_warmth.compare'), [
            'message' => 'Dịch vụ cấy ghép AI thì sao?',
            'profile_id' => $profile->id,
            'pronoun_override' => 'formal_peer',
            'mode' => 'balanced',
        ]);

        $resp->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('off.ok', true)
            ->assertJsonPath('on.ok', true)
            ->assertJsonPath('off.prompt_tokens', 1200)
            ->assertJsonPath('on.cached_tokens', 900);

        $this->assertCount(2, $capturedPrompts);
        $this->assertStringNotContainsString('THÁI ĐỘ PHỤC VỤ', $capturedPrompts[0]);
        $this->assertStringContainsString('THÁI ĐỘ PHỤC VỤ', $capturedPrompts[1]);
        $this->assertStringContainsString('trong tài liệu hiện có', (string) $resp->json('off.reply'));
        $this->assertStringContainsString('Cảm ơn bạn đã quan tâm', (string) $resp->json('on.reply'));
    }
}
