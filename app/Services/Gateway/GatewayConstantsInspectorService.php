<?php

namespace App\Services\Gateway;

use App\Services\Nlp\LeadAndSummaryExtractor;
use App\Services\Satek\ReplyPostProcessors\ToneWarmthGuardProcessor;
use App\Services\Satek\ToneWarmthSettingsService;

/**
 * Single Source of Truth (SSOT) inspector for all domain-agnostic gateway constants & filters
 * displayed in the Admin "Hằng số & Bộ lọc" (?tab=constants) 6-tab read-only CRUD-style workbench.
 */
class GatewayConstantsInspectorService
{
    /**
     * Build the 6-group live constants snapshot directly from runtime classes, data files, and config.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $leadConsts = LeadAndSummaryExtractor::describeConstants();
        $synonymFile = app_path('Services/Nlp/Data/vietnamese_synonym_groups.php');
        /** @var list<list<string>> $rawSynonyms */
        $rawSynonyms = is_file($synonymFile) ? require $synonymFile : [];

        $synonymRows = [];
        $synonymTermCount = 0;
        foreach ($rawSynonyms as $group) {
            if (! is_array($group) || $group === []) {
                continue;
            }
            $terms = array_values(array_map('strval', $group));
            $synonymTermCount += count($terms);
            $synonymRows[] = [
                'head' => $terms[0],
                'terms' => $terms,
                'count' => count($terms),
            ];
        }

        $legacyMap = $leadConsts['legacy_mobile_prefix_map'];
        $legacyPairs = [];
        foreach ($legacyMap as $old => $new) {
            $legacyPairs[] = ['left' => (string) $old, 'right' => (string) $new];
        }

        $fakePhones = $leadConsts['fake_test_phones'];
        $invalidAscii = $leadConsts['invalid_name_keywords'];
        $invalidPhrases = $leadConsts['exact_diacritic_invalid_phrases'];
        $standaloneInvalid = $leadConsts['standalone_exact_invalid_words'];
        $multiInvalid = $leadConsts['exact_diacritic_invalid_words'];

        $filterFakePhones = (bool) config('cloudflare.filter_fake_phones', true);
        $hallucinationOn = (bool) config('cloudflare.hallucination_guard_enabled', true);
        $qualityOn = (bool) config('cloudflare.output_quality_guard_enabled', true);
        $faqCacheOn = (bool) config('cloudflare.faq_cache_enabled', true);
        $maxHistory = (int) config('cloudflare.max_history_messages', 6);
        $toneWarmthOn = app(ToneWarmthSettingsService::class)->isEnabled();

        return [
            'counts' => [
                'lead' => 8,
                'memory' => 9,
                'synonyms' => count($synonymRows),
                'synonym_terms' => $synonymTermCount,
                'f7a' => 11,
                'f7b' => 5,
                'cache_exclusions' => 6,
            ],
            'lead_rules' => [
                [
                    'key' => 'LEGACY_MOBILE_PREFIX_MAP',
                    'source' => 'LeadAndSummaryExtractor.php',
                    'title' => 'Đổi đầu số 11 → 10 số (Bộ TT&TT)',
                    'value' => count($legacyMap).' đầu số',
                    'desc' => 'Tự chuyển 016x → 03x, 0120/1/2/6/8 → 07x, 0123/4/5/7/9 → 08x, 0186/8 → 056/8, 0199 → 059.',
                    'why' => 'Nhiều khách hàng vẫn quen nhập đầu số 11 số cũ (016x/012x). Nếu không chuẩn hóa trước khi đẩy về CRM thì nhân viên không gọi điện hoặc tìm Zalo được.',
                    'items_type' => 'pairs',
                    'items_headers' => ['Đầu số cũ (11 số)', 'Đầu số mới (10 số)'],
                    'items' => $legacyPairs,
                    'enabled' => true,
                    'demo' => [
                        'badge' => 'Chuẩn hóa SĐT · 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách (gõ đầu số cũ 11 số)', 'text' => 'Liên hệ mình qua số 0168 456 7890 nhé'],
                            ['role' => 'system', 'tone' => 'ok', 'text' => '✓ Tự quy đổi 0168 → 038 → Lưu chuẩn: 0384567890'],
                            ['role' => 'bot', 'meta' => 'Trường phone gửi CRM', 'text' => 'phone = "0384567890" (đúng chuẩn 10 số VN)'],
                        ],
                    ],
                ],
                [
                    'key' => 'VN_PHONE_FORMAT_REGEX',
                    'source' => 'LeadAndSummaryExtractor.php',
                    'title' => 'Định dạng SĐT VN & quốc tế',
                    'value' => '10 số di động · 11 số 02x',
                    'desc' => 'Chấp nhận đầu số 03/05/07/08/09 (10 số), máy bàn 02x (11 số), tự đổi +84 / 0084 → 0.',
                    'why' => 'Tránh nhầm mã đơn hàng, số tài khoản, giá tiền hoặc dãy số ngẫu nhiên thành SĐT, đồng thời chuẩn hóa mọi cách gõ có dấu chấm/gạch ngang/+84.',
                    'items_type' => 'bullets',
                    'items' => [
                        'Tiền tố quốc tế VN: +84 / 0084 / 84 (11–14 số) → tự đổi thành đầu 0.',
                        'Di động VN chuẩn 10 số: ^0(?:3[2-9]|5[25689]|7[06-9]|8[1-9]|9[0-9])\\d{7}$',
                        'Cố định VN chuẩn 11 số: ^02\\d{9}$',
                        'Số quốc tế ngoài VN (+1, +44, +65...): giữ nguyên nếu đúng định dạng và không ảo.',
                    ],
                    'enabled' => true,
                    'demo' => [
                        'badge' => 'Chuẩn hóa SĐT · 0ms',
                        'tone' => 'cf',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách', 'text' => 'Số Zalo mình là +84 912.345.670'],
                            ['role' => 'system', 'tone' => 'cf', 'text' => '✓ Bóc dấu chấm & đổi +84 → 0912345670'],
                            ['role' => 'bot', 'meta' => 'Kết quả lưu', 'text' => 'phone = "0912345670" (loại số sai đầu số như 0111222333)'],
                        ],
                    ],
                ],
                [
                    'key' => 'FAKE_TEST_PHONES',
                    'source' => 'LeadAndSummaryExtractor.php',
                    'title' => 'Chặn SĐT ảo / số test',
                    'value' => count($fakePhones).' mẫu chặn',
                    'desc' => 'Từ chối lưu dãy số ảo phổ biến (0912345678, 0987654321, 0999999999, 0909090909...).',
                    'why' => 'Ngăn bot test hoặc khách gõ bừa số giả làm bẩn dữ liệu Lead trong CRM, nhưng không chặn nhầm số đẹp thật ngoài danh sách lặp toàn bộ.',
                    'items_type' => 'chips',
                    'items' => $fakePhones,
                    'enabled' => $filterFakePhones,
                    'demo' => [
                        'badge' => 'Chống rác CRM · 0ms',
                        'tone' => 'err',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách gõ số thử', 'text' => 'SĐT của mình là 0912345678'],
                            ['role' => 'system', 'tone' => 'err', 'text' => '✕ Trùng FAKE_TEST_PHONES → không lưu vào phone'],
                            ['role' => 'bot', 'meta' => 'Trường phone gửi CRM', 'text' => 'phone = null'],
                        ],
                    ],
                ],
                [
                    'key' => 'HOTLINE_EXCLUSION_GUARD',
                    'source' => 'LeadAndSummaryExtractor.php',
                    'title' => 'Loại trừ Hotline doanh nghiệp',
                    'value' => 'Đọc động từ KB',
                    'desc' => 'Không bao giờ lưu nhầm số hotline công ty (khi khách hỏi xác nhận) thành SĐT khách hàng.',
                    'why' => 'Khi khách hỏi "Hotline 0901 234 567 có phải số của bên bạn không?", AI dễ ghi nhầm số của chính shop thành SĐT khách. Hệ thống tự đối chiếu số trong tài liệu của từng tenant để loại trừ.',
                    'items_type' => 'bullets',
                    'items' => [
                        'Quét toàn bộ chuỗi số có trong <knowledge_base>, <qna_list> và system_prompt của tenant hiện tại.',
                        'Nếu SĐT trong tin nhắn khách trùng bất kỳ số nào thuộc tài liệu doanh nghiệp → bỏ qua (phone = null).',
                        'Từ chối trích xuất khi câu chỉ hỏi xác nhận hotline/tổng đài mà không có cụm tự xưng "số của tôi là...".',
                    ],
                    'enabled' => true,
                    'demo' => [
                        'badge' => 'Bảo vệ Lead · 0ms',
                        'tone' => 'warn',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách hỏi lại hotline shop', 'text' => 'Số hotline 0901 234 567 có phải số của bên bạn không?'],
                            ['role' => 'system', 'tone' => 'warn', 'text' => '🛡 Trùng số trong tài liệu doanh nghiệp → bỏ qua trích xuất phone'],
                            ['role' => 'bot', 'meta' => 'Kết quả lưu', 'text' => 'phone = null'],
                        ],
                    ],
                ],
                [
                    'key' => 'INVALID_NAME_KEYWORDS',
                    'source' => 'LeadAndSummaryExtractor.php',
                    'title' => 'Từ khóa kỹ thuật không phải tên',
                    'value' => count($invalidAscii).' từ khóa',
                    'desc' => 'Chặn từ ASCII không bao giờ là tên người Việt (bot, admin, shop, website, system, chatgpt...).',
                    'why' => 'Chặn các từ kỹ thuật/hệ thống và tên chatbot bị nhận nhầm làm họ tên khách, đã kiểm thử không ảnh hưởng hơn 100 họ và 200 tên Việt thật.',
                    'items_type' => 'chips',
                    'items' => $invalidAscii,
                    'enabled' => true,
                    'demo' => [
                        'badge' => 'Lọc Họ tên · 0ms',
                        'tone' => 'err',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách thử phá tên', 'text' => 'Tên tôi là system admin bot'],
                            ['role' => 'system', 'tone' => 'err', 'text' => '✕ Dính INVALID_NAME_KEYWORDS → bỏ qua'],
                            ['role' => 'bot', 'meta' => 'Trường name gửi CRM', 'text' => 'name = null'],
                        ],
                    ],
                ],
                [
                    'key' => 'EXACT_DIACRITIC_INVALID_PHRASES',
                    'source' => 'LeadAndSummaryExtractor.php',
                    'title' => 'Cụm chức danh / danh từ có dấu',
                    'value' => count($invalidPhrases).' cụm từ',
                    'desc' => 'Chặn "tư vấn", "trưởng phòng", "hiện tại", "giám đốc"... nhưng giữ nguyên "Từ Văn Nam", "Trường Phong".',
                    'why' => 'Nếu bỏ dấu tiếng Việt rồi mới lọc thì "tư vấn" sẽ chặn oan tên thật "Từ Văn Nam" và "trưởng phòng" chặn oan "Trường Phong". So khớp đúng dấu giải quyết triệt để lỗi này.',
                    'items_type' => 'chips',
                    'items' => $invalidPhrases,
                    'enabled' => true,
                    'demo' => [
                        'badge' => 'Lọc Họ tên · 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Case A · Chức danh', 'text' => 'Mình là trưởng phòng cần tư vấn'],
                            ['role' => 'system', 'tone' => 'err', 'text' => '✕ "trưởng phòng" / "tư vấn" → name = null'],
                            ['role' => 'user', 'meta' => 'Case B · Tên thật khác dấu', 'text' => 'Mình tên Trường Phong nhé'],
                            ['role' => 'system', 'tone' => 'ok', 'text' => '✓ Lưu chuẩn name = "Trường Phong"'],
                        ],
                    ],
                ],
                [
                    'key' => 'STANDALONE_EXACT_INVALID_WORDS',
                    'source' => 'LeadAndSummaryExtractor.php',
                    'title' => 'Từ đơn đứng riêng không phải tên',
                    'value' => count($standaloneInvalid).' từ đơn',
                    'desc' => 'Chặn "hiện", "hiệu", "chị", "mình", "nhà"... khi đứng một mình nhưng cho qua "Hiển", "Hiếu", "Chi", "Minh".',
                    'why' => 'Khi khách trả lời ngắn ("mình", "chị", "ok", "không"), bộ lọc có dấu giúp không ghi nhầm đại từ thành tên khách mà vẫn giữ an toàn tuyệt đối cho các tên 1 chữ như Hiếu, Minh, Chi, Dũng.',
                    'items_type' => 'chips',
                    'items' => $standaloneInvalid,
                    'enabled' => true,
                    'demo' => [
                        'badge' => 'Lọc Họ tên · 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách giới thiệu 1 chữ', 'text' => 'Gọi mình là Hiếu nhé'],
                            ['role' => 'system', 'tone' => 'ok', 'text' => '✓ "Hiếu" ≠ "hiệu" → Lưu chuẩn name = "Hiếu"'],
                        ],
                    ],
                ],
                [
                    'key' => 'EXACT_DIACRITIC_INVALID_WORDS',
                    'source' => 'LeadAndSummaryExtractor.php',
                    'title' => 'Từ có dấu cấm nằm trong cụm tên',
                    'value' => count($multiInvalid).' từ cấm',
                    'desc' => 'Loại các cụm ghép giả như "Tên Hiện Tại", "Không Có", "Của Mình", "Hoặc SĐT".',
                    'why' => 'Ngăn trường hợp khách hỏi "Tên của mình hiện tại là gì?" bị cắt nhầm cụm "Của Mình" hoặc "Hiện Tại" lưu vào trường họ tên.',
                    'items_type' => 'chips',
                    'items' => $multiInvalid,
                    'enabled' => true,
                    'demo' => [
                        'badge' => 'Lọc Họ tên · 0ms',
                        'tone' => 'warn',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách hỏi lại', 'text' => 'Tên của mình hiện tại chưa có à?'],
                            ['role' => 'system', 'tone' => 'warn', 'text' => '🛡 Chặn "của mình" / "hiện tại" → name = null'],
                        ],
                    ],
                ],
            ],
            'memory_rules' => [
                [
                    'key' => 'SLOT_INDUSTRY',
                    'source' => 'CustomerSpecState.php',
                    'title' => 'Ô 1 · Ngành hàng / Lĩnh vực',
                    'value' => '18 nhóm ngành',
                    'desc' => 'Ghi nhận ngành khách kinh doanh (nha khoa, mỹ phẩm, BĐS, nội thất, giáo dục, F&B...).',
                    'why' => 'Khách thường nêu ngành nghề ở lượt đầu rồi 20 lượt sau mới hỏi tư vấn gói phù hợp — khóa riêng ô ngành giúp bot không bao giờ quên.',
                    'items_type' => 'chips',
                    'items' => ['bán hàng', 'thương mại điện tử', 'mỹ phẩm', 'nha khoa', 'phòng khám', 'bất động sản', 'thời trang', 'nội thất', 'du lịch', 'y tế', 'thực phẩm', 'xây dựng', 'spa', 'thẩm mỹ', 'nhà hàng', 'f&b', 'giáo dục', 'tmđt'],
                    'enabled' => true,
                ],
                [
                    'key' => 'SLOT_PAGES',
                    'source' => 'CustomerSpecState.php',
                    'title' => 'Ô 2 · Số lượng trang / quy mô',
                    'value' => 'Ghi đè tại chỗ',
                    'desc' => 'Cập nhật khi khách đổi số trang (vd: 5 trang → 10 trang) mà không giữ giá trị cũ.',
                    'why' => 'Tránh bản tóm tắt chứa cả số cũ lẫn số mới gây mâu thuẫn ("5 trang | đổi sang 10 trang") khi hội thoại kéo dài.',
                    'items_type' => 'bullets',
                    'items' => ['Bắt cụm "<số> trang" hoặc đổi quy mô khi khách nêu rõ nhu cầu.', 'Tự ghi đè giá trị mới thay thế trực tiếp giá trị cũ trong summary.'],
                    'enabled' => true,
                ],
                [
                    'key' => 'SLOT_COLOR',
                    'source' => 'CustomerSpecState.php',
                    'title' => 'Ô 3 · Màu sắc chủ đạo',
                    'value' => '13 nhóm màu',
                    'desc' => 'Khóa màu yêu thích (đỏ, xanh dương/lá/ngọc/navy, vàng, trắng, đen, cam, tím, hồng...).',
                    'why' => 'Người dùng hay đổi màu giữa chừng ("đổi sang xanh navy nhé") — ghi đè tại chỗ giúp giữ đúng màu cuối cùng khách chốt.',
                    'items_type' => 'chips',
                    'items' => ['đỏ', 'xanh dương', 'xanh lá', 'xanh ngọc', 'xanh navy', 'xanh coban', 'vàng', 'trắng', 'đen', 'cam', 'tím', 'hồng', 'nâu', 'xám', 'bạc', 'be'],
                    'enabled' => true,
                ],
                [
                    'key' => 'SLOT_LANGUAGE',
                    'source' => 'CustomerSpecState.php',
                    'title' => 'Ô 4 · Đa ngôn ngữ',
                    'value' => 'Có / Không',
                    'desc' => 'Ghi nhận yêu cầu song ngữ / đa ngôn ngữ (Việt–Anh...) hoặc hủy yêu cầu.',
                    'why' => 'Đa ngôn ngữ ảnh hưởng trực tiếp đến báo giá/gói tư vấn nên được tách thành ô riêng để theo dõi chính xác.',
                    'items_type' => 'bullets',
                    'items' => ['Ghi nhận "Cần đa ngôn ngữ" hoặc "Không cần đa ngôn ngữ" khi khách đổi ý.'],
                    'enabled' => true,
                ],
                [
                    'key' => 'SLOT_VAT',
                    'source' => 'CustomerSpecState.php',
                    'title' => 'Ô 5 · Hóa đơn VAT / GTGT',
                    'value' => 'Có / Không',
                    'desc' => 'Ghi nhận nhu cầu xuất hóa đơn đỏ hoặc không cần VAT.',
                    'why' => 'Doanh nghiệp B2B hay hỏi xuất hóa đơn VAT — lưu vào ô riêng giúp nhân viên chốt đơn không phải hỏi lại.',
                    'items_type' => 'bullets',
                    'items' => ['Tự nhận diện "xuất hóa đơn VAT / GTGT" và cập nhật nếu khách đổi sang không cần VAT.'],
                    'enabled' => true,
                ],
                [
                    'key' => 'SLOT_BUDGET',
                    'source' => 'CustomerSpecState.php',
                    'title' => 'Ô 6 · Ngân sách dự kiến',
                    'value' => 'Tự động trích',
                    'desc' => 'Lưu mức ngân sách khách nêu (vd: dưới 10 triệu) để tư vấn đúng phân khúc.',
                    'why' => 'Giúp bot lọc và gợi ý đúng gói nằm trong tầm tiền khách muốn, kể cả khi khách hỏi nhiều vòng.',
                    'items_type' => 'bullets',
                    'items' => ['Nhận diện ngân sách dạng triệu / tr / đ / USD kèm ngữ cảnh "ngân sách / tầm giá / dưới...".', 'Tự ghi đè khi khách nâng hoặc hạ mức ngân sách.'],
                    'enabled' => true,
                ],
                [
                    'key' => 'SLOT_PACKAGE',
                    'source' => 'CustomerSpecState.php',
                    'title' => 'Ô 7 · Gói / Mã đã chọn',
                    'value' => 'Theo ý định chốt',
                    'desc' => 'Chỉ cập nhật khi khách chủ động chọn/chốt gói, giữ nguyên qua 50+ lượt chat.',
                    'why' => 'Nhận diện tổng quát theo cấu trúc ("chốt / chọn gói <tên>") — không hardcode tên gói của riêng 1 ngành nào.',
                    'items_type' => 'bullets',
                    'items' => ['Bắt ý định chọn/chốt gói hoặc mã SKU hợp lệ xuất hiện trong tài liệu doanh nghiệp.', 'Bỏ qua các câu chỉ hỏi giá so sánh chưa chốt.'],
                    'enabled' => true,
                ],
                [
                    'key' => 'SAMPLE_BROWSING_LOCK',
                    'source' => 'CustomerSpecState.php',
                    'title' => 'Khóa chống ghi đè khi xem mẫu',
                    'value' => 'Bật mặc định',
                    'desc' => 'Khách hỏi so sánh hoặc xem thử gói khác sẽ KHÔNG làm mất gói/màu đã chốt trước đó.',
                    'why' => 'Lỗi kinh điển của chatbot là khách đã chốt gói A nhưng hỏi thêm giá gói B thì bot tự đổi hồ sơ sang gói B. Khóa này chặn hoàn toàn lỗi đó.',
                    'items_type' => 'bullets',
                    'items' => [
                        'Nhận diện câu hỏi tham khảo / so sánh / xem mẫu chưa có động từ chốt.',
                        'Khóa nguyên 7 ô đã lưu từ các lượt trước, chỉ cho phép cập nhật khi khách xác nhận đổi rõ ràng.',
                    ],
                    'enabled' => true,
                    'demo' => [
                        'badge' => 'Trí nhớ 7 ô · 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Lượt 5', 'text' => 'Mình chốt gói Cơ bản màu đỏ nhé'],
                            ['role' => 'system', 'tone' => 'ok', 'text' => '🔒 Khóa slot: Gói = Cơ bản · Màu = đỏ'],
                            ['role' => 'user', 'meta' => 'Lượt 18 (chỉ hỏi tham khảo)', 'text' => 'Gói Nâng cao thì giá bao nhiêu vậy shop?'],
                            ['role' => 'system', 'tone' => 'cf', 'text' => '✓ Trả giá gói Nâng cao · Giữ nguyên hồ sơ khách = Cơ bản (màu đỏ)'],
                        ],
                    ],
                ],
                [
                    'key' => 'SUMMARY_CAP_AND_HISTORY',
                    'source' => 'SatekChatGuardService.php',
                    'title' => 'Giới hạn tóm tắt & lịch sử gửi AI',
                    'value' => '≤ 450 ký tự · '.$maxHistory.' tin',
                    'desc' => 'Ép phần tóm tắt gọn ≤ 450 ký tự và chỉ gửi '.$maxHistory.' tin gần nhất để tiết kiệm token.',
                    'why' => 'Ngăn hội thoại dài 50–100 lượt làm phình prompt hàng chục nghìn token (gây tốn tiền Luna & chậm phản hồi) mà vẫn không mất thông tin khách đã chốt.',
                    'items_type' => 'bullets',
                    'items' => [
                        'Giới hạn độ dài summary tối đa: 450 ký tự (ưu tiên giữ Khối Lead + 7 ô thông số đã chốt).',
                        'Cửa sổ lịch sử gửi lên LLM: '.$maxHistory.' tin nhắn gần nhất.',
                    ],
                    'enabled' => true,
                ],
            ],
            'synonym_rows' => $synonymRows,
            'f7a_rules' => [
                [
                    'key' => 'UNGROUNDED_PRICE',
                    'source' => 'SatekHallucinationGuardService.php',
                    'group' => 'Chống bịa',
                    'title' => 'Kiểm tra giá tiền',
                    'desc' => 'Mọi mức giá bot nêu phải có trong tài liệu (hoặc tính đúng từ nhân số tháng / trừ % ưu đãi hợp lệ).',
                    'why' => 'Sai báo giá là lỗi nghiêm trọng nhất với doanh nghiệp. Hậu kiểm đối chiếu từng con số tiền trong câu trả lời với tài liệu gốc trước khi gửi khách.',
                    'items_type' => 'bullets',
                    'items' => [
                        'Trích xuất mọi giá tiền (đ, vnđ, k, triệu, USD) trong câu trả lời và so với bảng giá nguồn.',
                        'Cho phép giá quy đổi toán học hợp lệ (vd: đơn giá tháng × 12 tháng, hoặc trừ đúng % ưu đãi có trong tài liệu).',
                        'Phát hiện giá bịa → tự gọi AI sửa 1 lần; vẫn sai → chuyển câu từ chối an toàn.',
                    ],
                    'enabled' => $hallucinationOn,
                    'demo' => [
                        'badge' => 'F7a · Chống bịa đặt',
                        'tone' => 'err',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách', 'text' => 'Gói tiêu chuẩn giá bao nhiêu?'],
                            ['role' => 'system', 'tone' => 'err', 'text' => '🔎 AI nháp ghi "1.200.000đ" lệch bảng giá "2.900.000đ" → F7a ép sửa lại'],
                            ['role' => 'bot', 'meta' => 'Câu trả lời đã sửa chuẩn', 'text' => 'Dạ gói tiêu chuẩn hiện có giá niêm yết 2.900.000đ ạ.'],
                        ],
                    ],
                ],
                [
                    'key' => 'UNGROUNDED_URL',
                    'source' => 'SatekHallucinationGuardService.php',
                    'group' => 'Chống bịa',
                    'title' => 'Kiểm tra đường dẫn URL',
                    'desc' => 'Chặn mọi link bịa không xuất hiện trong kho kiến thức hoặc Q&A.',
                    'why' => 'LLM rất hay tự chế đường dẫn chết (404) kiểu /bang-gia hoặc /lien-he không có thật. Chốt này đảm bảo 100% link gửi khách đều tồn tại trong tài liệu.',
                    'items_type' => 'bullets',
                    'items' => ['Chỉ kích hoạt khi tài liệu nguồn có chứa URL.', 'Cho phép khớp nguyên văn URL hoặc đúng tên miền gốc của tài liệu.'],
                    'enabled' => $hallucinationOn,
                ],
                [
                    'key' => 'UNGROUNDED_CONTACT',
                    'source' => 'SatekHallucinationGuardService.php',
                    'group' => 'Chống bịa',
                    'title' => 'Kiểm tra Email / Hotline',
                    'desc' => 'Chặn số hotline hoặc email bịa không khớp tài liệu gốc.',
                    'why' => 'Tránh trường hợp AI bịa số điện thoại hoặc email sai khiến khách gọi nhầm người khác.',
                    'items_type' => 'bullets',
                    'items' => ['Đối chiếu mọi email & số điện thoại trong reply với danh sách trích động từ tài liệu tenant.'],
                    'enabled' => $hallucinationOn,
                ],
                [
                    'key' => 'UNGROUNDED_DISCOUNT',
                    'source' => 'SatekHallucinationGuardService.php',
                    'group' => 'Chống bịa',
                    'title' => 'Kiểm tra % Khuyến mãi',
                    'desc' => 'Chặn AI tự hứa mức giảm giá (vd: giảm 50%) không có trong tài liệu.',
                    'why' => 'Ngăn bot hứa giảm giá sai chương trình gây tranh cãi với khách hàng khi chốt hợp đồng.',
                    'items_type' => 'bullets',
                    'items' => ['Đối chiếu mọi mức % khuyến mãi/chiết khấu trong reply với các mốc % có thật trong KB/Q&A.'],
                    'enabled' => $hallucinationOn,
                ],
                [
                    'key' => 'LANGUAGE_MISMATCH',
                    'source' => 'SatekHallucinationGuardService.php',
                    'group' => 'Chống bịa',
                    'title' => 'Kiểm tra ngôn ngữ Anh / Việt',
                    'desc' => 'Khách hỏi tiếng Anh bắt buộc trả lời tiếng Anh, không pha lẫn tiếng Việt.',
                    'why' => 'Do tài liệu gốc thường viết bằng tiếng Việt, model đôi khi quên dịch và trả lời tiếng Việt cho khách nước ngoài.',
                    'items_type' => 'bullets',
                    'items' => ['Tự nhận diện ngôn ngữ câu hỏi (VI/EN) và kiểm tra ngôn ngữ đầu ra trước khi gửi khách.'],
                    'enabled' => $hallucinationOn,
                ],
                [
                    'key' => 'DEFLECTION_QUESTION',
                    'source' => 'SatekOutputQualityGuardService.php',
                    'group' => 'Chất lượng UX',
                    'title' => 'Chống hỏi ngược khách',
                    'desc' => 'Bắt lỗi mở đầu bằng câu hỏi ngược kiểu "Bạn quan tâm dịch vụ nào?" thay vì trả lời thẳng.',
                    'why' => 'Khách đã hỏi danh mục/bảng giá mà bot hỏi ngược lại sẽ làm khách cụt hứng và rời trang ngay.',
                    'items_type' => 'bullets',
                    'items' => ['Phát hiện câu trả lời mở đầu bằng câu hỏi ngược mà thiếu thông tin cụ thể từ KB → ép AI liệt kê đầy đủ ngay.'],
                    'enabled' => $qualityOn,
                    'demo' => [
                        'badge' => 'F7a · Tự sửa chất lượng',
                        'tone' => 'warn',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách', 'text' => 'Bên mình có những gói dịch vụ nào?'],
                            ['role' => 'system', 'tone' => 'warn', 'text' => '🔎 AI nháp hỏi ngược "Bạn muốn xem gói nào?" → F7a ép viết lại đầy đủ'],
                            ['role' => 'bot', 'meta' => 'Câu trả lời đã sửa', 'text' => "Dạ hiện bên em có 3 nhóm dịch vụ chính:\n- Gói Cơ bản...\n- Gói Tiêu chuẩn...\n- Gói Nâng cao..."],
                        ],
                    ],
                ],
                [
                    'key' => 'TEASING_CLIFFHANGER',
                    'source' => 'SatekOutputQualityGuardService.php',
                    'group' => 'Chất lượng UX',
                    'title' => 'Chống trả lời lấp lửng',
                    'desc' => 'Bắt lỗi nói chung chung ("có nhiều ưu đãi...") rồi bắt khách hỏi tiếp.',
                    'why' => 'Tránh kiểu trả lời vòng vo không đưa số liệu cụ thể dù bảng giá đã nằm ngay trong tài liệu.',
                    'items_type' => 'bullets',
                    'items' => ['Phát hiện mẫu câu hẹn hỏi tiếp mà thiếu tên gói/giá/link → tự yêu cầu AI điền thông tin thật ngay trong lượt đó.'],
                    'enabled' => $qualityOn,
                ],
                [
                    'key' => 'FALSE_ABSTENTION',
                    'source' => 'SatekOutputQualityGuardService.php',
                    'group' => 'Chất lượng UX',
                    'title' => 'Chống chối oan dữ liệu có sẵn',
                    'desc' => 'Bắt lỗi nói "chưa có thông tin" dù cụm từ khóa nằm ngay trong tài liệu đã gửi cho AI.',
                    'why' => 'Đôi khi model lướt nhanh bỏ sót đoạn tài liệu có sẵn và trả lời từ chối oan. F7a đối chiếu cụm hiếm giữa câu hỏi và KB đã chọn để buộc AI đọc kỹ lại.',
                    'items_type' => 'bullets',
                    'items' => ['Kiểm tra các câu từ chối ("chưa có thông tin / chưa công bố") khi tài liệu gửi kèm thực tế có chứa đúng cụm từ khóa của khách.'],
                    'enabled' => $qualityOn,
                ],
                [
                    'key' => 'MISSED_REQUESTED_URL',
                    'source' => 'SatekOutputQualityGuardService.php',
                    'group' => 'Chất lượng UX',
                    'title' => 'Bắt lỗi quên gửi link',
                    'desc' => 'Khách xin link tham khảo và tài liệu có sẵn URL nhưng AI bỏ sót → ép bổ sung.',
                    'why' => 'Khi khách hỏi rõ "cho xin link web / bảng giá", việc trả lời thiếu đường dẫn làm giảm tỷ lệ chuyển đổi.',
                    'items_type' => 'bullets',
                    'items' => ['Chỉ kích hoạt khi khách hỏi link/URL và trong ngữ cảnh RAG đã có sẵn đường dẫn https:// hợp lệ.'],
                    'enabled' => $qualityOn,
                ],
                [
                    'key' => 'FAKE_IMAGE_PROMISE',
                    'source' => 'SatekOutputQualityGuardService.php',
                    'group' => 'Chất lượng UX',
                    'title' => 'Chống hứa gửi ảnh ảo',
                    'desc' => 'Xóa các câu "em đã gửi ảnh bên dưới" vì kênh chat chỉ hỗ trợ văn bản.',
                    'why' => 'Tránh làm khách chờ đợi hoặc tưởng khung chat bị lỗi không tải được ảnh.',
                    'items_type' => 'bullets',
                    'items' => ['Phát hiện câu hứa gửi ảnh/hình mẫu đính kèm bên dưới → ép viết lại gọn bằng chữ.'],
                    'enabled' => $qualityOn,
                ],
                [
                    'key' => 'TRUNCATED_REPLY',
                    'source' => 'SatekOutputQualityGuardService.php',
                    'group' => 'Chất lượng UX',
                    'title' => 'Bắt lỗi câu bị cắt cụt',
                    'desc' => 'Phát hiện câu dừng ngang dấu phẩy/hai chấm hoặc finish_reason=length → tự viết lại trọn vẹn trong SLA 24s.',
                    'why' => 'Đảm bảo khách không bao giờ nhận phải câu trả lời đứt gãy giữa chừng do chạm giới hạn token.',
                    'items_type' => 'bullets',
                    'items' => ['Kiểm tra finish_reason === "length" hoặc kết thúc lơ lửng bằng dấu phẩy/hai chấm/gạch ngang.', 'Tối đa 1 lần gọi sửa trong ngân sách SLA 24 giây.'],
                    'enabled' => $qualityOn,
                ],
            ],
            'f7b_rules' => [
                [
                    'key' => 'ChatboxFormattingProcessor',
                    'source' => 'ReplyPostProcessors/ChatboxFormattingProcessor.php',
                    'title' => '1. Làm sạch định dạng chatbox',
                    'value' => '0ms · Tự động',
                    'desc' => 'Xóa thẻ XML nội bộ bị lộ (<knowledge_base>), tách gạch đầu dòng dính chùm, chuẩn hóa tiền tệ/SĐT, bỏ ảnh markdown.',
                    'why' => 'Đảm bảo tin nhắn hiển thị sạch đẹp trong mọi khung chat web/CRM, không bao giờ lộ thẻ kỹ thuật nội bộ hay ký tự \\n thô.',
                    'items_type' => 'bullets',
                    'items' => [
                        'Xóa sạch thẻ XML hệ thống (<knowledge_base>, <catalog_index>, <qna_list>...).',
                        'Chuyển chuỗi "\\n" thô thành xuống dòng thật và tách các mục "- " dính chùm thành từng dòng rõ ràng.',
                        'Chuẩn hóa khoảng trắng mảnh (thin-space) trong số tiền/SĐT và gỡ cú pháp ảnh markdown ![...](...).',
                    ],
                    'enabled' => true,
                    'demo' => [
                        'badge' => 'F7b · Hậu xử lý 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'system', 'tone' => 'warn', 'text' => 'Trước xử lý: "Theo <knowledge_base> bên em có: - Gói A: 1tr - Gói B: 2tr"'],
                            ['role' => 'bot', 'meta' => 'Sau xử lý (gửi khách)', 'text' => "Bên em có:\n- Gói A: 1.000.000đ\n- Gói B: 2.000.000đ"],
                        ],
                    ],
                ],
                [
                    'key' => 'ContactCtaGuardProcessor',
                    'source' => 'ReplyPostProcessors/ContactCtaGuardProcessor.php',
                    'title' => '2. Chống xin lại Tên / SĐT đã biết',
                    'value' => '0ms · Tự động',
                    'desc' => 'Tự cắt câu "Anh/chị cho em xin SĐT nhé" nếu khách đã cung cấp SĐT/Tên ở các lượt trước.',
                    'why' => 'Khách đã cho SĐT rồi mà bot vẫn đòi lại ở mọi câu trả lời gây cảm giác máy móc và khó chịu.',
                    'items_type' => 'bullets',
                    'items' => [
                        'Kiểm tra xem hồ sơ khách đã có SĐT hoặc Họ tên hay chưa.',
                        'Tự cắt câu CTA xin lại SĐT/Tên dư thừa ở cuối tin nhắn mà vẫn giữ nguyên nội dung tư vấn chính.',
                    ],
                    'enabled' => true,
                    'demo' => [
                        'badge' => 'F7b · Hậu xử lý 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách (đã cho SĐT ở lượt 2)', 'text' => 'Thời gian bàn giao mất mấy ngày vậy?'],
                            ['role' => 'system', 'tone' => 'ok', 'text' => '✂ Tự xóa đuôi thừa "Bạn để lại SĐT để bên mình liên hệ nhé!"'],
                            ['role' => 'bot', 'meta' => 'Câu trả lời sạch', 'text' => 'Thời gian bàn giao dự kiến từ 5–7 ngày làm việc sau khi chốt nội dung ạ.'],
                        ],
                    ],
                ],
                [
                    'key' => 'MemoryRecallUxProcessor',
                    'source' => 'ReplyPostProcessors/MemoryRecallUxProcessor.php',
                    'title' => '3. Sửa câu nhắc trí nhớ tự nhiên',
                    'value' => '0ms · Tự động',
                    'desc' => 'Chuyển các đoạn nhắc thông số khô cứng kiểu key-value sang câu tiếng Việt tự nhiên.',
                    'why' => 'Khi khách hỏi "Mình đã chọn những gì rồi?", AI đôi khi chép nguyên văn chuỗi `[KH: ... | Màu: đỏ]` — bộ này làm mềm thành văn nói tự nhiên.',
                    'items_type' => 'bullets',
                    'items' => [
                        'Tự vá trường hợp AI từ chối nhắc lại Tên/SĐT chính khách vừa cung cấp.',
                        'Chuyển các tag kỹ thuật khô cứng sang câu tiếng Việt lịch sự đúng xưng hô FE.',
                    ],
                    'enabled' => true,
                ],
                [
                    'key' => 'StyleAndRegisterProcessor',
                    'source' => 'ReplyPostProcessors/StyleAndRegisterProcessor.php',
                    'title' => '4. Ép đúng xưng hô & phong cách FE',
                    'value' => '4 xưng hô · 4 phong cách',
                    'desc' => 'Chế độ Tôi/Bạn & Chúng tôi/Quý khách tự xóa "Dạ", "bên em", "ạ/nhé/nha"; chế độ Trực diện bỏ chào/chốt thừa.',
                    'why' => 'Mỗi doanh nghiệp SaaS có văn phong riêng (thân thiện, chuyên nghiệp, trực diện, tư vấn sâu). Bộ này chốt lại giọng điệu ở 0ms kể cả khi LLM lỡ quen miệng nói "Dạ/ạ".',
                    'items_type' => 'bullets',
                    'items' => [
                        '4 kiểu xưng hô: warm (Em/Anh-Chị), formal_peer (Tôi/Bạn), formal_corp (Chúng tôi/Quý khách), casual (Mình/Bạn).',
                        '4 phong cách: friendly, professional, direct (bỏ chào/chốt rườm rà), consultative (kết bằng câu hỏi chẩn đoán).',
                    ],
                    'enabled' => true,
                    'demo' => [
                        'badge' => 'F7b · Hậu xử lý 0ms',
                        'tone' => 'cf',
                        'messages' => [
                            ['role' => 'system', 'tone' => 'warn', 'text' => 'Cấu hình FE: Xưng hô "Chúng tôi / Quý khách" · Phong cách "Trực diện"'],
                            ['role' => 'bot', 'meta' => 'Sau khi chuẩn hóa', 'text' => 'Tự đổi "Dạ bên em có gói A ạ" → "Chúng tôi có gói A."'],
                        ],
                    ],
                ],
                [
                    'key' => 'ToneWarmthGuardProcessor',
                    'source' => 'ReplyPostProcessors/ToneWarmthGuardProcessor.php',
                    'title' => '5. Hiệu đính sự "Ngoan" (Bật/Tắt ở Cài đặt)',
                    'value' => '0ms · F6 + F7b',
                    'desc' => 'Khử văn robot/luật sư ("chưa có dữ liệu xác nhận", "trong tài liệu hiện có"), mềm hóa lời từ chối, sửa viết hoa "Bạn" và lọc nịnh lố kiểu GPT.',
                    'why' => 'Giúp câu trả lời lễ phép, tự nhiên như chuyên viên CSKH người Việt (đúng tầng xưng hô FE) mà không nịnh lố, vẫn giữ 0% bịa đặt. Bật/tắt & test A/B trực tiếp tại tab Cài đặt.',
                    'items_type' => 'bullets',
                    'items' => array_map(
                        static fn (array $r): string => $r['title'].': '.$r['desc'],
                        ToneWarmthGuardProcessor::describeRules(),
                    ),
                    'enabled' => $toneWarmthOn,
                    'demo' => [
                        'badge' => 'F7b · Sự "Ngoan" 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'system', 'tone' => 'warn', 'text' => 'Trước (khô khan): "Tôi chưa có dữ liệu xác nhận dịch vụ này trong tài liệu hiện có."'],
                            ['role' => 'bot', 'meta' => 'Sau hiệu đính (ngoan có duyên)', 'text' => 'Rất tiếc, hiện tôi chưa có số liệu cụ thể để xác nhận dịch vụ này.'],
                        ],
                    ],
                ],
            ],
            'cache_exclusion_rules' => [
                [
                    'key' => 'FAQ_LENGTH_BOUNDS',
                    'source' => 'SatekFaqCacheService.php',
                    'title' => 'Giới hạn độ dài câu hỏi',
                    'value' => '10 – 220 ký tự',
                    'desc' => 'Câu quá ngắn (< 10 ký tự) hoặc quá dài (> 220 ký tự) không đưa vào FAQ Cache.',
                    'why' => 'Câu < 10 ký tự quá mơ hồ (vd: "giá?", "ok") dễ khớp nhầm; câu > 220 ký tự thường chứa tình huống riêng biệt không thể tái sử dụng cho người khác.',
                    'items_type' => 'bullets',
                    'items' => ['Độ dài tối thiểu: 10 ký tự UTF-8.', 'Độ dài tối đa: 220 ký tự UTF-8.'],
                    'enabled' => $faqCacheOn,
                ],
                [
                    'key' => 'EPHEMERAL_REALTIME_GUARD',
                    'source' => 'SatekFaqCacheService.php',
                    'title' => 'Cấm cache thông tin thời gian thực',
                    'value' => 'Thời tiết · Giờ · Giá vàng · Xổ số',
                    'desc' => 'Không lưu các câu hỏi phụ thuộc thời điểm hiện tại để tránh trả thông tin cũ.',
                    'why' => 'Dữ liệu như thời tiết, tỷ giá, giá vàng hôm nay thay đổi theo từng giờ — nếu lưu Cache 7 ngày sẽ trả kết quả sai thời điểm.',
                    'items_type' => 'chips',
                    'items' => ['thời tiết', 'trời nắng/mưa', 'mấy giờ rồi', 'hôm nay thứ mấy', 'giá vàng hôm nay', 'tỷ giá hôm nay', 'kết quả xổ số', 'current weather', 'what time is it'],
                    'enabled' => $faqCacheOn,
                    'demo' => [
                        'badge' => 'Loại trừ Cache · 0ms',
                        'tone' => 'warn',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách', 'text' => 'Giá vàng hôm nay bao nhiêu tiền một lượng?'],
                            ['role' => 'system', 'tone' => 'warn', 'text' => '✕ Khớp EPHEMERAL_REALTIME_GUARD → Không đọc & không lưu Cache'],
                        ],
                    ],
                ],
                [
                    'key' => 'PII_AND_CODE_GUARD',
                    'source' => 'SatekFaqCacheService.php',
                    'title' => 'Cấm cache dữ liệu cá nhân & mã đơn',
                    'value' => 'Email · URL · ≥ 6 chữ số · Tên/SĐT',
                    'desc' => 'Tin chứa email, link, mã đơn/SĐT hoặc tên khách hàng không bao giờ được lưu dùng chung.',
                    'why' => 'Bảo mật tuyệt đối dữ liệu cá nhân (PII): không bao giờ để tên hoặc SĐT của khách A rò sang câu trả lời cached cho khách B.',
                    'items_type' => 'bullets',
                    'items' => [
                        'Chặn lưu nếu tin nhắn hoặc câu trả lời có Email, URL, chuỗi ≥ 6 chữ số liên tiếp, Tên hoặc SĐT khách.',
                        'Kiểm tra cả 2 chiều: trước khi tra Cache (F2) và trước khi lưu Cache (F8).',
                    ],
                    'enabled' => $faqCacheOn,
                ],
                [
                    'key' => 'CONTEXT_DEPENDENT_GUARD',
                    'source' => 'SatekFaqCacheService.php',
                    'title' => 'Cấm cache câu phụ thuộc ngữ cảnh',
                    'value' => 'Follow-up · Trí nhớ',
                    'desc' => 'Loại các câu như "gói đó thì sao", "như trên", "tên tôi là gì", "đổi màu khác" để tránh trả sai mạch chat.',
                    'why' => 'Các câu hỏi nối tiếp ("gói đó thì sao?") có nghĩa hoàn toàn khác nhau ở mỗi cuộc trò chuyện, nên bắt buộc phải đi qua AI đọc lịch sử phiên.',
                    'items_type' => 'chips',
                    'items' => ['cái đó', 'gói đó / gói này', 'thì sao', 'tiếp đi', 'như vậy', 'ở trên', 'vừa rồi', 'đơn hàng của tôi', 'tên tôi là gì', 'màu của tôi', 'tóm tắt lại', 'chuyển qua tiếng Anh'],
                    'enabled' => $faqCacheOn,
                ],
                [
                    'key' => 'REFUSAL_CACHE_GUARD',
                    'source' => 'SatekFaqCacheService.php',
                    'title' => 'Cấm cache câu trả lời từ chối',
                    'value' => 'Chống lan truyền',
                    'desc' => 'Không lưu các câu "chưa có thông tin" hoặc bị lỗi vào Cache dùng chung.',
                    'why' => 'Tránh trường hợp 1 lượt trả lời hụt hoặc bị lỗi bị đóng băng vào Cache rồi lặp lại cho hàng trăm khách sau đó.',
                    'items_type' => 'bullets',
                    'items' => ['Chặn lưu khi reply chứa mẫu từ chối thiếu dữ liệu hoặc phát sinh lỗi trong F7a.'],
                    'enabled' => $faqCacheOn,
                ],
                [
                    'key' => 'PROTECTED_ACCENTED_TOKENS',
                    'source' => 'SatekFaqCacheService.php',
                    'title' => 'Từ có dấu không bị cắt làm từ đệm',
                    'value' => 'bán · bản',
                    'desc' => 'Giữ nguyên chữ "bán" / "bản" khi chuẩn hóa khóa cache để không nhầm với từ đệm "bạn".',
                    'why' => 'Nếu bỏ dấu rồi lọc từ đệm "ban" (bạn), câu "shop có bán hosting không?" sẽ mất động từ chính "bán" và dễ khớp nhầm với câu khác.',
                    'items_type' => 'chips',
                    'items' => ['bán', 'bản'],
                    'enabled' => $faqCacheOn,
                ],
            ],
        ];
    }
}
