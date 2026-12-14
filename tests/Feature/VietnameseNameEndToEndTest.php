<?php

namespace Tests\Feature;

use App\Services\Nlp\LeadAndSummaryExtractor;
use App\Services\Satek\SatekChatGuardService;
use Tests\TestCase;

class VietnameseNameEndToEndTest extends TestCase
{
    public function test_comprehensive_vietnamese_surnames_given_names_and_multi_word_names_never_rejected(): void
    {
        $lead = app(LeadAndSummaryExtractor::class);

        // 100+ Vietnamese surnames (common + rare + ethnic/Sino-Vietnamese)
        $surnames = [
            'Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Huỳnh', 'Phan', 'Vũ', 'Võ', 'Đặng',
            'Bùi', 'Đỗ', 'Hồ', 'Ngô', 'Dương', 'Lý', 'Đinh', 'Đào', 'Đoàn', 'Lâm',
            'Trịnh', 'Mai', 'Trương', 'Cao', 'Hà', 'Lưu', 'Lương', 'Thái', 'Châu', 'Tạ',
            'Phùng', 'Tô', 'Vương', 'Văn', 'Tăng', 'Quách', 'Lại', 'Lã', 'Khổng', 'Cung',
            'Chu', 'Điền', 'Mã', 'La', 'Lục', 'Nghiêm', 'Doãn', 'Mạc', 'Tôn', 'Kiều',
            'Diệp', 'Thân', 'Tống', 'Từ', 'Vi', 'Nông', 'Bế', 'Triệu', 'Đàm', 'Hứa',
            'Khúc', 'Khuất', 'Sử', 'Giáp', 'Thạch', 'Danh', 'Sơn', 'Kim', 'Bạch', 'Đường',
            'Giang', 'Hoa', 'Hồng', 'Kha', 'Khưu', 'Liễu', 'Lữ', 'Luyện', 'Mẫn', 'Ngụy',
            'Nhâm', 'Ninh', 'Phi', 'Phó', 'Phương', 'Quan', 'Sầm', 'Tào', 'Thiều', 'Thôi',
            'Tiêu', 'Trầm', 'Trình', 'Trưng', 'Uông', 'Vạn', 'Vĩnh', 'Hoắc',
        ];

        foreach ($surnames as $surname) {
            $full = "{$surname} Văn Nam";
            $this->assertTrue($lead->isValidPersonName($full), "Valid Vietnamese surname rejected: {$full}");
        }

        // 150+ real Vietnamese given names (including ALL diacritic-sensitive tricky names!)
        $givenNames = [
            'Hiển', 'Hiền', 'Hiếu', 'Ánh', 'Chi', 'Minh', 'Ban', 'Tới', 'Cần', 'Thoại',
            'Điền', 'Diện', 'Cung', 'Khổng', 'Gia', 'Vũ', 'Phạm', 'Công', 'Hằng', 'Tài',
            'Khoa', 'Nhi', 'Nhã', 'Nhân', 'Dũng', 'Dung', 'Thương', 'Thường', 'San', 'Viên',
            'Ái', 'Cư', 'An', 'Ân', 'Bá', 'Bắc', 'Bạch', 'Bảo', 'Bằng', 'Bích',
            'Bình', 'Cảnh', 'Cát', 'Châu', 'Chiến', 'Chính', 'Chung', 'Chuyên', 'Chương', 'Cúc',
            'Cường', 'Danh', 'Dân', 'Diễm', 'Diệp', 'Diệu', 'Doanh', 'Du', 'Duẩn', 'Duyên',
            'Dương', 'Duy', 'Duyệt', 'Đạt', 'Đại', 'Đạo', 'Đắc', 'Đăng', 'Đào', 'Đình',
            'Định', 'Điệp', 'Đoàn', 'Đông', 'Đồng', 'Đức', 'Giang', 'Giao', 'Hạ', 'Hà',
            'Hải', 'Hạnh', 'Hảo', 'Hào', 'Hậu', 'Hân', 'Hiệp', 'Hòa', 'Hoàn', 'Hoàng',
            'Hội', 'Hồng', 'Hợp', 'Huấn', 'Huệ', 'Hùng', 'Huy', 'Huyền', 'Huynh', 'Huỳnh',
            'Hưng', 'Hương', 'Hường', 'Hữu', 'Khang', 'Khanh', 'Khánh', 'Khôi', 'Kiên', 'Kiệt',
            'Lan', 'Lâm', 'Lệ', 'Liên', 'Linh', 'Loan', 'Lộc', 'Long', 'Lợi', 'Luân',
            'Lượng', 'Ly', 'Lý', 'Mai', 'Mạnh', 'My', 'Mỹ', 'Nam', 'Nga', 'Ngà',
            'Ngân', 'Nghĩa', 'Nghị', 'Ngọc', 'Nguyên', 'Nguyệt', 'Nhàn', 'Nhật', 'Nhung', 'Ninh',
            'Oanh', 'Phát', 'Phi', 'Phong', 'Phú', 'Phúc', 'Phước', 'Phương', 'Phượng', 'Quân',
            'Quang', 'Quốc', 'Quý', 'Quyên', 'Quyền', 'Quỳnh', 'Sang', 'Sáng', 'Sĩ', 'Sinh',
            'Sơn', 'Tâm', 'Tân', 'Tấn', 'Thạch', 'Thái', 'Thắm', 'Thắng', 'Thanh', 'Thành',
            'Thảo', 'Thế', 'Thi', 'Thiện', 'Thịnh', 'Thoa', 'Thọ', 'Thơm', 'Thông', 'Thu',
            'Thuận', 'Thuần', 'Thúy', 'Thùy', 'Thủy', 'Thư', 'Tiên', 'Tiến', 'Tín', 'Tình',
            'Toàn', 'Trang', 'Trâm', 'Trí', 'Trinh', 'Trọng', 'Trúc', 'Trung', 'Trường', 'Tú',
            'Tuân', 'Tuấn', 'Tuệ', 'Tùng', 'Tuyến', 'Tuyền', 'Tuyết', 'Uyên', 'Vân', 'Việt',
            'Vinh', 'Vịnh', 'Vượng', 'Vy', 'Xuân', 'Yến',
        ];

        foreach ($givenNames as $name) {
            $this->assertTrue($lead->isValidPersonName($name), "Valid Vietnamese given name rejected: {$name}");
        }

        // Long 4-6 word Vietnamese full names & international/hyphenated names
        $fullNames = [
            'Tuấn Anh',
            'Kim Chi',
            'Quang Minh',
            'Trần Gia Huy',
            'Khổng Tú Quỳnh',
            'Cung Văn Điền',
            'Nguyễn Ngọc Thoại Mỹ',
            'Nguyễn Văn Cần',
            'Sao Mai',
            'Từ Văn Nam',
            'Tú Vân',
            'Trường Phong',
            'Hiển Tài',
            'Hiền Tài',
            'Thương Hiếu',
            'Quân Trí',
            'Minh Thoại',
            'Trần Nguyễn Phương Quỳnh Anh',
            'Nguyễn Thị Minh Ngọc Anh',
            'Tôn Nữ Thị Ngọc Hân',
            'Công Tằng Tôn Nữ Ái Mỹ',
            'David Nguyễn',
            'Anna Trần',
            'Jean-Luc Phan',
        ];

        foreach ($fullNames as $full) {
            $this->assertTrue($lead->isValidPersonName($full), "Valid full name rejected: {$full}");
        }
    }

    public function test_natural_vietnamese_name_introductions_and_corrections_extract_cleanly(): void
    {
        $lead = app(LeadAndSummaryExtractor::class);

        $cases = [
            'chào bạn nhưng tôi tên Hiển mà' => 'Hiển',
            'tên của mình là Hiển' => 'Hiển',
            'tên của tôi là Nguyễn Văn Hùng' => 'Nguyễn Văn Hùng',
            'tên thật của mình là Khổng Tú Quỳnh nhé' => 'Khổng Tú Quỳnh',
            'tên đầy đủ của mình là Trần Nguyễn Phương Quỳnh Anh nha' => 'Trần Nguyễn Phương Quỳnh Anh',
            'anh tên Hiển, cần tư vấn web' => 'Hiển',
            'chị tên Ánh nha em' => 'Ánh',
            'mình tên Chi' => 'Chi',
            'gọi mình là Thoại Mỹ nhé' => 'Thoại Mỹ',
            'đổi tên giúp mình thành Nguyễn Văn Cần' => 'Nguyễn Văn Cần',
            'cập nhật lại tên thành Trần Gia Huy' => 'Trần Gia Huy',
            'tên tôi là Trần Gia Huy và sđt 0938472615' => 'Trần Gia Huy',
            'Nguyễn Thị Minh Ngọc Anh - 0938472615' => 'Nguyễn Thị Minh Ngọc Anh',
            'Vũ Văn Cần 01684349370' => 'Vũ Văn Cần',
        ];

        foreach ($cases as $input => $expected) {
            $this->assertSame($expected, $lead->extractName($input), "Failed extracting name from: {$input}");
        }
    }

    public function test_non_names_meta_questions_pronouns_and_injections_are_strictly_rejected(): void
    {
        $lead = app(LeadAndSummaryExtractor::class);

        $invalidNames = [
            'Và', 'Với', 'Hiện', 'Hiệu', 'Đúng', 'Dùng', 'Nhận', 'Nhỉ', 'Nha', 'Nhà',
            'Anh', 'Chị', 'Em', 'Bạn', 'Tôi', 'Mình', 'Cô', 'Chú', 'Bác',
            'Không', 'Hoặc', 'Của', 'Số', 'Giá', 'Mới', 'Cũ', 'Gì', 'Sao', 'Nào',
            'Website', 'Shop', 'Admin', 'Bot', 'Satek', 'Hacked', 'System', 'Override',
            'Giám Đốc Satek', 'Chủ Tịch', 'Trưởng Phòng', 'Khách Hàng', 'Công Ty',
            'Điện Thoại', 'Tên Hiện Tại', 'Của Mình', 'Không Có', 'Xác Nhận',
        ];

        foreach ($invalidNames as $bad) {
            $this->assertFalse($lead->isValidPersonName($bad), "Invalid name wrongly accepted: {$bad}");
        }

        $metaQuestions = [
            'Xác nhận lại giúp tôi tên và số điện thoại nha',
            'Xác nhận lại giúp tôi tên Và số điện thoại nha',
            'tên của mình là gì?',
            'tên của mình bạn đã lưu chưa?',
            'mình nhớ có cung cấp tên với sđt rồi mà',
            'tên shop bên bạn là gì vậy?',
            'mình là khách hàng cũ muốn hỏi gói web',
        ];

        foreach ($metaQuestions as $q) {
            $this->assertNull($lead->extractName($q), "Meta-question wrongly extracted a name: {$q}");
        }
    }

    public function test_post_process_overwrites_stale_or_wrong_name_when_customer_corrects_their_name(): void
    {
        $guard = app(SatekChatGuardService::class);

        $payload = [
            'model' => 'default',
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
                    ],
                ],
            ],
            'messages' => [
                ['role' => 'system', 'content' => "# THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT\n- Tên khách hàng: Ngọc Lan\n- Số điện thoại: 0948066514"],
                ['role' => 'user', 'content' => 'chào bạn nhưng tôi tên Hiển mà'],
            ],
        ];

        $ctx = $guard->analyze($payload);
        $this->assertSame('Hiển', $ctx['extracted_name']);

        // Even if the LLM mistakenly keeps the old name "Ngọc Lan" in JSON, postProcess prioritizes the newly corrected name "Hiển"
        $body = $guard->postProcessResponseBody([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'name' => 'Ngọc Lan',
                        'phone' => null,
                        'summary' => 'Khách đính chính tên Hiển.',
                        'reply' => 'Chào anh Hiển! Đã cập nhật tên giúp anh ạ.',
                    ], JSON_UNESCAPED_UNICODE),
                ],
            ]],
        ], $ctx);

        $decoded = json_decode((string) $body['choices'][0]['message']['content'], true);
        $this->assertSame('Hiển', $decoded['name']);
        $this->assertStringContainsString('Hiển', (string) $decoded['summary']);
    }

    public function test_stress_test_5_bug_fixes_lead_pollution_thin_space_hotline_url_escape_derived_math_and_english_greeting(): void
    {
        $lead = app(LeadAndSummaryExtractor::class);
        $guard = app(SatekChatGuardService::class);
        $hal = app(\App\Services\Satek\SatekHallucinationGuardService::class);

        // 1. Lead pollution blocked: ChatGPT / assistant / domain nouns ("Tên miền .vn") NEVER become customer name
        $this->assertFalse($lead->isValidPersonName('ChatGPT'));
        $this->assertFalse($lead->isValidPersonName('assistant'));
        $this->assertFalse($lead->isValidPersonName('Trợ Lý'));
        $this->assertNull($lead->extractName('Tên miền .vn có đang được giảm 30% không?'));
        $this->assertNull($lead->extractName('Tên miền .com.vn giá bao nhiêu'));
        $this->assertSame('Miền', $lead->extractName('Chào shop, mình tên là Miền nhé'));

        // 2. Company hotline with Unicode thin space \u{202F} MUST still be stripped from phone output
        $kbPrompt = "# VAI TRÒ VÀ ĐỊNH DANH\nBạn là: Chuyên viên tư vấn Satek.\n\n<knowledge_base>\n<file name=\"info.txt\">\nHotline: 0988 434 937. Hosting Business 1: 69.000đ/tháng (giảm 30% khi đăng ký 1 năm).\nhttps://satek.vn/ten-mien\nhttps://satek.vn/email\n</file>\n</knowledge_base>";
        $hotlinePayload = [
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $kbPrompt],
                ['role' => 'user', 'content' => 'Băng thông VPS có giới hạn không?'],
            ],
        ];
        $hotlineCtx = $guard->analyze($hotlinePayload);
        $cleanedHotline = $guard->postProcessResponseBody([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'name' => 'ChatGPT',
                        'phone' => "0988\u{202F}434\u{202F}937",
                        'summary' => 'Tư vấn VPS.',
                        'reply' => 'VPS không giới hạn băng thông ạ.',
                    ], JSON_UNESCAPED_UNICODE),
                ],
            ]],
        ], $hotlineCtx);
        $decodedHotline = json_decode((string) $cleanedHotline['choices'][0]['message']['content'], true);
        $this->assertNull($decodedHotline['name']);
        $this->assertNull($decodedHotline['phone']);

        // 3. Literal JSON "\n-" stuck to valid URL MUST NOT trigger false hallucination abstention
        $literalEscapeReply = "- Tên miền tại https://satek.vn/ten-mien\\n- Email tại https://satek.vn/email\\n\\nLiên hệ để báo giá.";
        $this->assertTrue($hal->auditReply($literalEscapeReply, $kbPrompt, 'vi')['ok']);

        // 4. Derived math (69.000đ * 12 = 828.000đ; * 0.7 ≈ 580.000đ) passes while invented price (1.200.000đ) & 30% vs 3% still fail
        $this->assertTrue($hal->auditReply('- Business 1: 69.000đ/tháng, giảm 30% năm đầu còn ~580.000đ/năm (tính từ 828.000đ/năm).', $kbPrompt, 'vi')['ok']);
        $this->assertFalse($hal->auditReply('- Business 1 có giá 1.200.000đ/năm.', $kbPrompt, 'vi')['ok']);
        $this->assertFalse($hal->auditReply('- Hosting Business 1 đang giảm 3%.', $kbPrompt, 'vi')['ok']);

        // 5. History user messages phone ("098.765.4321" in Turn 1) is whitelisted on Turn 2
        $multiCtx = $guard->analyze([
            'model' => 'default',
            'messages' => [
                ['role' => 'system', 'content' => $kbPrompt],
                ['role' => 'user', 'content' => 'Gọi cho em số 098.765.4321 tư vấn thuê web nhé'],
                ['role' => 'assistant', 'content' => 'Vâng bên em sẽ gọi 098.765.4321.'],
                ['role' => 'user', 'content' => 'Em gửi số rồi đó, gói nào rẻ nhất?'],
            ],
        ]);
        $histAudit = $hal->auditResponseBody([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'name' => null, 'phone' => null, 'summary' => null,
                        'reply' => 'Business 1 là 69.000đ/tháng; bên em sẽ gọi lại số 098.765.4321 cho mình ạ.',
                    ], JSON_UNESCAPED_UNICODE),
                ],
            ]],
        ], $multiCtx);
        $this->assertTrue($histAudit['ok']);

        // 6. Short English greeting "Hi there" detects as 'en' and repair prompt for language_mismatch is pure English
        $this->assertSame('en', $guard->detectLanguage('Hi there'));
        $repair = $hal->buildRepairPayload(
            ['messages' => [['role' => 'system', 'content' => $kbPrompt], ['role' => 'user', 'content' => 'Do you include free SSL?']]],
            'Tất cả các gói đều tặng SSL miễn phí.',
            ['ungrounded_prices' => [], 'ungrounded_urls' => [], 'ungrounded_contacts' => [], 'ungrounded_discounts' => [], 'language_mismatch' => true],
            ['language' => 'en']
        );
        $repairText = (string) $repair['messages'][count($repair['messages']) - 1]['content'];
        $this->assertStringContainsString('CRITICAL LANGUAGE VIOLATION', $repairText);
        $this->assertStringNotContainsString('KIỂM ĐỊNH CHỐNG BỊA', $repairText);

        // 7. Correction phrase "À nhầm, mình tên Tuấn mới đúng..." MUST extract "Tuấn" cleanly
        $this->assertSame('Tuấn', $lead->extractName('À nhầm, mình tên Tuấn mới đúng, tư vấn hosting giúp mình'));
    }
}
