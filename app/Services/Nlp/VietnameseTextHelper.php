<?php

namespace App\Services\Nlp;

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

    /** @var list<list<string>>|null Cached OPcache-loaded multi-industry synonym taxonomy */
    private static ?array $synonymGroupsCache = null;

    /** @var array<string, list<int>>|null Inverted index: first token of phrase -> group indices */
    private static ?array $synonymInvertedIndex = null;

    /** @var array<string, int>|null Cached hash-set of multi-industry Vietnamese abbreviations & loanwords */
    private static ?array $loanwordSetCache = null;

    /**
     * @return list<list<string>>
     */
    private function getSynonymGroups(): array
    {
        if (self::$synonymGroupsCache === null) {
            /** @var list<list<string>> $groups */
            $groups = require __DIR__.'/Data/vietnamese_synonym_groups.php';
            self::$synonymGroupsCache = $groups;

            $inv = [];
            foreach ($groups as $gIdx => $group) {
                foreach ($group as $phrase) {
                    $firstTok = strtok($phrase, ' ');
                    if ($firstTok !== false && $firstTok !== '') {
                        $inv[$firstTok][$gIdx] = true;
                    }
                }
            }
            self::$synonymInvertedIndex = array_map('array_keys', $inv);
        }

        return self::$synonymGroupsCache;
    }

    /**
     * Find all synonym groups matching a normalized query in O(query_tokens) via inverted index.
     *
     * @return list<array{group: list<string>, matched_phrase: string}>
     */
    private function matchSynonymGroups(string $normQuery): array
    {
        $groups = $this->getSynonymGroups();
        $inv = self::$synonymInvertedIndex ?? [];
        $padded = ' '.$normQuery.' ';
        $tokens = array_unique(explode(' ', trim($normQuery)));

        $candidateGroupIds = [];
        foreach ($tokens as $tok) {
            if (isset($inv[$tok])) {
                foreach ($inv[$tok] as $gIdx) {
                    $candidateGroupIds[$gIdx] = true;
                }
            }
        }

        $hits = [];
        foreach (array_keys($candidateGroupIds) as $gIdx) {
            $group = $groups[$gIdx];
            foreach ($group as $phrase) {
                if (str_contains($padded, ' '.$phrase.' ')) {
                    $hits[] = ['group' => $group, 'matched_phrase' => $phrase];
                    break;
                }
            }
        }

        return $hits;
    }

    /**
     * @return array<string, int>
     */
    private function getLoanwordSet(): array
    {
        if (self::$loanwordSetCache === null) {
            /** @var list<string> $words */
            $words = require __DIR__.'/Data/vietnamese_loanwords_and_abbreviations.php';
            self::$loanwordSetCache = array_flip($words);
        }

        return self::$loanwordSetCache;
    }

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
        foreach ($this->matchSynonymGroups($normQuery) as $hit) {
            foreach ($hit['group'] as $phrase) {
                if (! str_contains($phrase, ' ')) {
                    $weights[$phrase] = max($weights[$phrase] ?? 0.0, 0.55);
                } else {
                    $weights[$phrase] = max($weights[$phrase] ?? 0.0, 0.75);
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

    /**
     * Build corpus-wide IDF map and vocabulary from a list of chunk texts/titles (100% industry-agnostic).
     *
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     * @return array{idf: array<string, float>, vocab: list<string>, doc_count: int}
     */
    public function buildCorpusStats(array $chunks): array
    {
        $n = count($chunks);
        if ($n === 0) {
            return ['idf' => [], 'vocab' => [], 'doc_count' => 0];
        }

        $df = [];
        foreach ($chunks as $chunk) {
            $combined = ($chunk['source'] ?? '').' '.($chunk['title'] ?? '').' '.($chunk['content'] ?? '');
            $unique = array_unique($this->tokenize($combined, false));
            foreach ($unique as $tok) {
                $df[$tok] = ($df[$tok] ?? 0) + 1;
            }
        }

        $idf = [];
        foreach ($df as $tok => $freq) {
            // Standard BM25+ smoothed IDF: rare technical/domain terms score 3-4x higher than generic words like "gia"
            $idf[$tok] = round(log(1.0 + (($n - $freq + 0.5) / ($freq + 0.5))) + 0.25, 4);
        }

        return [
            'idf' => $idf,
            'vocab' => array_map('strval', array_keys($df)),
            'doc_count' => $n,
        ];
    }

    /**
     * Recover 1-character typos (e.g. "webiste" -> "website") against the active KB vocabulary.
     *
     * @param  list<string>  $corpusVocab
     */
    public function fuzzyResolveToken(string $token, array $corpusVocab): ?string
    {
        $len = strlen($token);
        if ($len < 5 || $corpusVocab === []) {
            return null;
        }

        $bestMatch = null;
        $bestDist = 2;

        foreach ($corpusVocab as $rawCandidate) {
            $candidate = (string) $rawCandidate;
            if ($candidate === '' || ctype_digit($candidate)) {
                continue;
            }
            $candLen = strlen($candidate);
            if (abs($candLen - $len) > 1) {
                continue;
            }
            if ($candidate[0] !== $token[0] && $candidate[$candLen - 1] !== $token[$len - 1]) {
                continue;
            }
            $dist = levenshtein($token, $candidate);
            if ($dist === 1 && $dist < $bestDist) {
                $bestDist = $dist;
                $bestMatch = $candidate;
                break;
            }
            // Adjacent character transposition (Damerau-Levenshtein = 1, standard Levenshtein = 2, e.g. "webiste" <-> "website")
            if ($dist === 2 && $candLen === $len && $this->isSingleAdjacentTransposition($token, $candidate)) {
                $bestDist = 1;
                $bestMatch = $candidate;
                break;
            }
        }

        return $bestMatch;
    }

    /**
     * Corpus-aware BM25-IDF scoring with typo recovery and dampened generic synonym expansion.
     *
     * @param  array<string, float>  $idfMap
     * @param  list<string>  $corpusVocab
     */
    public function scoreDocumentWithIdf(
        string $query,
        string $docText,
        string $docTitle,
        array $idfMap,
        array $corpusVocab = []
    ): float {
        $rawTokens = $this->tokenize($query, true);
        if ($rawTokens === []) {
            $rawTokens = $this->tokenize($query, false);
        }
        if ($rawTokens === []) {
            return 0.0;
        }

        // Resolve typos against corpus vocab when exact token is absent from corpus
        $resolvedTokens = [];
        foreach ($rawTokens as $tok) {
            if (! isset($idfMap[$tok]) && $corpusVocab !== []) {
                $fixed = $this->fuzzyResolveToken($tok, $corpusVocab);
                $resolvedTokens[] = $fixed ?? $tok;
            } else {
                $resolvedTokens[] = $tok;
            }
        }

        $maxIdf = $idfMap !== [] ? max($idfMap) : 2.0;
        $defaultRareIdf = max(1.6, $maxIdf * 0.85);

        $weights = [];
        foreach ($resolvedTokens as $tok) {
            $idf = $idfMap[$tok] ?? $defaultRareIdf;
            $weights[$tok] = max($weights[$tok] ?? 0.0, $idf);
        }

        foreach ($this->bigrams($resolvedTokens) as $bigram) {
            [$w1, $w2] = explode(' ', $bigram, 2);
            $biIdf = (($idfMap[$w1] ?? 1.2) + ($idfMap[$w2] ?? 1.2)) * 0.85;
            $weights[$bigram] = max($weights[$bigram] ?? 0.0, $biIdf);
        }

        // Synonym expansion: damped weight so generic "gia" synonyms NEVER overpower rare terms like "vps"/"cpanel"/"implant"
        $normQuery = $this->normalizeForSearch(implode(' ', $resolvedTokens).' '.$query);
        foreach ($this->matchSynonymGroups($normQuery) as $hit) {
            $matchedPhrase = $hit['matched_phrase'];
            foreach ($hit['group'] as $phrase) {
                if ($phrase === $matchedPhrase) {
                    continue;
                }
                if (! str_contains($phrase, ' ')) {
                    $synIdf = min($idfMap[$phrase] ?? 1.0, 1.5);
                    $weights[$phrase] = max($weights[$phrase] ?? 0.0, $synIdf * 0.35);
                } else {
                    $weights[$phrase] = max($weights[$phrase] ?? 0.0, 0.75);
                    foreach (explode(' ', $phrase) as $sub) {
                        $subIdf = min($idfMap[$sub] ?? 0.9, 1.3);
                        $weights[$sub] = max($weights[$sub] ?? 0.0, $subIdf * 0.25);
                    }
                }
            }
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
        $lenNorm = 0.75 + 0.25 * min($docLen / 85.0, 2.5);

        $score = 0.0;
        $primaryHitWeight = 0.0;
        $totalPrimaryWeight = 0.0;
        $primarySet = array_flip($resolvedTokens);

        foreach ($resolvedTokens as $tok) {
            $totalPrimaryWeight += ($idfMap[$tok] ?? $defaultRareIdf);
        }

        foreach ($weights as $term => $weight) {
            $isPrimary = isset($primarySet[$term]);
            if (str_contains($term, ' ')) {
                if (str_contains($normTitle, $term)) {
                    $score += $weight * 2.4;
                } elseif (str_contains($normDoc, $term)) {
                    $score += $weight * 1.4;
                }

                continue;
            }

            $tfDoc = (float) ($docCounts[$term] ?? 0);
            $tfTitle = (float) ($titleCounts[$term] ?? 0);

            if ($tfTitle > 0) {
                $score += $weight * 2.5;
                if ($isPrimary) {
                    $primaryHitWeight += $weight;
                }
            }
            if ($tfDoc > 0) {
                $bm25Tf = ($tfDoc * 2.2) / ($tfDoc + 1.2 * $lenNorm);
                $score += $weight * $bm25Tf;
                if ($isPrimary && $tfTitle <= 0) {
                    $primaryHitWeight += $weight;
                }
            }
        }

        $queryPlain = $this->normalizeForSearch($query);
        if (strlen($queryPlain) >= 6 && str_contains($normTitle.' '.$normDoc, $queryPlain)) {
            $score += 3.0;
        }

        if ($totalPrimaryWeight > 0 && $primaryHitWeight > 0) {
            $coverage = min(1.0, $primaryHitWeight / $totalPrimaryWeight);
            $score *= (0.75 + 0.45 * $coverage);
        }

        return round($score, 4);
    }

    /**
     * Pure Vietnamese orthographic phonotactics detector backed by the OPcache-compiled
     * multi-industry Vietnamese abbreviations & loanwords lexicon (`Data/vietnamese_loanwords_and_abbreviations.php`)
     * plus each tenant's live KB vocabulary.
     * Returns true ONLY when a Vietnamese message contains a lowercase non-KB, non-loanword token that violates
     * mathematical Vietnamese syllable rules (non-Vietnamese letters f/j/w/z, invalid coda consonants,
     * uncomposed double Telex vowels, or impossible consonant clusters) — so 90%+ of clean messages
     * incur 0ms / 0-token overhead while ANY typo in ANY industry triggers selective LLM normalization.
     *
     * @param  list<string>  $protectedVocab  Active tenant KB tokens (lowercase ASCII) that are never flagged
     */
    public function hasSuspectedVietnameseTypo(string $text, array $protectedVocab = []): bool
    {
        $trimmed = trim($text);
        if ($trimmed === '' || mb_strlen($trimmed, 'UTF-8') < 4 || mb_strlen($trimmed, 'UTF-8') > 320) {
            return false;
        }

        // Skip pure English sentences & simple greetings/thanks (must have Vietnamese diacritics or clear Vietnamese structure cue)
        $hasViDiacritics = preg_match('/[ăâđêôơưáàảãạấầẩẫậắằẳẵặéèẻẽẹếềểễệíìỉĩịóòỏõọốồổỗộớờởỡợúùủũụứừửữựýỳỷỹỵ]/iu', $trimmed) === 1;
        if (! $hasViDiacritics) {
            $englishMarkers = preg_match_all('/\b(?:i|we|you|my|our|your|the|is|are|was|were|do|does|did|can|could|would|should|will|want|need|build|make|get|buy|have|has|had|this|that|these|those|what|where|when|which|who|why|how|with|from|about|for|and|or|to|of|in|on|please|hello|hi|hey|thanks|thank|price|pricing|refund|policy|warranty|package|service|compare|monthly|support|contact)\b/i', $trimmed);
            if ($englishMarkers >= 2) {
                return false;
            }
            $viCue = preg_match('/\b(?:ban|toi|minh|anh|chi|em|ben|khong|ko|gi|nao|nhung|gia|ban|thue|goi|dich|vu|cho|bao|nhieu|lam|chay|co|duoc|hoi|xem|gui|may|the|sao|nha|chinh|hoan|tien|tra|gop|cam|on|chao)\b/i', $trimmed) === 1;
            if (! $viCue) {
                return false;
            }
        }

        // Skip short pure greeting / thank-you messages so FastRouter handles them with 0 HTTP calls
        if (preg_match('/^\s*(?:xin\s+ch[aà]o|ch[aà]o(?:\s+(?:b[aạ]n|shop|ad|anh|ch[iị]|em|bot))?|hello|hi|hey|alo|c[aả]m\s+[oơ]n(?:\s+(?:b[aạ]n|shop|ad|anh|ch[iị]|em|nhi[eề]u|nha|nh[eé]))?|thanks?(?:\s+you)?|tks|ok(?:e|ey)?)\s*[!?.]*\s*$/ui', $trimmed) === 1) {
            return false;
        }

        $protectedSet = array_flip(array_map('strtolower', $protectedVocab));
        $loanwordSet = $this->getLoanwordSet();

        // Strip URLs, email addresses & numeric+unit specs (e.g. "500ml", "128gb", "200m2", "5000mah") before phonotactic inspection
        $cleanForScan = preg_replace('/https?:\/\/\S+|[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}|\b\d+(?:[.,]\d+)?[a-z]{1,4}\b/i', ' ', $trimmed) ?? $trimmed;

        // Inspect standalone alpha tokens
        if (! preg_match_all('/(?<![\/@.\-_])\b([\p{L}]{2,12})\b(?![\/@.\-_])/u', $cleanForScan, $matches)) {
            return false;
        }

        foreach ($matches[1] as $raw) {
            // Skip ALL-CAPS acronyms (GFI, VPS, CRM, API), proper nouns starting with uppercase inside a sentence, or CamelCase brands
            if (mb_strtoupper($raw, 'UTF-8') === $raw || preg_match('/^[A-Z][a-z]+[A-Z]/', $raw) === 1) {
                continue;
            }

            $ascii = $this->stripAccents($raw);
            if ($ascii === '' || isset($protectedSet[$ascii]) || isset($loanwordSet[$ascii])) {
                continue;
            }

            // 1. Non-Vietnamese alphabet letters (f, j, w, z NEVER exist in Vietnamese orthography — they are Telex keys!)
            if (preg_match('/[fjwz]/', $ascii) === 1) {
                return true;
            }

            // 2. Uncomposed double Telex vowels (aa, ee, oo, uu) or invalid Vietnamese coda consonants
            // Valid Vietnamese syllable codas are ONLY: a,e,i,o,u,y, c, ch, m, n, ng, nh, p, t
            if (preg_match('/(?:aa|ee|oo|uu)/', $ascii) === 1) {
                return true;
            }

            if (preg_match('/[bdklqrsvx]$/', $ascii) === 1) {
                return true;
            }

            // Trailing 'g' without 'ng', or trailing 'h' without 'ch'/'nh'
            if (preg_match('/[^n]g$/', $ascii) === 1 || preg_match('/[^cn]h$/', $ascii) === 1) {
                return true;
            }

            // 3. Impossible Vietnamese consonant clusters (e.g. "bna", "snar", "bsan", "dcih", "tht", "khn")
            if (preg_match('/^(?:bn|bs|dc|dk|dl|dm|dn|dt|gn|gs|hn|kn|ks|ln|mn|ms|nc|nd|nk|nl|nm|np|ns|nt|pn|ps|sn|st|tb|tc|td|tk|tl|tm|tn|tp|ts|vn|vs)/', $ascii) === 1
                || preg_match('/(?:[bcdfghklmnpqrstvwxz]{4,}|[^aeiouy]{3}$)/', $ascii) === 1) {
                return true;
            }

            // 4. Impossible vowel-cluster transposition (e.g. "nhiue", "tiuen")
            // Strip Vietnamese digraph onsets "gi" / "qu" first (e.g. "gioi" -> "oi", "quyen" -> "yen", "giau" -> "au") so valid words never false-trigger!
            $vowelScan = preg_replace('/^(?:gi|qu)(?=[aeiouy])/', '', $ascii) ?? $ascii;
            if (preg_match('/[aeiouy]{3,}/', $vowelScan, $vm) === 1) {
                $cluster = $vm[0];
                $validTriphthongs = ['ieu', 'yeu', 'uoi', 'uai', 'uay', 'oai', 'oay', 'uya', 'oeo', 'uou', 'iua', 'oao', 'uiu'];
                if (! in_array($cluster, $validTriphthongs, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * For out-of-vocabulary query tokens (e.g. cross-lingual English queries against a Vietnamese KB),
     * map matching synonym groups to high-IDF tokens that actually exist in the active tenant's corpus.
     *
     * @param  array<string, float>  $idfMap
     * @return array<string, float>  map of corpus token => idf
     */
    public function expandOovSynonymTokens(string $query, array $idfMap, int $docCount): array
    {
        if ($idfMap === [] || trim($query) === '') {
            return [];
        }

        $tokens = $this->tokenize($query, true);
        if ($tokens === []) {
            return [];
        }

        $oovTokens = [];
        foreach ($tokens as $tok) {
            if (! isset($idfMap[$tok]) && strlen($tok) >= 3 && ! ctype_digit($tok)) {
                $oovTokens[$tok] = true;
            }
        }
        if ($oovTokens === []) {
            return [];
        }

        $n = max($docCount, 1);
        // Ultra-rare threshold: counterpart token must appear in <= 25% of this tenant's chunks
        $rareThreshold = log(1.0 + (($n - ($n * 0.25) + 0.5) / (($n * 0.25) + 0.5))) + 0.25;
        $normQuery = $this->normalizeForSearch($query);
        $resolved = [];

        foreach ($this->matchSynonymGroups($normQuery) as $hit) {
            $group = $hit['group'];
            $triggeredByOov = false;
            foreach ($group as $phrase) {
                if (! str_contains(' '.$normQuery.' ', ' '.$phrase.' ')) {
                    continue;
                }
                foreach (explode(' ', $phrase) as $part) {
                    if (isset($oovTokens[$part])) {
                        $triggeredByOov = true;
                        break 2;
                    }
                }
            }
            if (! $triggeredByOov) {
                continue;
            }

            foreach ($group as $phrase) {
                foreach (explode(' ', $phrase) as $part) {
                    if (strlen($part) < 3 || isset($oovTokens[$part])) {
                        continue;
                    }
                    if (isset($idfMap[$part]) && $idfMap[$part] >= $rareThreshold) {
                        $resolved[$part] = $idfMap[$part];
                    }
                }
            }
        }

        arsort($resolved);

        return $resolved;
    }

    private function isSingleAdjacentTransposition(string $a, string $b): bool
    {
        $len = strlen($a);
        $diffs = [];
        for ($i = 0; $i < $len; $i++) {
            if ($a[$i] !== $b[$i]) {
                $diffs[] = $i;
                if (count($diffs) > 2) {
                    return false;
                }
            }
        }

        return count($diffs) === 2
            && $diffs[1] === $diffs[0] + 1
            && $a[$diffs[0]] === $b[$diffs[1]]
            && $a[$diffs[1]] === $b[$diffs[0]];
    }
}
