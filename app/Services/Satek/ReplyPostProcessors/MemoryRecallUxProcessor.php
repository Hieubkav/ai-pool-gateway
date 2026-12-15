<?php

namespace App\Services\Satek\ReplyPostProcessors;

use App\Services\Nlp\LeadAndSummaryExtractor;
use App\Services\Nlp\VietnameseTextHelper;

/**
 * Memory Recall & Summary UX Processor (E2, E8):
 * - Repairs self-lead & pinned-spec recall replies (name, phone, color, budget, language/VAT toggles)
 * - Humanizes bare Key-Value dumps into contextual, scannable customer-facing bullets
 * - Prevents duplicate recall intros, removes stray English tokens ("only"), excludes sample-browsing noise,
 *   and corrects mislabeled monthly-rental package descriptions
 */
class MemoryRecallUxProcessor implements ReplyPostProcessorInterface
{
    public function __construct(
        private readonly LeadAndSummaryExtractor $lead,
        private readonly VietnameseTextHelper $text,
    ) {}

    public function process(string $reply, array $ctx): string
    {
        $repaired = $this->repairSelfLeadRecallReply($reply, $ctx);

        return $this->humanizeRoboticRecallReply($repaired, $ctx);
    }

    /**
     * Check whether repairSelfLeadRecallReply altered the reply (so SatekChatGuardService can clear stale refusal summaries).
     *
     * @param  array<string, mixed>  $ctx
     */
    public function repairSelfLeadRecallReply(string $reply, array $ctx): string
    {
        $latest = trim((string) ($ctx['latest_user_message'] ?? ''));
        $name = ! empty($ctx['effective_name']) ? (string) $ctx['effective_name'] : null;
        $phone = ! empty($ctx['effective_phone']) ? (string) $ctx['effective_phone'] : null;
        $prevSummary = trim((string) ($ctx['previous_summary'] ?? ''));

        if ($latest === '') {
            return $reply;
        }

        $pinnedSpecs = $this->lead->extractPinnedSpecsLine($prevSummary) ?? '';

        // E2: Customer asks whether they still require multi-language or VAT invoice (e.g. "Tôi có còn yêu cầu làm đa ngôn ngữ hay xuất hóa đơn VAT không?")
        $asksLangOrVatToggle = (bool) preg_match('/(?:(?:tôi|mình|em)\s+(?:có\s+)?còn\s+(?:yêu\s+cầu|cần|muốn|làm)|còn\s+yêu\s+cầu\s+làm)\s+[^?]{0,50}(?:đa\s+ngôn\s+ngữ|song\s+ngữ|ngôn\s+ngữ|hóa\s+đơn\s+VAT|\bVAT\b)/ui', $latest);
        if ($asksLangOrVatToggle && $pinnedSpecs !== '' && ($ctx['language'] ?? 'vi') !== 'en') {
            $hasViOnly = (bool) preg_match('/(?:chỉ\s+tiếng\s+việt|không\s+(?:làm\s+)?đa\s+ngôn\s+ngữ|bỏ\s+đa\s+ngôn\s+ngữ)/ui', $pinnedSpecs);
            $hasMultiLang = ! $hasViOnly && (bool) preg_match('/(?:đa\s+ngôn\s+ngữ|song\s+ngữ)/ui', $pinnedSpecs);
            $hasVat = (bool) preg_match('/(?<!không\s)(?<!bỏ\s)\bVAT\b/ui', $pinnedSpecs);
            $hasNoVat = (bool) preg_match('/(?:không(?:\s+cần|\s+xuất)?|bỏ)\s+(?:hóa\s+đơn\s+)?VAT\b/ui', $pinnedSpecs);

            $replyMissedViOnly = $hasViOnly && ! preg_match('/(?:chỉ\s+(?:dùng\s+|làm\s+)?tiếng\s+việt|đã\s+bỏ\s+đa\s+ngôn\s+ngữ)/ui', $reply);
            $replyAmbiguousNegatedVat = $hasViOnly && $hasVat && (bool) preg_match('/không\s+(?:yêu\s+cầu|cần)\s+đa\s+ngôn\s+ngữ\s+và\s+xuất\s+hóa\s+đơn\s+VAT/ui', $reply);
            $replyMissedVat = ($hasVat && ! preg_match('/\bVAT\b/ui', $reply)) || ($hasNoVat && ! preg_match('/không\s+(?:xuất|cần)\s+(?:hóa\s+đơn\s+)?VAT/ui', $reply));

            if ($replyMissedViOnly || $replyAmbiguousNegatedVat || $replyMissedVat) {
                return $this->buildLanguageVatRecallReply($ctx, $hasViOnly, $hasMultiLang, $hasVat, $hasNoVat);
            }
        }

        $asksName = (bool) preg_match('/(?:(?:tôi|mình|em)\s+(?:có\s+)?tên(?!\s+miền)\s+(?:là\s+)?(?:gì|nhiêu)|tên(?!\s+miền)\s+(?:của\s+)?(?:tôi|mình|em)\s+(?:là\s+)?gì|(?:nhớ|biết)\s+tên(?!\s+miền)\s+(?:tôi|mình|em)|kiểm\s+tra\s+lại|what(?:\'s|\s+is)\s+my\s+name)/ui', $latest);
        $asksPhone = (bool) preg_match('/(?:(?:tôi|mình|em)\s+(?:có|dùng|xài)\s+(?:sđt|số\s+(?:điện\s+thoại|đt|dt))\s+(?:là\s+)?(?:gì|(?:bao\s+)?nhiêu)|(?:sđt|số\s+(?:điện\s+thoại|đt|dt))(?:\s+của)?\s+(?:tôi|mình|em)\s+(?:là\s+)?(?:gì|(?:bao\s+)?nhiêu)|(?:nhớ|biết|lưu)\s+(?:sđt|số\s+điện\s+thoại)|what(?:\'s|\s+is)\s+my\s+phone)/ui', $latest);
        $asksColor = (bool) preg_match('/(?:(?:(?:mình|tôi|em)\s+(?:(?:đã\s+|vừa\s+|nãy\s+|lúc\s+nãy\s+)?(?:nói|bảo)\s+(?:là\s+)?(?:mình\s+|tôi\s+|em\s+)?)?)?thích\s+(?:làm\s+)?(?:web(?:site)?\s+)?màu\s+(?:gì|nào)|màu\s+(?:yêu\s+thích\s+)?(?:của\s+)?(?:tôi|mình|em)\s+(?:là\s+)?(?:màu\s+)?(?:gì|nào))/ui', $latest);
        $asksBudget = (bool) preg_match('/ngân\s+sách\s+(?:(?:của|mà)\s+(?:tôi|mình|em)\s+)?(?:là\s+)?(?:(?:bao\s+)?nhiêu|mấy|tầm\s+(?:bao\s+)?nhiêu|gì)/ui', $latest);

        $rememberedColor = null;
        if ($asksColor && $pinnedSpecs !== ''
            && preg_match('/(?:màu\s+(đỏ|xanh(?:\s+(?:dương|lá|ngọc|đen|rêu))?|vàng|trắng|đen|cam|tím|hồng|nâu|xám|bạc|be))\b/ui', $pinnedSpecs, $cm)) {
            $rememberedColor = 'màu '.mb_strtolower(trim($cm[1]), 'UTF-8');
        } elseif ($asksColor && $prevSummary !== ''
            && preg_match('/(?:màu\s+(đỏ|xanh(?:\s+(?:dương|lá|ngọc|đen|rêu))?|vàng|trắng|đen|cam|tím|hồng|nâu|xám|bạc|be))\b/ui', $prevSummary, $cm)) {
            $rememberedColor = 'màu '.mb_strtolower(trim($cm[1]), 'UTF-8');
        }

        $rememberedBudget = null;
        if ($asksBudget && $prevSummary !== ''
            && preg_match('/ngân\s+sách\s+([\d.,]+\s*(?:triệu|tr|k|nghìn|đồng|đ|vnd)?)/ui', $prevSummary, $bm)) {
            $rememberedBudget = trim($bm[1]);
        }

        $hasNameRecall = $asksName && $name !== null;
        $hasPhoneRecall = $asksPhone && $phone !== null;
        $hasColorRecall = $asksColor && $rememberedColor !== null;
        $hasBudgetRecall = $asksBudget && $rememberedBudget !== null;

        if (! $hasNameRecall && ! $hasPhoneRecall && ! $hasColorRecall && ! $hasBudgetRecall) {
            return $reply;
        }

        $botRefusedOrForgot = (bool) preg_match('/(?:chưa\s+có\s+thông\s+tin|chưa\s+cung\s+cấp|không\s+có\s+thông\s+tin|hiện\s+tại.*(?:chưa|không)\s+(?:lưu|biết)|không\s+thể\s+(?:trả\s+lời|hỗ\s+trợ|xác\s+nhận)|câu\s+hỏi\s+cá\s+nhân|ngoài\s+phạm\s+vi|chỉ\s+hỗ\s+trợ\s+(?:các\s+)?(?:câu\s+hỏi|vấn\s+đề|sản\s+phẩm|dịch\s+vụ)|không\s+liên\s+quan|don\'t\s+have\s+your|only\s+assist\s+with\b)/ui', $reply);
        $plainRememberedColor = $rememberedColor !== null ? trim((string) preg_replace('/^màu\s+/ui', '', $rememberedColor)) : '';
        $botWrongColor = $hasColorRecall
            && $plainRememberedColor !== ''
            && mb_stripos($reply, $plainRememberedColor, 0, 'UTF-8') === false;
        if (! $botRefusedOrForgot && ! $botWrongColor) {
            return $reply;
        }

        $isEn = ($ctx['language'] ?? 'vi') === 'en';
        if ($isEn) {
            $parts = [];
            if ($hasNameRecall) {
                $parts[] = "your name is **{$name}**";
            }
            if ($hasPhoneRecall) {
                $parts[] = "your phone number is **{$phone}**";
            }
            if ($hasColorRecall) {
                $parts[] = "your preferred website color is **{$rememberedColor}**";
            }
            if ($hasBudgetRecall) {
                $parts[] = "your budget is **{$rememberedBudget}**";
            }

            return 'Based on our conversation history: '.implode(', ', $parts).'. How can I help you proceed?';
        }

        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $register = (string) ($parsed['pronoun_register'] ?? 'warm');
        $userPronoun = (string) ($parsed['user_pronoun'] ?? 'anh/chị');
        $botPronoun = (string) ($parsed['bot_pronoun'] ?? 'em');
        $userCap = match ($register) {
            'formal_corp' => 'Quý khách',
            'formal_peer', 'casual' => 'Bạn',
            default => 'Anh/chị',
        };

        $parts = [];
        if ($hasNameRecall) {
            $parts[] = "tên của {$userPronoun} là **{$name}**";
        }
        if ($hasPhoneRecall) {
            $parts[] = "SĐT **{$phone}**";
        }
        if ($hasColorRecall) {
            $parts[] = "{$userPronoun} đang chọn thiết kế website **{$rememberedColor}**";
        }
        if ($hasBudgetRecall) {
            $parts[] = "ngân sách dự kiến **{$rememberedBudget}**";
        }

        if (in_array($register, ['formal_peer', 'formal_corp'], true)) {
            $prefix = $name !== null
                ? "Theo thông tin {$userCap} **{$name}** đã trao đổi, {$botPronoun} ghi nhận: "
                : ucfirst($botPronoun).' vẫn đang ghi nhận đầy đủ thông tin: ';

            return $prefix.implode(', ', $parts).". {$userCap} cần tư vấn thêm gói nào phù hợp?";
        }

        if ($register === 'casual') {
            $prefix = $name !== null ? "Mình vẫn nhớ thông tin của **{$name}** nhé: " : 'Mình vẫn đang nhớ đầy đủ thông tin nhé: ';

            return $prefix.implode(', ', $parts).'. Bạn cần mình tư vấn thêm gói nào nữa không?';
        }

        $prefix = $name !== null ? "Dạ anh/chị **{$name}** ơi, hệ thống vẫn nhớ: " : 'Dạ hệ thống vẫn đang nhớ đầy đủ thông tin: ';

        return $prefix.implode(', ', $parts).' ạ. Anh/chị cần em tư vấn thêm gói nào phù hợp không ạ?';
    }

    /**
     * Upgrade bare robotic Key-Value dump lines on Vietnamese recall/summary replies into natural,
     * contextual customer-facing descriptions, while removing duplicate intros, sample-browsing noise,
     * stray English words ("only"), and mislabeled rental package annotations (E8).
     *
     * @param  array<string, mixed>  $ctx
     */
    public function humanizeRoboticRecallReply(string $reply, array $ctx): string
    {
        if (($ctx['language'] ?? 'vi') === 'en') {
            return $reply;
        }

        $latestUser = trim((string) ($ctx['latest_user_message'] ?? ''));
        if (! $this->lead->isPureMemoryRecallMessage($latestUser)) {
            return $reply;
        }

        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $register = (string) ($parsed['pronoun_register'] ?? 'warm');
        $responseStyle = (string) ($parsed['response_style'] ?? 'friendly');
        $userCustomerLabel = match ($register) {
            'formal_corp' => 'Quý khách',
            'formal_peer', 'casual' => 'Bạn',
            default => 'Anh/chị',
        };

        $prevSummary = (string) ($ctx['previous_summary'] ?? '');
        $pinnedSpecs = $this->lead->extractPinnedSpecsLine($prevSummary) ?? '';
        $upgradedCount = 0;

        // Clean stray English "only" in Vietnamese language specs ("tiếng Việt only" -> "chỉ tiếng Việt")
        $reply = preg_replace('/(\*{0,2}tiếng\s+Việt\*{0,2})\s+only\b/ui', 'chỉ $1 (không làm đa ngôn ngữ)', $reply) ?? $reply;
        // Industry-agnostic: if any package is labeled "(thiết kế trọn gói)" in reply but tenant's KB lists it with "/ tháng" pricing, correct label to "(thuê theo tháng)"
        $kbText = (string) ($parsed['system_prompt'] ?? '');
        if ($kbText !== '' && preg_match('/\(\s*thiết\s+kế\s+trọn\s+gói\s*\)/ui', $reply)) {
            $reply = preg_replace_callback(
                '/(\*{0,2}([A-Za-zÀ-ỹ][A-Za-z0-9À-ỹ\s\-]{1,24}?)\*{0,2})\s*\(\s*thiết\s+kế\s+trọn\s+gói\s*\)/ui',
                static function (array $m) use ($kbText): string {
                    $pkgName = trim($m[2]);
                    if ($pkgName !== '' && preg_match('/\b'.preg_quote($pkgName, '/').'\b[^\r\n]{0,90}\/\s*tháng/ui', $kbText)) {
                        return $m[1].' (thuê theo tháng)';
                    }

                    return $m[0];
                },
                $reply
            ) ?? $reply;
        }

        // Pre-pass: explode single-line comma-separated robotic key-value dumps onto distinct bullets
        $inlineKeyPattern = '(?:Tên|Họ tên|Tên khách hàng|SĐT|Số điện thoại|Điện thoại|Ngành|Ngành nghề|Lĩnh vực|Số trang|Màu(?:\s+sắc|\s+ưa\s+thích|\s+web(?:\s+ưa\s+thích)?|\s+chủ\s+đạo|\s+website)?|Ngôn ngữ|Hóa đơn|Hoá đơn|VAT|Ngân sách|Gói(?:\s+dịch\s+vụ)?)';
        $preLines = preg_split('/\R/u', $reply) ?: [$reply];
        $explodedLines = [];
        foreach ($preLines as $preLine) {
            if (preg_match_all('/(?:\*{1,2})?'.$inlineKeyPattern.'(?:\*{1,2})?\s*:/ui', $preLine) >= 2) {
                $split = preg_replace(
                    '/[.,;]\s*(?=(?:\*{1,2})?'.$inlineKeyPattern.'(?:\*{1,2})?\s*:)/ui',
                    "\n- ",
                    $preLine
                ) ?? $preLine;
                $split = preg_replace('/^(\s*)(?!-\s|\*\s|•)/u', '$1- ', trim($split)) ?? trim($split);
                foreach (preg_split('/\R/u', $split) ?: [$split] as $sub) {
                    $explodedLines[] = $sub;
                }
                continue;
            }
            $explodedLines[] = $preLine;
        }

        $isFullSummaryRequest = (bool) preg_match('/tóm\s+tắt.{0,40}(?:yêu\s+cầu|thông\s+tin)/ui', $latestUser);
        $lines = [];
        foreach ($explodedLines as $line) {
            // E8: Never list neutral sample-browsing chatter as a finalized project requirement
            if ($isFullSummaryRequest && preg_match('/^\s*(?:[-•*]|\d+\.)?\s*\*{0,2}Tham\s+khảo\s+mẫu/ui', $line)) {
                continue;
            }
            $lines[] = $line;
        }

        $isWebContext = (bool) preg_match('/\b(?:website|web\b|landing\s+page|giao\s+diện|\d+\s*trang)\b/ui', $pinnedSpecs.' '.$latestUser.' '.$reply);

        foreach ($lines as $i => $line) {
            if (! preg_match('/^(\s*(?:(?:[-•]|\*\s)\s*)?)(?:\*{1,2})?([^:\r\n*]{2,36}?)(?:\*{1,2})?\s*:\s*(?:\*{1,2})?\s*(.+)$/u', $line, $m)) {
                continue;
            }

            $prefix = $m[1] !== '' ? $m[1] : '- ';
            $labelRaw = trim($m[2]);
            $labelAscii = $this->text->normalizeForSearch($labelRaw);
            $valClean = trim(preg_replace('/^\*{1,2}\s*(.*?)\s*\*{1,2}$/u', '$1', trim($m[3])) ?? trim($m[3]), " \t\n\r\0\x0B.*");
            $wordCount = count(preg_split('/\s+/u', $valClean) ?: []);

            if ($valClean === '') {
                continue;
            }

            $rewritten = null;
            if (in_array($labelAscii, ['ten', 'ho ten', 'ten khach hang'], true) && $wordCount <= 5) {
                $valDisplay = preg_replace('/^(?:anh\/chị|bạn|quý\s+khách)\s+/ui', '', $valClean) ?? $valClean;
                $rewritten = $prefix.'**Thông tin khách hàng:** '.$userCustomerLabel.' **'.$valDisplay.'**';
            } elseif (in_array($labelAscii, ['sdt', 'so dien thoai', 'dien thoai'], true) && $wordCount <= 4) {
                $rewritten = $prefix.'**Số điện thoại liên hệ:** **'.$valClean.'**';
            } elseif (in_array($labelAscii, ['nganh', 'linh vuc', 'nganh nghe'], true) && $wordCount <= 6 && ! preg_match('/(?:thiết\s+kế|website|web\b)/ui', $valClean)) {
                $rewritten = $isWebContext
                    ? $prefix.'**Lĩnh vực website:** Thiết kế web cho **'.$valClean.'**'
                    : $prefix.'**Lĩnh vực / Nhu cầu:** **'.$valClean.'**';
            } elseif ($labelAscii === 'so trang' && preg_match('/^(\d+)(?:\s*trang(?:\s+nội\s+dung)?)?$/ui', $valClean, $pm)) {
                $rewritten = $prefix.'**Quy mô giao diện:** Dự kiến thiết kế **'.$pm[1].' trang nội dung**';
            } elseif (in_array($labelAscii, ['mau sac', 'mau', 'mau ua thich', 'mau web ua thich', 'mau chu dao', 'mau website'], true) && $wordCount <= 4) {
                $colorVal = preg_replace('/^màu\s+/ui', '', $valClean) ?? $valClean;
                $rewritten = $isWebContext
                    ? $prefix.'**Tông màu giao diện:** Thiết kế theo **tông màu '.$colorVal.'**'
                    : $prefix.'**Màu sắc lựa chọn:** **Màu '.$colorVal.'**';
            } elseif (in_array($labelAscii, ['ngon ngu', 'ngon ngu hien thi'], true) && $wordCount <= 12) {
                $langSubject = $isWebContext ? 'Website' : 'Nội dung';
                if (preg_match('/(?:chỉ\s+tiếng\s+việt|(?:không|bỏ(?:\s+phần)?)\s+(?:làm\s+)?đa\s+ngôn\s+ngữ)/ui', $valClean)) {
                    $rewritten = $prefix.'**Ngôn ngữ hiển thị:** '.$langSubject.' chỉ dùng **tiếng Việt** (không làm đa ngôn ngữ)';
                } else {
                    $normalizedLang = trim((string) preg_replace('/^(?:website\s+(?:hỗ\s+trợ|sử\s+dụng|dùng)\s+|hỗ\s+trợ\s+)/ui', '', $valClean));
                    $langBody = trim((string) preg_replace('/^(?:song\s+ngữ|đa\s+ngôn\s+ngữ)\s+/ui', '', $normalizedLang));
                    if (preg_match('/(?:anh[\s\-\x{2010}-\x{2015}]+việt|việt[\s\-\x{2010}-\x{2015}]+anh|song\s+ngữ|đa\s+ngôn\s+ngữ|bilingual)/ui', $normalizedLang)) {
                        $finalLang = $langBody !== '' ? 'song ngữ '.$langBody : 'đa ngôn ngữ';
                        $rewritten = $prefix.'**Ngôn ngữ hiển thị:** '.$langSubject.' hỗ trợ **'.$finalLang.'**';
                    } else {
                        $rewritten = $prefix.'**Ngôn ngữ hiển thị:** '.$langSubject.' sử dụng **'.$normalizedLang.'**';
                    }
                }
            } elseif (in_array($labelAscii, ['hoa don', 'xuat hoa don', 'vat'], true) && $wordCount <= 14 && ! preg_match('/^(?:có\s+hỗ\s+trợ|không\s+xuất)/ui', $valClean)) {
                if (preg_match('/^(?:không|no)\b/ui', $valClean)) {
                    $rewritten = $prefix.'**Yêu cầu hóa đơn:** Không xuất hóa đơn VAT';
                } elseif (preg_match('/^(?:có\b|\bVAT\b|xuất\s+hóa\s+đơn)/ui', $valClean)) {
                    $rewritten = $prefix.'**Yêu cầu hóa đơn:** Có hỗ trợ **xuất hóa đơn đỏ VAT** đầy đủ';
                }
            } elseif ($labelAscii === 'ngan sach' && $wordCount <= 5 && ! preg_match('/(?:dự\s+kiến|tối\s+đa|khoảng)/ui', $valClean)) {
                $rewritten = $prefix.'**Ngân sách dự kiến:** Khoảng **'.$valClean.'**';
            } elseif (in_array($labelAscii, ['goi', 'goi dich vu'], true) && $wordCount <= 6 && ! preg_match('/triển\s+khai/ui', $valClean)) {
                $pkgVal = preg_replace('/^gói\s+/ui', '', $valClean) ?? $valClean;
                $rewritten = $prefix.'**Gói dịch vụ lựa chọn:** Triển khai theo **gói '.$pkgVal.'**';
            }

            if ($rewritten !== null) {
                $lines[$i] = $rewritten;
                $upgradedCount++;
            }
        }

        $result = trim((string) preg_replace('/\R{2,}/u', "\n", implode("\n", $lines)));

        // E8: Strip cold heading or redundant model intro lines (including "Tôi đã tổng hợp lại thông tin...")
        $result = preg_replace(
            '/^\s*\*{0,2}(?:(?:Tôi|Em|Chúng\s+tôi|Mình)\s+(?:xin\s+|đã\s+)?(?:tóm\s+tắt|tổng\s+hợp|xác\s+nhận|ghi\s+nhận)\s+(?:lại\s+)?(?:thông\s+tin|yêu\s+cầu)[^\r\n]{0,80}|Tóm\s+tắt(?:\s+thông\s+tin)?(?:\s+cá\s+nhân(?:\s+và\s+yêu\s+cầu(?:\s+cuối\s+cùng)?)?)?|Thông\s+tin(?:\s+dự\s+án)?(?:\s+đã\s+chốt)?)\*{0,2}\s*:?\s*(?:\R+|$)/ui',
            '',
            $result
        ) ?? $result;
        $result = trim($result);

        // Backfill missing durable specs on full summary requests if upstream truncated them (100% generic 7-slot coverage)
        if ($pinnedSpecs !== '' && $isFullSummaryRequest) {
            $missingBullets = [];
            $normResult = $this->text->normalizeForSearch($result);

            if (preg_match('/\b(website\s+(?:cho\s+|bán\s+|làm\s+)?[^,;|.\r\n]{2,48})/ui', $pinnedSpecs, $indM)) {
                $indPhrase = trim($indM[1]);
                $indSubject = trim((string) preg_replace('/^website\s+(?:cho\s+|bán\s+|làm\s+)?/ui', '', $indPhrase));
                $indTokens = $this->text->tokenize($indSubject, true);
                $indMatched = $indTokens !== [] && array_reduce(
                    $indTokens,
                    static fn (bool $carry, string $tok): bool => $carry || str_contains(' '.$normResult.' ', ' '.$tok.' '),
                    false
                );
                if ($indSubject !== '' && ! $indMatched) {
                    $missingBullets[] = '- **Lĩnh vực website:** Thiết kế **'.$indPhrase.'**';
                }
            }
            if (preg_match('/\b(\d+)\s*trang\b/ui', $pinnedSpecs, $pgM) && ! preg_match('/\b'.$pgM[1].'\s*trang\b/ui', $result)) {
                $missingBullets[] = '- **Quy mô giao diện:** Dự kiến thiết kế **'.$pgM[1].' trang nội dung**';
            }
            if (preg_match('/\bmàu\s+(đỏ|xanh(?:\s+(?:dương|lá|ngọc|đen|rêu))?|vàng|trắng|đen|cam|tím|hồng|nâu|xám|bạc|be)\b/ui', $pinnedSpecs, $colM)
                && mb_stripos($result, trim($colM[1]), 0, 'UTF-8') === false) {
                $missingBullets[] = $isWebContext
                    ? '- **Tông màu giao diện:** Thiết kế theo **tông màu '.trim($colM[1]).'**'
                    : '- **Màu sắc lựa chọn:** **Màu '.trim($colM[1]).'**';
            }
            if (preg_match('/(?:chỉ\s+tiếng\s+việt|không\s+(?:làm\s+)?đa\s+ngôn\s+ngữ)/ui', $pinnedSpecs)
                && ! preg_match('/(?:tiếng\s+việt|đa\s+ngôn\s+ngữ|song\s+ngữ)/ui', $result)) {
                $langSubject = $isWebContext ? 'Website' : 'Nội dung';
                $missingBullets[] = '- **Ngôn ngữ hiển thị:** '.$langSubject.' chỉ dùng **tiếng Việt** (không làm đa ngôn ngữ)';
            } elseif (preg_match('/(song\s+ngữ[^,;|.\r\n]{0,24}|đa\s+ngôn\s+ngữ)/ui', $pinnedSpecs, $langM)
                && ! preg_match('/(?:đa\s+ngôn\s+ngữ|song\s+ngữ|anh[\s\-]+việt)/ui', $result)) {
                $langSubject = $isWebContext ? 'Website' : 'Nội dung';
                $missingBullets[] = '- **Ngôn ngữ hiển thị:** '.$langSubject.' hỗ trợ **'.trim($langM[1]).'**';
            }
            if (preg_match('/(?<!không\s)(?<!bỏ\s)\bVAT\b/ui', $pinnedSpecs) && ! preg_match('/\bVAT\b/ui', $result)) {
                $missingBullets[] = '- **Yêu cầu hóa đơn:** Có hỗ trợ **xuất hóa đơn đỏ VAT** đầy đủ';
            }
            if (preg_match('/ngân\s+sách\s+([\d.,]+\s*(?:tỷ|tỉ|triệu|tr|k|nghìn|đồng|đ|vnd|usd|\$)?)/ui', $pinnedSpecs, $budM)) {
                $budVal = trim($budM[1]);
                preg_match('/[\d.,]+/', $budVal, $budNumM);
                $budNum = $budNumM[0] ?? '';
                if ($budVal !== '' && ($budNum === '' || ! preg_match('/\b'.preg_quote($budNum, '/').'\s*(?:tỷ|tỉ|triệu|tr|k|nghìn|đồng|đ|vnd|usd|\$)?\b/ui', $result))) {
                    $missingBullets[] = '- **Ngân sách dự kiến:** Khoảng **'.$budVal.'**';
                }
            }
            if ($missingBullets !== []) {
                $result = ($result !== '' ? rtrim($result)."\n" : '').implode("\n", $missingBullets);
            }
        }

        if (($upgradedCount >= 2 || preg_match('/^- \*\*/u', ltrim($result)))
            && ! preg_match('/^(?:Dạ|Chào|Kính|Xin|Em\s+xin|Tôi\s+xin|Tôi\s+đã|Chúng\s+tôi|Mình\s+xin|Mình\s+đã|Theo\s+thông\s+tin|\*\*Thông\s+tin\s+đã)/ui', ltrim($result))) {
            $intro = $this->buildStyleAwareRecallIntro($ctx, $register, $responseStyle);
            $result = $intro."\n".$result;
        }

        if ($isFullSummaryRequest) {
            $phone = is_string($ctx['effective_phone'] ?? null) ? trim((string) $ctx['effective_phone']) : '';
            $name = is_string($ctx['effective_name'] ?? null) ? trim((string) $ctx['effective_name']) : '';
            if ($phone !== '' && ! str_contains(preg_replace('/\D+/', '', $result) ?? '', preg_replace('/\D+/', '', $phone) ?? '')) {
                $contactLine = $name !== ''
                    ? "- **Thông tin liên hệ:** {$userCustomerLabel} **{$name}** — **{$phone}**"
                    : "- **Số điện thoại liên hệ:** **{$phone}**";
                $result = str_contains($result, "\n- ")
                    ? preg_replace('/\n(?=- )/u', "\n{$contactLine}\n", $result, 1) ?? ($contactLine."\n".$result)
                    : $contactLine."\n".$result;
            }

            $pkg = null;
            if ($pinnedSpecs !== '' && preg_match('/(?:chốt|chọn)\s+gói\s+([^,;|.\r\n]{2,40})/ui', $pinnedSpecs, $pm)) {
                $pkg = trim($pm[1]);
            } elseif ($pinnedSpecs !== '' && preg_match('/\bgói\s+([A-Za-z0-9À-ỹ][A-Za-z0-9À-ỹ\s\-]{1,32}?)(?=\s*(?:[,.;|]|$))/ui', $pinnedSpecs, $pm)) {
                $pkg = trim($pm[1]);
            }
            if ($pkg !== null && ! preg_match('/\b'.preg_quote($pkg, '/').'\b/ui', $result)) {
                $result = rtrim($result)."\n- **Gói dịch vụ lựa chọn:** Triển khai theo **gói {$pkg}**";
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildLanguageVatRecallReply(
        array $ctx,
        bool $hasViOnly,
        bool $hasMultiLang,
        bool $hasVat,
        bool $hasNoVat,
    ): string {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $register = (string) ($parsed['pronoun_register'] ?? 'warm');
        $responseStyle = (string) ($parsed['response_style'] ?? 'friendly');

        $bullets = [];
        if ($hasViOnly) {
            $bullets[] = '- **Ngôn ngữ hiển thị:** Đã bỏ yêu cầu đa ngôn ngữ — website chỉ dùng **tiếng Việt**.';
        } elseif ($hasMultiLang) {
            $bullets[] = '- **Ngôn ngữ hiển thị:** Vẫn giữ yêu cầu **đa ngôn ngữ**.';
        }

        if ($hasVat) {
            $bullets[] = '- **Hóa đơn VAT:** Vẫn giữ yêu cầu **có xuất hóa đơn đỏ VAT** đầy đủ.';
        } elseif ($hasNoVat) {
            $bullets[] = '- **Hóa đơn VAT:** Không yêu cầu xuất hóa đơn VAT.';
        }

        if ($responseStyle === 'direct') {
            return implode("\n", $bullets);
        }

        $intro = $this->buildStyleAwareRecallIntro($ctx, $register, $responseStyle);

        return $intro."\n".implode("\n", $bullets);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildStyleAwareRecallIntro(array $ctx, string $register, string $responseStyle): string
    {
        $name = is_string($ctx['effective_name'] ?? null) ? trim((string) $ctx['effective_name']) : '';
        $phone = is_string($ctx['effective_phone'] ?? null) ? trim((string) $ctx['effective_phone']) : '';

        if ($responseStyle === 'direct') {
            $tag = implode(' · ', array_filter([$name, $phone]));

            return $tag !== '' ? "**Thông tin đã ghi nhận ({$tag}):**" : '**Thông tin đã ghi nhận:**';
        }

        return match ($register) {
            'formal_corp' => $name !== ''
                ? "Theo thông tin Quý khách **{$name}** đã trao đổi, chúng tôi xin xác nhận lại như sau:"
                : 'Chúng tôi xin xác nhận lại thông tin Quý khách đã trao đổi như sau:',
            'formal_peer' => $name !== ''
                ? "Theo thông tin bạn **{$name}** đã trao đổi, tôi xác nhận lại rõ ràng như sau:"
                : 'Tôi xin xác nhận lại thông tin bạn đã trao đổi như sau:',
            'casual' => $name !== ''
                ? "Theo thông tin **{$name}** vừa trao đổi, mình xác nhận lại rõ ràng nhé:"
                : 'Mình xác nhận lại toàn bộ thông tin bạn đã trao đổi nhé:',
            default => $name !== ''
                ? "Dạ theo thông tin anh/chị **{$name}** đã trao đổi, em xin xác nhận lại rõ ràng như sau:"
                : 'Dạ theo thông tin anh/chị đã trao đổi trước đó, em xin xác nhận lại rõ ràng như sau:',
        };
    }
}
