<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SimulatorProfile extends Model
{
    protected $fillable = [
        'name',
        'role',
        'pronoun',
        'tone',
        'response_length',
        'temperature',
        'reasoning_effort',
        'fallback_action',
        'business_guidance',
        'use_knowledge',
        'use_qa',
        'simulate_satek_schema',
        'known_name',
        'known_phone',
        'qna_items',
        'kb_files',
    ];

    protected function casts(): array
    {
        return [
            'temperature' => 'float',
            'use_knowledge' => 'boolean',
            'use_qa' => 'boolean',
            'simulate_satek_schema' => 'boolean',
            'qna_items' => 'array',
            'kb_files' => 'array',
        ];
    }

    /**
     * @return list<array{id: string, name: string, content: string, size: int, enabled: bool}>
     */
    public function normalizedKbFiles(): array
    {
        $raw = is_array($this->kb_files) ? $this->kb_files : [];
        $files = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            $content = (string) ($item['content'] ?? '');
            if ($name === '') {
                continue;
            }
            $files[] = [
                'id' => trim((string) ($item['id'] ?? '')) ?: Str::lower(Str::random(10)),
                'name' => $name,
                'content' => $content,
                'size' => strlen($content),
                'enabled' => array_key_exists('enabled', $item) ? (bool) $item['enabled'] : true,
            ];
        }

        return $files;
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    public function normalizedQnaItems(): array
    {
        $raw = is_array($this->qna_items) ? $this->qna_items : [];
        $items = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $q = trim((string) ($item['question'] ?? ''));
            $a = trim((string) ($item['answer'] ?? ''));
            if ($q === '' && $a === '') {
                continue;
            }
            $items[] = ['question' => $q, 'answer' => $a];
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    public function toEditorArray(): array
    {
        $kbFiles = $this->normalizedKbFiles();
        $qnaItems = $this->normalizedQnaItems();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->role,
            'pronoun' => $this->pronoun,
            'tone' => $this->tone,
            'responseLength' => (string) $this->response_length,
            'temperature' => (float) $this->temperature,
            'reasoningEffort' => $this->reasoning_effort,
            'fallbackAction' => $this->fallback_action,
            'businessGuidance' => (string) ($this->business_guidance ?? ''),
            'useKnowledge' => (bool) $this->use_knowledge,
            'useQa' => (bool) $this->use_qa,
            'simulateSatekSchema' => (bool) $this->simulate_satek_schema,
            'knownName' => (string) ($this->known_name ?? ''),
            'knownPhone' => (string) ($this->known_phone ?? ''),
            'qnaItems' => $qnaItems,
            'kbFiles' => $kbFiles,
            'kbTotalBytes' => array_sum(array_column($kbFiles, 'size')),
            'updatedAtHuman' => $this->updated_at?->diffForHumans() ?? 'Vừa tạo',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function presetAttributes(string $preset): array
    {
        return match ($preset) {
            'dental' => [
                'name' => 'Nha khoa Ánh Dương',
                'role' => 'Chuyên viên tư vấn Nha khoa Ánh Dương',
                'pronoun' => 'Em/ Anh-Chị (Thân mật, CSKH)',
                'tone' => 'friendly',
                'response_length' => '4',
                'temperature' => 0.4,
                'reasoning_effort' => 'low',
                'fallback_action' => 'info',
                'business_guidance' => 'Tư vấn nhẹ nhàng, thân thiện. Khi khách hỏi mở, giới thiệu gói ưu đãi lấy cao răng và tẩy trắng răng tháng này.',
                'use_knowledge' => true,
                'use_qa' => true,
                'simulate_satek_schema' => true,
                'qna_items' => [
                    ['question' => 'Tẩy trắng răng giá bao nhiêu?', 'answer' => 'Tẩy trắng răng Laser Whitening đang ưu đãi còn 1.500.000đ (giá gốc 2.500.000đ) ạ.'],
                ],
                'kb_files' => [
                    [
                        'id' => 'kb_dental_1',
                        'name' => 'nha_khoa_uu_dai.txt',
                        'content' => "## Ưu đãi Nha khoa tháng 12\n- Miễn phí khám tổng quát và chụp phim X-Quang.\n- Giảm 40% Tẩy trắng răng Laser còn 1.500.000đ.\n- Niềng răng mắc cài kim loại trọn gói 25.000.000đ (trả góp 0%).",
                        'enabled' => true,
                    ],
                ],
            ],
            'realestate' => [
                'name' => 'Bất động sản Vinhomes',
                'role' => 'Chuyên viên tư vấn Bất động sản Vinhomes',
                'pronoun' => 'Em/ Anh-Chị (Thân mật, CSKH)',
                'tone' => 'consultative',
                'response_length' => '4',
                'temperature' => 0.3,
                'reasoning_effort' => 'low',
                'fallback_action' => 'staff',
                'business_guidance' => 'Tư vấn đúng giá niêm yết chủ đầu tư, không bịa chiết khấu ngoài tài liệu.',
                'use_knowledge' => true,
                'use_qa' => true,
                'simulate_satek_schema' => true,
                'qna_items' => [
                    ['question' => 'Căn hộ 2PN giá bao nhiêu?', 'answer' => 'Căn hộ 2PN (65m2) hiện có giá niêm yết từ 3,2 tỷ đồng, hỗ trợ vay 70% lãi suất 0% trong 18 tháng ạ.'],
                ],
                'kb_files' => [
                    [
                        'id' => 'kb_bds_1',
                        'name' => 'du_an_can_ho.txt',
                        'content' => "## Chính sách ưu đãi mở bán\n- Chiết khấu 5% cho khách thanh toán sớm.\n- Tặng gói nội thất 100 triệu đồng cho 20 khách đầu tiên.\n- Studio 32m2: từ 1,6 tỷ · 2PN 65m2: từ 3,2 tỷ.",
                        'enabled' => true,
                    ],
                ],
            ],
            'blank' => [
                'name' => 'Cấu hình FE mới',
                'role' => 'Trợ lý tư vấn AI',
                'pronoun' => 'Em/ Anh-Chị (Thân mật, CSKH)',
                'tone' => 'friendly',
                'response_length' => '4',
                'temperature' => 0.4,
                'reasoning_effort' => 'low',
                'fallback_action' => 'staff',
                'business_guidance' => 'Tư vấn thân thiện, đúng tài liệu doanh nghiệp.',
                'use_knowledge' => true,
                'use_qa' => true,
                'simulate_satek_schema' => true,
                'qna_items' => [],
                'kb_files' => [],
            ],
            default => [
                'name' => 'Satek CRM (Khuyến mãi + Bảng giá)',
                'role' => 'Trợ lý tư vấn bán hàng Satek',
                'pronoun' => 'Em/ Anh-Chị (Thân mật, CSKH)',
                'tone' => 'friendly',
                'response_length' => '4',
                'temperature' => 0.4,
                'reasoning_effort' => 'low',
                'fallback_action' => 'staff',
                'business_guidance' => 'Khi khách chào hoặc hỏi mở (như "Hôm nay có gì vui"), hãy trò chuyện thân thiện và giới thiệu chương trình khuyến mãi đang áp dụng.',
                'use_knowledge' => true,
                'use_qa' => true,
                'simulate_satek_schema' => true,
                'qna_items' => [
                    ['question' => 'Giá gói thiết kế website bao nhiêu?', 'answer' => 'Gói thiết kế Website chuẩn SEO bên em hiện từ 4.900.000đ trọn gói năm đầu ạ.'],
                    ['question' => 'Bên bạn hỗ trợ mấy giờ?', 'answer' => 'Đội ngũ kỹ thuật Satek hỗ trợ 24/7 qua Zalo và Hotline 0909888777 ạ.'],
                ],
                'kb_files' => [
                    [
                        'id' => 'kb_satek_promo',
                        'name' => 'khuyen_mai_thang_12.txt',
                        'content' => "## Chương trình khuyến mãi ưu đãi tháng 12\n- Giảm 20% gói Thiết kế Website doanh nghiệp.\n- Tặng kèm tên miền .COM và chứng chỉ SSL năm đầu khi đăng ký gói Website hoặc Hosting.",
                        'enabled' => true,
                    ],
                    [
                        'id' => 'kb_satek_price',
                        'name' => 'bang_gia_dich_vu.txt',
                        'content' => "## Bảng giá dịch vụ Satek\n- Thiết kế Website chuẩn SEO: từ 4.900.000đ.\n- Hosting NVMe tốc độ cao: từ 99.000đ/tháng.\n- VPS NVMe doanh nghiệp: từ 250.000đ/tháng.\nHotline hỗ trợ: 0909888777.",
                        'enabled' => true,
                    ],
                ],
            ],
        };
    }

    public static function ensureStarterProfile(): void
    {
        if (self::query()->exists()) {
            return;
        }

        self::query()->create(self::presetAttributes('satek'));
    }
}
