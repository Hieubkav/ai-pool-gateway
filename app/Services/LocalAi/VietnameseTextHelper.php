<?php

namespace App\Services\LocalAi;

class VietnameseTextHelper
{
    /** @var array<string, string> */
    private const ACCENT_MAP = [
        'á' => 'a', 'à' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a',
        'ă' => 'a', 'ắ' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
        'â' => 'a', 'ấ' => 'a', 'ầ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a',
        'é' => 'e', 'è' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e',
        'ê' => 'e', 'ế' => 'e', 'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
        'í' => 'i', 'ì' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o',
        'ô' => 'o', 'ố' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
        'ơ' => 'o', 'ớ' => 'o', 'ờ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u',
        'ư' => 'u', 'ứ' => 'u', 'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
        'ý' => 'y', 'ỳ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
        'đ' => 'd',
        'Á' => 'a', 'À' => 'a', 'Ả' => 'a', 'Ã' => 'a', 'Ạ' => 'a',
        'Ă' => 'a', 'Ắ' => 'a', 'Ằ' => 'a', 'Ẳ' => 'a', 'Ẵ' => 'a', 'Ặ' => 'a',
        'Â' => 'a', 'Ấ' => 'a', 'Ầ' => 'a', 'Ẩ' => 'a', 'Ẫ' => 'a', 'Ậ' => 'a',
        'É' => 'e', 'È' => 'e', 'Ẻ' => 'e', 'Ẽ' => 'e', 'Ẹ' => 'e',
        'Ê' => 'e', 'Ế' => 'e', 'Ề' => 'e', 'Ể' => 'e', 'Ễ' => 'e', 'Ệ' => 'e',
        'Í' => 'i', 'Ì' => 'i', 'Ỉ' => 'i', 'Ĩ' => 'i', 'Ị' => 'i',
        'Ó' => 'o', 'Ò' => 'o', 'Ỏ' => 'o', 'Õ' => 'o', 'Ọ' => 'o',
        'Ô' => 'o', 'Ố' => 'o', 'Ồ' => 'o', 'Ổ' => 'o', 'Ỗ' => 'o', 'Ộ' => 'o',
        'Ơ' => 'o', 'Ớ' => 'o', 'Ờ' => 'o', 'Ở' => 'o', 'Ỡ' => 'o', 'Ợ' => 'o',
        'Ú' => 'u', 'Ù' => 'u', 'Ủ' => 'u', 'Ũ' => 'u', 'Ụ' => 'u',
        'Ư' => 'u', 'Ứ' => 'u', 'Ừ' => 'u', 'Ử' => 'u', 'Ữ' => 'u', 'Ự' => 'u',
        'Ý' => 'y', 'Ỳ' => 'y', 'Ỷ' => 'y', 'Ỹ' => 'y', 'Ỵ' => 'y',
        'Đ' => 'd',
    ];

    /** @var list<string> */
    private const STOP_WORDS = [
        'la', 'cua', 'va', 'cho', 'voi', 'thi', 'ma', 'a', 'nha', 'nhe',
        'oi', 'da', 'vang', 'ah', 'uhm', 'minh', 'toi', 'ban', 'em', 'anh',
        'chi', 'shop', 'ad', 'vay', 'nay', 'kia', 'do', 'co', 'duoc', 'khong',
        'ko', 'k', 'giup', 'ne', 'dc', 'the', 'nao', 'chao', 'hello', 'hi',
        'alo', 'xin', 'ten', 'tu', 'van', 'hoi', 'can', 'muon', 'tim', 'xem',
        'biet', 'nho',
    ];

    /** @var list<list<string>> */
    private const SYNONYM_GROUPS = [
        ['gia', 'chi phi', 'bang gia', 'bao gia', 'phi', 'tien', 'gia ca', 'goi'],
        ['lien he', 'hotline', 'sdt', 'dien thoai', 'zalo', 'email'],
        ['mua', 'dat hang', 'dat lich', 'su dung', 'thue', 'trien khai', 'dung thu'],
        ['dang ky', 'tao tai khoan', 'mo dich vu'],
        ['web', 'website', 'landing page', 'web app', 'thiet ke web'],
        ['khuyen mai', 'uu dai', 'giam gia', 'voucher', 'sale', 'khuyen mai'],
        ['bao hanh', 'ho tro', 'support', 'cham soc', 'khac phuc', 'sua'],
        ['tinh nang', 'chuc nang', 'uu diem', 'giai phap', 'dich vu', 'san pham', 'menu', 'mat hang'],
        ['dia chi', 'van phong', 'tru so', 'chi nhanh', 'cua hang', 'o dau'],
        ['thoi gian', 'gio lam viec', 'mo cua', 'khi nao', 'bao lau'],
    ];

    public function stripAccents(string $text): string
    {
        $converted = strtr($text, self::ACCENT_MAP);

        return mb_strtolower($converted, 'UTF-8');
    }

    public function normalizeForSearch(string $text): string
    {
        $plain = $this->stripAccents($text);
        $plain = preg_replace('/[^a-z0-9\s]+/iu', ' ', $plain) ?? $plain;
        $plain = preg_replace('/\s+/u', ' ', trim($plain)) ?? '';

        return $plain;
    }

    /**
     * @return list<string>
     */
    public function tokenize(string $text, bool $removeStopWords = true): array
    {
        $normalized = $this->normalizeForSearch($text);
        if ($normalized === '') {
            return [];
        }

        $parts = explode(' ', $normalized);
        $tokens = [];

        foreach ($parts as $word) {
            if ($word === '' || strlen($word) < 2) {
                continue;
            }
            if ($removeStopWords && in_array($word, self::STOP_WORDS, true)) {
                continue;
            }
            $tokens[] = $word;
        }

        return $tokens;
    }

    /**
     * @param  list<string>  $tokens
     * @return list<string>
     */
    public function bigrams(array $tokens): array
    {
        $count = count($tokens);
        if ($count < 2) {
            return [];
        }

        $result = [];
        for ($i = 0; $i < $count - 1; $i++) {
            $result[] = $tokens[$i].' '.$tokens[$i + 1];
        }

        return $result;
    }

    /**
     * Expand query keywords into weighted search terms including Vietnamese synonyms.
     *
     * @return array<string, float>
     */
    public function buildWeightedTerms(string $query): array
    {
        $tokens = $this->tokenize($query, true);
        if ($tokens === []) {
            $tokens = $this->tokenize($query, false);
        }

        $weights = [];
        foreach ($tokens as $tok) {
            $weights[$tok] = max($weights[$tok] ?? 0.0, 1.0);
        }

        foreach ($this->bigrams($tokens) as $bigram) {
            $weights[$bigram] = max($weights[$bigram] ?? 0.0, 1.6);
        }

        $normQuery = $this->normalizeForSearch($query);
        foreach (self::SYNONYM_GROUPS as $group) {
            $matched = false;
            foreach ($group as $phrase) {
                if (str_contains(' '.$normQuery.' ', ' '.$phrase.' ')) {
                    $matched = true;
                    break;
                }
            }
            if (! $matched) {
                continue;
            }

            foreach ($group as $phrase) {
                if (! str_contains($phrase, ' ')) {
                    $weights[$phrase] = max($weights[$phrase] ?? 0.0, 0.55);
                } else {
                    foreach (explode(' ', $phrase) as $sub) {
                        $weights[$sub] = max($weights[$sub] ?? 0.0, 0.4);
                    }
                }
            }
        }

        return $weights;
    }

    /**
     * Score relevance of a query against a document + optional title using BM25-style TF saturation.
     */
    public function scoreDocument(string $query, string $docText, string $docTitle = ''): float
    {
        $terms = $this->buildWeightedTerms($query);
        if ($terms === []) {
            return 0.0;
        }

        $normDoc = $this->normalizeForSearch($docText);
        $normTitle = $this->normalizeForSearch($docTitle);
        $docTokens = $this->tokenize($docText, false);
        $titleTokens = $this->tokenize($docTitle, false);

        if ($docTokens === [] && $titleTokens === []) {
            return 0.0;
        }

        $docCounts = array_count_values($docTokens);
        $titleCounts = array_count_values($titleTokens);
        $docLen = max(count($docTokens), 1);
        $lenNorm = 0.75 + 0.25 * min($docLen / 80.0, 2.5);

        $score = 0.0;
        $exactHits = 0;

        foreach ($terms as $term => $weight) {
            if (str_contains($term, ' ')) {
                if (str_contains($normTitle, $term)) {
                    $score += $weight * 2.2;
                    $exactHits++;
                } elseif (str_contains($normDoc, $term)) {
                    $score += $weight * 1.3;
                    $exactHits++;
                }

                continue;
            }

            $tfDoc = (float) ($docCounts[$term] ?? 0);
            $tfTitle = (float) ($titleCounts[$term] ?? 0);

            if ($tfTitle > 0) {
                $score += $weight * 2.2;
                if ($weight >= 1.0) {
                    $exactHits++;
                }
            } elseif ($tfDoc > 0) {
                $bm25Tf = ($tfDoc * 2.2) / ($tfDoc + 1.2 * $lenNorm);
                $score += $weight * $bm25Tf;
                if ($weight >= 1.0) {
                    $exactHits++;
                }
            }
        }

        $queryPlain = $this->normalizeForSearch($query);
        if (strlen($queryPlain) >= 6 && str_contains($normTitle.' '.$normDoc, $queryPlain)) {
            $score += 3.0;
        }

        $primaryCount = count(array_filter($terms, static fn (float $w, string $k): bool => $w >= 1.0 && ! str_contains($k, ' '), ARRAY_FILTER_USE_BOTH));
        if ($primaryCount > 1 && $exactHits > 0) {
            $coverage = min(1.0, $exactHits / $primaryCount);
            $score *= (0.7 + 0.5 * $coverage);
        }

        return round($score, 4);
    }
}
