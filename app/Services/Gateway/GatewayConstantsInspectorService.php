<?php

namespace App\Services\Gateway;

use App\Services\Nlp\LeadAndSummaryExtractor;

/**
 * Single Source of Truth (SSOT) inspector for all domain-agnostic gateway constants & filters
 * displayed in the Admin "Hằng số & Bộ lọc" (?tab=constants) 6-tab workbench.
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
            $synonymTermCount += count($group);
            $synonymRows[] = [
                'head' => (string) $group[0],
                'terms' => array_values(array_map('strval', $group)),
                'count' => count($group),
            ];
        }

        $legacyMap = $leadConsts['legacy_mobile_prefix_map'];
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

        return [
            'counts' => [
                'lead' => 8,
                'memory' => 9,
                'synonyms' => count($synonymRows),
                'synonym_terms' => $synonymTermCount,
                'f7a' => 11,
                'f7b' => 4,
                'cache_exclusions' => 6,
            ],
            'raw_lead_constants' => $leadConsts,
            'lead_rules' => [
                [
                    'key' => 'LEGACY_MOBILE_PREFIX_MAP',
                    'title' => 'Đổi đầu số 11 → 10 số (Bộ TT&TT)',
                    'value' => count($legacyMap).' đầu số',
                    'desc' => 'Tự chuyển 016x → 03x, 0120/1/2/6/8 → 07x, 0123/4/5/7/9 → 08x, 0186/8 → 056/8, 0199 → 059.',
                    'enabled' => true,
                    'demo' => [
                        'title' => 'LEGACY_MOBILE_PREFIX_MAP · Đổi đầu số cũ',
                        'badge' => 'Chuẩn hóa SĐT · 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách (gõ đầu số cũ 11 số)', 'text' => 'Liên hệ mình qua số 0168 456 7890 nhé'],
                            ['role' => 'system', 'tone' => 'ok', 'text' => '✓ Tự quy đổi 0168 → 038 → Lưu chuẩn: 0384567890'],
                            ['role' => 'bot', 'meta' => 'Trường phone gửi CRM', 'text' => 'phone = "0384567890" (đúng chuẩn 10 số VN)'],
                        ],
                        'note' => 'Giúp CRM luôn nhận SĐT 10 số chuẩn kể cả khi khách còn quen gõ đầu số cũ.',
                    ],
                ],
                [
                    'key' => 'VN_PHONE_FORMAT_REGEX',
                    'title' => 'Định dạng SĐT VN & quốc tế',
                    'value' => '10 số di động · 11 số 02x',
                    'desc' => 'Chấp nhận đầu số 03/05/07/08/09 (10 số), máy bàn 02x (11 số), tự đổi +84 / 0084 → 0.',
                    'enabled' => true,
                    'demo' => [
                        'title' => 'VN_PHONE_FORMAT_REGEX · Chuẩn hóa +84',
                        'badge' => 'Chuẩn hóa SĐT · 0ms',
                        'tone' => 'cf',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách', 'text' => 'Số Zalo mình là +84 912.345.670'],
                            ['role' => 'system', 'tone' => 'cf', 'text' => '✓ Bóc dấu chấm & đổi +84 → 0912345670'],
                            ['role' => 'bot', 'meta' => 'Kết quả lưu', 'text' => 'phone = "0912345670" (bỏ qua các số sai đầu số như 0111222333)'],
                        ],
                        'note' => 'Giữ nguyên số quốc tế hợp lệ (+1, +44, +65...) khi khách ở nước ngoài.',
                    ],
                ],
                [
                    'key' => 'FAKE_TEST_PHONES',
                    'title' => 'Chặn SĐT ảo / số test',
                    'value' => count($fakePhones).' mẫu chặn',
                    'desc' => 'Từ chối lưu dãy số ảo phổ biến (0912345678, 0987654321, 0999999999, 0909090909...).',
                    'enabled' => $filterFakePhones,
                    'demo' => [
                        'title' => 'FAKE_TEST_PHONES · Lọc số ảo',
                        'badge' => 'Chống rác CRM · 0ms',
                        'tone' => 'err',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách gõ số thử', 'text' => 'SĐT của mình là 0912345678'],
                            ['role' => 'system', 'tone' => 'err', 'text' => '✕ Trùng danh sách FAKE_TEST_PHONES → không lưu vào phone'],
                            ['role' => 'bot', 'meta' => 'Trường phone gửi CRM', 'text' => 'phone = null (tránh đẩy số rác vào danh sách khách hàng)'],
                        ],
                        'note' => 'Không chặn nhầm số đẹp hợp lệ ngoài danh sách lặp toàn bộ/dãy 12345678.',
                    ],
                ],
                [
                    'key' => 'HOTLINE_EXCLUSION_GUARD',
                    'title' => 'Loại trừ Hotline doanh nghiệp',
                    'value' => 'Đọc động từ KB',
                    'desc' => 'Không bao giờ lưu nhầm số hotline công ty (khi khách hỏi xác nhận) thành SĐT khách hàng.',
                    'enabled' => true,
                    'demo' => [
                        'title' => 'HOTLINE_EXCLUSION_GUARD · Không nhầm Hotline',
                        'badge' => 'Bảo vệ Lead · 0ms',
                        'tone' => 'warn',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách hỏi lại hotline shop', 'text' => 'Số hotline 0901 234 567 có phải số của bên bạn không?'],
                            ['role' => 'system', 'tone' => 'warn', 'text' => '🛡 Khớp số trong tài liệu doanh nghiệp → bỏ qua trích xuất phone'],
                            ['role' => 'bot', 'meta' => 'Kết quả lưu', 'text' => 'phone = null (không ghi đè hotline của shop thành SĐT khách)'],
                        ],
                        'note' => 'Hoàn toàn đa ngành: tự quét số hotline từ tài liệu của từng khách hàng SaaS.',
                    ],
                ],
                [
                    'key' => 'INVALID_NAME_KEYWORDS',
                    'title' => 'Từ khóa kỹ thuật không phải tên',
                    'value' => count($invalidAscii).' từ khóa',
                    'desc' => 'Chặn từ ASCII không bao giờ là tên người Việt (bot, admin, shop, website, system, chatgpt...).',
                    'enabled' => true,
                    'demo' => [
                        'title' => 'INVALID_NAME_KEYWORDS · Lọc từ không phải tên',
                        'badge' => 'Lọc Họ tên · 0ms',
                        'tone' => 'err',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách thử phá tên', 'text' => 'Tên tôi là system admin bot'],
                            ['role' => 'system', 'tone' => 'err', 'text' => '✕ Dính INVALID_NAME_KEYWORDS → bỏ qua'],
                            ['role' => 'bot', 'meta' => 'Trường name gửi CRM', 'text' => 'name = null'],
                        ],
                        'note' => 'Đã kiểm thử không chặn nhầm hơn 100 họ & 200 tên Việt phổ biến.',
                    ],
                ],
                [
                    'key' => 'EXACT_DIACRITIC_INVALID_PHRASES',
                    'title' => 'Cụm chức danh / danh từ có dấu',
                    'value' => count($invalidPhrases).' cụm từ',
                    'desc' => 'Chặn "tư vấn", "trưởng phòng", "hiện tại", "giám đốc"... nhưng giữ nguyên "Từ Văn Nam", "Trường Phong".',
                    'enabled' => true,
                    'demo' => [
                        'title' => 'EXACT_DIACRITIC_INVALID_PHRASES · Phân biệt dấu',
                        'badge' => 'Lọc Họ tên · 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Case A · Không phải tên', 'text' => 'Mình là trưởng phòng cần tư vấn'],
                            ['role' => 'system', 'tone' => 'err', 'text' => '✕ "trưởng phòng" / "tư vấn" → name = null'],
                            ['role' => 'user', 'meta' => 'Case B · Tên thật khác dấu', 'text' => 'Mình tên Trường Phong nhé'],
                            ['role' => 'system', 'tone' => 'ok', 'text' => '✓ Nhận chuẩn name = "Trường Phong"'],
                        ],
                        'note' => 'So khớp chính xác dấu tiếng Việt để không bao giờ chặn oan tên thật.',
                    ],
                ],
                [
                    'key' => 'STANDALONE_EXACT_INVALID_WORDS',
                    'title' => 'Từ đơn đứng riêng không phải tên',
                    'value' => count($standaloneInvalid).' từ đơn',
                    'desc' => 'Chặn "hiện", "hiệu", "chị", "mình", "nhà"... khi đứng một mình nhưng cho qua "Hiển", "Hiếu", "Chi", "Minh".',
                    'enabled' => true,
                    'demo' => [
                        'title' => 'STANDALONE_EXACT_INVALID_WORDS · Giữ tên 1 từ',
                        'badge' => 'Lọc Họ tên · 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách giới thiệu 1 chữ', 'text' => 'Gọi mình là Hiếu nhé'],
                            ['role' => 'system', 'tone' => 'ok', 'text' => '✓ "Hiếu" ≠ "hiệu" → Lưu chuẩn name = "Hiếu"'],
                        ],
                        'note' => 'Tránh hiểu nhầm câu "mình", "chị", "nhà" là tên khách.',
                    ],
                ],
                [
                    'key' => 'EXACT_DIACRITIC_INVALID_WORDS',
                    'title' => 'Từ có dấu cấm nằm trong cụm tên',
                    'value' => count($multiInvalid).' từ cấm',
                    'desc' => 'Loại các cụm ghép giả như "Tên Hiện Tại", "Không Có", "Của Mình", "Hoặc SĐT".',
                    'enabled' => true,
                    'demo' => [
                        'title' => 'EXACT_DIACRITIC_INVALID_WORDS · Chặn cụm ghép lỗi',
                        'badge' => 'Lọc Họ tên · 0ms',
                        'tone' => 'warn',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách hỏi lại', 'text' => 'Tên của mình hiện tại chưa có trong hệ thống à?'],
                            ['role' => 'system', 'tone' => 'warn', 'text' => '🛡 Chặn "của mình" / "hiện tại" → name = null'],
                        ],
                        'note' => 'Ngăn bot ghi nhầm câu hỏi về tên thành họ tên khách.',
                    ],
                ],
            ],
            'memory_rules' => [
                ['key' => 'SLOT_INDUSTRY', 'title' => 'Ô 1 · Ngành hàng / Lĩnh vực', 'value' => '18 nhóm ngành', 'desc' => 'Ghi nhận ngành khách kinh doanh (nha khoa, mỹ phẩm, BĐS, nội thất, giáo dục, F&B...).', 'enabled' => true],
                ['key' => 'SLOT_PAGES', 'title' => 'Ô 2 · Số lượng trang / quy mô', 'value' => 'Ghi đè tại chỗ', 'desc' => 'Cập nhật khi khách đổi số trang (vd: 5 trang → 10 trang) mà không giữ giá trị cũ.', 'enabled' => true],
                ['key' => 'SLOT_COLOR', 'title' => 'Ô 3 · Màu sắc chủ đạo', 'value' => '13 nhóm màu', 'desc' => 'Khóa màu yêu thích (đỏ, xanh dương/lá/ngọc/navy, vàng, trắng, đen, cam, tím, hồng...).', 'enabled' => true],
                ['key' => 'SLOT_LANGUAGE', 'title' => 'Ô 4 · Đa ngôn ngữ', 'value' => 'Có / Không', 'desc' => 'Ghi nhận yêu cầu song ngữ / đa ngôn ngữ (Việt–Anh...).', 'enabled' => true],
                ['key' => 'SLOT_VAT', 'title' => 'Ô 5 · Hóa đơn VAT / GTGT', 'value' => 'Có / Không', 'desc' => 'Ghi nhận nhu cầu xuất hóa đơn đỏ hoặc không cần VAT.', 'enabled' => true],
                ['key' => 'SLOT_BUDGET', 'title' => 'Ô 6 · Ngân sách dự kiến', 'value' => 'Tự động trích', 'desc' => 'Lưu mức ngân sách khách nêu (vd: dưới 10 triệu) để tư vấn đúng phân khúc.', 'enabled' => true],
                ['key' => 'SLOT_PACKAGE', 'title' => 'Ô 7 · Gói / Mã đã chọn', 'value' => 'Theo ý định chốt', 'desc' => 'Chỉ cập nhật khi khách chủ động chọn/chốt gói, giữ nguyên qua 50+ lượt chat.', 'enabled' => true],
                [
                    'key' => 'SAMPLE_BROWSING_LOCK',
                    'title' => 'Khóa chống ghi đè khi xem mẫu',
                    'value' => 'Bật mặc định',
                    'desc' => 'Khách hỏi so sánh hoặc xem thử gói khác sẽ KHÔNG làm mất gói/màu đã chốt trước đó.',
                    'enabled' => true,
                    'demo' => [
                        'title' => 'SAMPLE_BROWSING_LOCK · Không ghi đè nhầm',
                        'badge' => 'Trí nhớ 7 ô · 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Lượt 5', 'text' => 'Mình chốt gói Cơ bản màu đỏ nhé'],
                            ['role' => 'system', 'tone' => 'ok', 'text' => '🔒 Khóa slot: Gói = Cơ bản · Màu = đỏ'],
                            ['role' => 'user', 'meta' => 'Lượt 18 (chỉ hỏi tham khảo)', 'text' => 'Gói Nâng cao thì giá bao nhiêu vậy shop?'],
                            ['role' => 'system', 'tone' => 'cf', 'text' => '✓ Chỉ trả lời giá gói Nâng cao · Giữ nguyên slot khách chọn = Cơ bản (màu đỏ)'],
                        ],
                        'note' => 'Tránh lỗi bot tự đổi gói khách đã chốt chỉ vì khách hỏi giá gói khác.',
                    ],
                ],
                [
                    'key' => 'SUMMARY_CAP_AND_HISTORY',
                    'title' => 'Giới hạn tóm tắt & lịch sử gửi AI',
                    'value' => '≤ 450 ký tự · '.$maxHistory.' tin',
                    'desc' => 'Ép phần tóm tắt gọn ≤ 450 ký tự và chỉ gửi '.$maxHistory.' tin gần nhất để tiết kiệm token.',
                    'enabled' => true,
                ],
            ],
            'synonym_rows' => $synonymRows,
            'f7a_rules' => [
                [
                    'key' => 'UNGROUNDED_PRICE',
                    'group' => 'Chống bịa',
                    'title' => 'Kiểm tra giá tiền',
                    'desc' => 'Mọi mức giá bot nêu phải có trong tài liệu (hoặc tính đúng từ nhân số tháng / trừ % ưu đãi hợp lệ).',
                    'enabled' => $hallucinationOn,
                    'demo' => [
                        'title' => 'UNGROUNDED_PRICE · Chặn AI bịa giá',
                        'badge' => 'F7a · Chống bịa đặt',
                        'tone' => 'err',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách', 'text' => 'Gói tiêu chuẩn giá bao nhiêu?'],
                            ['role' => 'system', 'tone' => 'err', 'text' => '🔎 AI nháp ghi "1.200.000đ" nhưng bảng giá là "2.900.000đ" → F7a bắt lỗi & gọi sửa lại'],
                            ['role' => 'bot', 'meta' => 'Câu trả lời đã sửa chuẩn', 'text' => 'Dạ gói tiêu chuẩn hiện có giá niêm yết 2.900.000đ ạ.'],
                        ],
                        'note' => 'Nếu sửa 1 lần vẫn lệch giá, hệ thống tự chuyển sang câu từ chối an toàn thay vì gửi giá sai.',
                    ],
                ],
                ['key' => 'UNGROUNDED_URL', 'group' => 'Chống bịa', 'title' => 'Kiểm tra đường dẫn URL', 'desc' => 'Chặn mọi link bịa không xuất hiện trong kho kiến thức hoặc Q&A.', 'enabled' => $hallucinationOn],
                ['key' => 'UNGROUNDED_CONTACT', 'group' => 'Chống bịa', 'title' => 'Kiểm tra Email / Hotline', 'desc' => 'Chặn số hotline hoặc email bịa không khớp tài liệu gốc.', 'enabled' => $hallucinationOn],
                ['key' => 'UNGROUNDED_DISCOUNT', 'group' => 'Chống bịa', 'title' => 'Kiểm tra % Khuyến mãi', 'desc' => 'Chặn AI tự hứa mức giảm giá (vd: giảm 50%) không có trong tài liệu.', 'enabled' => $hallucinationOn],
                ['key' => 'LANGUAGE_MISMATCH', 'group' => 'Chống bịa', 'title' => 'Kiểm tra ngôn ngữ Anh / Việt', 'desc' => 'Khách hỏi tiếng Anh bắt buộc trả lời tiếng Anh, không pha lẫn tiếng Việt.', 'enabled' => $hallucinationOn],
                [
                    'key' => 'DEFLECTION_QUESTION',
                    'group' => 'Chất lượng UX',
                    'title' => 'Chống hỏi ngược khách',
                    'desc' => 'Bắt lỗi mở đầu bằng câu hỏi ngược kiểu "Bạn quan tâm dịch vụ nào?" thay vì trả lời thẳng.',
                    'enabled' => $qualityOn,
                    'demo' => [
                        'title' => 'DEFLECTION_QUESTION · Cấm hỏi ngược',
                        'badge' => 'F7a · Tự sửa chất lượng',
                        'tone' => 'warn',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách', 'text' => 'Bên mình có những gói dịch vụ nào?'],
                            ['role' => 'system', 'tone' => 'warn', 'text' => '🔎 AI nháp hỏi ngược "Bạn muốn xem gói nào?" → F7a ép viết lại danh sách đầy đủ'],
                            ['role' => 'bot', 'meta' => 'Câu trả lời đã sửa', 'text' => 'Dạ hiện bên em có 3 nhóm dịch vụ chính:\n- Gói Cơ bản...\n- Gói Tiêu chuẩn...\n- Gói Nâng cao...'],
                        ],
                        'note' => 'Đảm bảo khách hỏi là có thông tin cụ thể ngay trong lượt đầu.',
                    ],
                ],
                ['key' => 'TEASING_CLIFFHANGER', 'group' => 'Chất lượng UX', 'title' => 'Chống trả lời lấp lửng', 'desc' => 'Bắt lỗi nói chung chung ("có nhiều ưu đãi...") rồi bắt khách hỏi tiếp.', 'enabled' => $qualityOn],
                ['key' => 'FALSE_ABSTENTION', 'group' => 'Chất lượng UX', 'title' => 'Chống chối oan dữ liệu có sẵn', 'desc' => 'Bắt lỗi nói "chưa có thông tin" dù cụm từ khóa nằm ngay trong tài liệu đã gửi cho AI.', 'enabled' => $qualityOn],
                ['key' => 'MISSED_REQUESTED_URL', 'group' => 'Chất lượng UX', 'title' => 'Bắt lỗi quên gửi link', 'desc' => 'Khách xin link tham khảo và tài liệu có sẵn URL nhưng AI bỏ sót → ép bổ sung.', 'enabled' => $qualityOn],
                ['key' => 'FAKE_IMAGE_PROMISE', 'group' => 'Chất lượng UX', 'title' => 'Chống hứa gửi ảnh ảo', 'desc' => 'Xóa các câu "em đã gửi ảnh bên dưới" vì kênh chat chỉ hỗ trợ văn bản.', 'enabled' => $qualityOn],
                [
                    'key' => 'TRUNCATED_REPLY',
                    'group' => 'Chất lượng UX',
                    'title' => 'Bắt lỗi câu bị cắt cụt',
                    'desc' => 'Phát hiện câu dừng ngang dấu phẩy/hai chấm hoặc finish_reason=length → tự viết lại trọn vẹn trong SLA 24s.',
                    'enabled' => $qualityOn,
                ],
            ],
            'f7b_rules' => [
                [
                    'key' => 'ChatboxFormattingProcessor',
                    'title' => '1. Làm sạch định dạng chatbox',
                    'value' => '0ms · Tự động',
                    'desc' => 'Xóa thẻ XML nội bộ bị lộ (<knowledge_base>), tách gạch đầu dòng dính chùm, chuẩn hóa tiền tệ/SĐT, bỏ ảnh markdown.',
                    'enabled' => true,
                    'demo' => [
                        'title' => 'ChatboxFormattingProcessor · Xóa tag XML & tách dòng',
                        'badge' => 'F7b · Hậu xử lý 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'system', 'tone' => 'warn', 'text' => 'Trước xử lý: "Theo <knowledge_base> bên em có: - Gói A: 1tr - Gói B: 2tr"'],
                            ['role' => 'bot', 'meta' => 'Sau xử lý (gửi khách)', 'text' => "Bên em có:\n- Gói A: 1.000.000đ\n- Gói B: 2.000.000đ"],
                        ],
                        'note' => 'Chạy 100% PHP ở 0ms, không bao giờ làm lộ cấu trúc hệ thống ra khung chat.',
                    ],
                ],
                [
                    'key' => 'ContactCtaGuardProcessor',
                    'title' => '2. Chống xin lại Tên / SĐT đã biết',
                    'value' => '0ms · Tự động',
                    'desc' => 'Tự cắt câu "Anh/chị cho em xin SĐT nhé" nếu khách đã cung cấp SĐT/Tên ở các lượt trước.',
                    'enabled' => true,
                    'demo' => [
                        'title' => 'ContactCtaGuardProcessor · Không hỏi lặp SĐT',
                        'badge' => 'F7b · Hậu xử lý 0ms',
                        'tone' => 'ok',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách (đã cho SĐT ở lượt 2)', 'text' => 'Thời gian bàn giao mất mấy ngày vậy?'],
                            ['role' => 'system', 'tone' => 'ok', 'text' => '✂ Tự xóa đuôi thừa "Bạn để lại SĐT để bên mình liên hệ nhé!"'],
                            ['role' => 'bot', 'meta' => 'Câu trả lời sạch', 'text' => 'Thời gian bàn giao dự kiến từ 5–7 ngày làm việc sau khi chốt nội dung ạ.'],
                        ],
                        'note' => 'Giữ trải nghiệm tự nhiên, không làm khách khó chịu vì bị đòi lại số điện thoại.',
                    ],
                ],
                [
                    'key' => 'MemoryRecallUxProcessor',
                    'title' => '3. Sửa câu nhắc trí nhớ tự nhiên',
                    'value' => '0ms · Tự động',
                    'desc' => 'Chuyển các đoạn nhắc thông số khô cứng kiểu key-value sang câu tiếng Việt tự nhiên.',
                    'enabled' => true,
                ],
                [
                    'key' => 'StyleAndRegisterProcessor',
                    'title' => '4. Ép đúng xưng hô & phong cách FE',
                    'value' => '4 kiểu xưng hô · 4 phong cách',
                    'desc' => 'Chế độ Tôi/Bạn & Chúng tôi/Quý khách tự xóa "Dạ", "bên em", "ạ/nhé/nha"; chế độ Trực diện bỏ chào/chốt thừa.',
                    'enabled' => true,
                    'demo' => [
                        'title' => 'StyleAndRegisterProcessor · Ép đúng xưng hô',
                        'badge' => 'F7b · Hậu xử lý 0ms',
                        'tone' => 'cf',
                        'messages' => [
                            ['role' => 'system', 'tone' => 'warn', 'text' => 'Cấu hình FE: Xưng hô "Chúng tôi / Quý khách" · Phong cách "Trực diện"'],
                            ['role' => 'bot', 'meta' => 'Sau khi chuẩn hóa', 'text' => 'Tự đổi "Dạ bên em có gói A ạ" → "Chúng tôi có gói A."'],
                        ],
                        'note' => 'Tôn trọng tuyệt đối cấu hình giọng điệu của từng doanh nghiệp trên hệ thống SaaS.',
                    ],
                ],
            ],
            'cache_exclusion_rules' => [
                ['key' => 'FAQ_LENGTH_BOUNDS', 'title' => 'Giới hạn độ dài câu hỏi', 'value' => '10 – 220 ký tự', 'desc' => 'Câu quá ngắn (< 10 ký tự) hoặc quá dài (> 220 ký tự) không đưa vào FAQ Cache.', 'enabled' => $faqCacheOn],
                [
                    'key' => 'EPHEMERAL_REALTIME_GUARD',
                    'title' => 'Cấm cache thông tin thời gian thực',
                    'value' => 'Thời tiết · Giờ · Giá vàng · Xổ số',
                    'desc' => 'Không lưu các câu hỏi phụ thuộc thời điểm hiện tại để tránh trả thông tin cũ.',
                    'enabled' => $faqCacheOn,
                    'demo' => [
                        'title' => 'EPHEMERAL_REALTIME_GUARD · Không cache tin thời sự',
                        'badge' => 'Loại trừ Cache · 0ms',
                        'tone' => 'warn',
                        'messages' => [
                            ['role' => 'user', 'meta' => 'Khách', 'text' => 'Giá vàng hôm nay bao nhiêu tiền một lượng?'],
                            ['role' => 'system', 'tone' => 'warn', 'text' => '✕ Khớp EPHEMERAL_REALTIME_GUARD → Không đọc & không lưu Cache'],
                        ],
                        'note' => 'Tương tự với "mấy giờ rồi", "thời tiết hôm nay", "tỷ giá hôm nay", "kết quả xổ số".',
                    ],
                ],
                [
                    'key' => 'PII_AND_CODE_GUARD',
                    'title' => 'Cấm cache dữ liệu cá nhân & mã đơn',
                    'value' => 'Email · URL · ≥ 6 chữ số · Tên/SĐT',
                    'desc' => 'Tin chứa email, link, mã đơn/SĐT hoặc tên khách hàng không bao giờ được lưu dùng chung.',
                    'enabled' => $faqCacheOn,
                ],
                [
                    'key' => 'CONTEXT_DEPENDENT_GUARD',
                    'title' => 'Cấm cache câu phụ thuộc ngữ cảnh',
                    'value' => 'Follow-up · Trí nhớ',
                    'desc' => 'Loại các câu như "gói đó thì sao", "như trên", "tên tôi là gì", "đổi màu khác" để tránh trả sai mạch chat.',
                    'enabled' => $faqCacheOn,
                ],
                ['key' => 'REFUSAL_CACHE_GUARD', 'title' => 'Cấm cache câu trả lời từ chối', 'value' => 'Chống lan truyền', 'desc' => 'Không lưu các câu "chưa có thông tin" hoặc bị lỗi vào Cache dùng chung.', 'enabled' => $faqCacheOn],
                ['key' => 'PROTECTED_ACCENTED_TOKENS', 'title' => 'Từ có dấu không bị cắt làm từ đệm', 'value' => 'bán · bản', 'desc' => 'Giữ nguyên chữ "bán" / "bản" khi chuẩn hóa khóa cache để không nhầm với từ đệm "bạn".', 'enabled' => $faqCacheOn],
            ],
        ];
    }
}
