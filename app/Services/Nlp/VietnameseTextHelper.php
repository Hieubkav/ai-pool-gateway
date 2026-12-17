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
     * Find all matched synonym taxonomy groups for a raw query string (domain-agnostic SSOT).
     *
     * @return list<array{group: list<string>, matched_phrase: string}>
     */
    public function findMatchedSynonymGroups(string $text): array
    {
        $norm = $this->normalizeForSearch($text);
        if ($norm === '') {
            return [];
        }

        return $this->matchSynonymGroups($norm);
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
     * Accented Vietnamese content words whose accentless form collides with a stopword
     * (e.g. "bán" = sell vs "bạn" = you) — never stripped when diacritics are present.
     *
     * @var list<string>
     */
    private const PROTECTED_ACCENTED_WORDS = [
        'bán', 'bản', 'tên', 'đặt', 'cần', 'mới',
    ];

    /**
     * @return list<string>
     */
    public function tokenize(string $text, bool $removeStopWords = true): array
    {
        if (trim($text) === '') {
            return [];
        }

        if (! $removeStopWords) {
            $normalized = $this->normalizeForSearch($text);
            if ($normalized === '') {
                return [];
            }

            $tokens = [];
            foreach (explode(' ', $normalized) as $word) {
                if ($word !== '' && strlen($word) >= 2) {
                    $tokens[] = $word;
                }
            }

            return $tokens;
        }

        // Preserve accented substantive homographs (e.g. "bán" != "bạn") before stopword removal
        $rawParts = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = [];

        foreach ($rawParts as $rawWord) {
            $isProtectedAccented = in_array($rawWord, self::PROTECTED_ACCENTED_WORDS, true);
            $ascii = $this->stripAccents($rawWord);
            $ascii = preg_replace('/[^a-z0-9]+/i', '', $ascii) ?? $ascii;
            if ($ascii === '' || strlen($ascii) < 2) {
                continue;
            }
            if (! $isProtectedAccented && in_array($ascii, self::STOP_WORDS, true)) {
                continue;
            }
            $tokens[] = $ascii;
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
     * Precompute per-document search normalization and token-frequency stats once per cached KB index
     * so warm BM25 queries avoid re-tokenizing every chunk on every request (O(1) hash lookups).
     *
     * @return array{
     *     doc_tf: array<string, int>,
     *     title_tf: array<string, int>,
     *     len_norm: float,
     *     norm_doc: string,
     *     norm_title: string,
     *     norm_combined: string
     * }
     */
    public function buildDocumentScoringStats(string $docText, string $docTitle = ''): array
    {
        $normDoc = $this->normalizeForSearch($docText);
        $normTitle = $this->normalizeForSearch($docTitle);
        $docTokens = $this->tokenize($docText, false);
        $titleTokens = $this->tokenize($docTitle, false);

        $docCounts = array_count_values($docTokens);
        $titleCounts = array_count_values($titleTokens);
        $docLen = max(count($docTokens), 1);
        $lenNorm = 0.75 + 0.25 * min($docLen / 85.0, 2.5);

        return [
            'doc_tf' => $docCounts,
            'title_tf' => $titleCounts,
            'len_norm' => $lenNorm,
            'norm_doc' => $normDoc,
            'norm_title' => $normTitle,
        ];
    }

    /**
     * Prepare a query's resolved tokens, IDF weights, bigrams, and damped synonyms ONCE per query
     * instead of recomputing per chunk inside rankSparse().
     *
     * @param  array<string, float>  $idfMap
     * @param  list<string>  $corpusVocab
     * @return array{
     *     weights: array<string, float>,
     *     primary_set: array<string, int>,
     *     total_primary_weight: float,
     *     query_plain: string
     * }
     */
    public function prepareQueryProfile(string $query, array $idfMap, array $corpusVocab = []): array
    {
        $rawTokens = $this->tokenize($query, true);
        if ($rawTokens === []) {
            $rawTokens = $this->tokenize($query, false);
        }
        if ($rawTokens === []) {
            return [
                'weights' => [],
                'primary_set' => [],
                'total_primary_weight' => 0.0,
                'query_plain' => '',
            ];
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

        $totalPrimaryWeight = 0.0;
        foreach ($resolvedTokens as $tok) {
            $totalPrimaryWeight += ($idfMap[$tok] ?? $defaultRareIdf);
        }

        return [
            'weights' => $weights,
            'primary_set' => array_flip($resolvedTokens),
            'total_primary_weight' => $totalPrimaryWeight,
            'query_plain' => $this->normalizeForSearch($query),
        ];
    }

    /**
     * Score a precomputed query profile against precomputed document stats (fast hot-path BM25-IDF).
     *
     * @param  array{weights: array<string, float>, primary_set: array<string, int>, total_primary_weight: float, query_plain: string}  $queryProfile
     * @param  array{doc_tf: array<string, int>, title_tf: array<string, int>, len_norm: float, norm_doc: string, norm_title: string, norm_combined: string}  $docStats
     */
    public function scorePrecomputedDocument(array $queryProfile, array $docStats): float
    {
        $weights = $queryProfile['weights'] ?? [];
        if ($weights === []) {
            return 0.0;
        }

        $docCounts = $docStats['doc_tf'] ?? [];
        $titleCounts = $docStats['title_tf'] ?? [];
        if ($docCounts === [] && $titleCounts === []) {
            return 0.0;
        }

        $lenNorm = (float) ($docStats['len_norm'] ?? 1.0);
        $normDoc = (string) ($docStats['norm_doc'] ?? '');
        $normTitle = (string) ($docStats['norm_title'] ?? '');
        $primarySet = $queryProfile['primary_set'] ?? [];
        $totalPrimaryWeight = (float) ($queryProfile['total_primary_weight'] ?? 0.0);
        $queryPlain = (string) ($queryProfile['query_plain'] ?? '');

        $score = 0.0;
        $primaryHitWeight = 0.0;

        foreach ($weights as $term => $weight) {
            $isPrimary = isset($primarySet[$term]);
            if (str_contains($term, ' ')) {
                if ($normTitle !== '' && str_contains($normTitle, $term)) {
                    $score += $weight * 2.4;
                } elseif ($normDoc !== '' && str_contains($normDoc, $term)) {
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
        $queryProfile = $this->prepareQueryProfile($query, $idfMap, $corpusVocab);
        if ($queryProfile['weights'] === []) {
            return 0.0;
        }

        return $this->scorePrecomputedDocument(
            $queryProfile,
            $this->buildDocumentScoringStats($docText, $docTitle)
        );
    }

    /**
     * Lightweight KISS trigger for full-sentence Vietnamese LLM normalization (ZERO static dictionaries).
     *
     * Returns true when a Vietnamese message needs full-sentence cleanup into standard accented Vietnamese:
     * 1) Accentless Vietnamese sentence (e.g. "shop co ban nhung mon gi", "shop cos ban nhung mon gif", "web ban hang bnhiu")
     * 2) Accented sentence containing a lowercase non-KB token with Telex/typo orthography or teencode shorthand
     *
     * Returns false (0ms skip) for clean accented Vietnamese, pure English, greetings/thanks, or KB/ALL-CAPS tokens.
     *
     * @param  list<string>  $protectedVocab  Active tenant KB tokens (lowercase ASCII) that are never flagged
     */
    public function hasSuspectedVietnameseTypo(string $text, array $protectedVocab = []): bool
    {
        $trimmed = trim($text);
        if ($trimmed === '' || mb_strlen($trimmed, 'UTF-8') < 4 || mb_strlen($trimmed, 'UTF-8') > 320) {
            return false;
        }

        // Skip short pure greetings / thanks so FastRouter handles them at 0 tokens
        if (preg_match('/^\s*(?:xin\s+ch[aà]o|ch[aà]o(?:\s+(?:b[aạ]n|shop|ad|anh|ch[iị]|em|bot))?(?:\s+[aạ])?|hello(?:\s+there)?|hi(?:\s+there)?|hey(?:\s+there)?|alo(?:\s+(?:b[aạ]n|shop|ad|anh|ch[iị]|em)(?:\s+[oơ]i)?)?|c[aả]m\s+[oơ]n(?:\s+(?:b[aạ]n|shop|ad|anh|ch[iị]|em|nhi[eề]u|nha|nh[eé]|r[aấ]t)){0,4}|thanks?(?:\s+you)?|tks|ok(?:e|ey)?)\s*[!?.]*\s*$/ui', $trimmed) === 1) {
            return false;
        }

        // Strip URLs, emails & numeric+unit specs before inspection
        $cleanForScan = preg_replace('/https?:\/\/\S+|[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}|\b\d+(?:[.,]\d+)?[a-z]{1,4}\b/i', ' ', $trimmed) ?? $trimmed;

        $hasViDiacritics = preg_match('/[ăâđêôơưáàảãạấầẩẫậắằẳẵặéèẻẽẹếềểễệíìỉĩịóòỏõọốồổỗộớờởỡợúùủũụứừửữựýỳỷỹỵ]/iu', $cleanForScan) === 1;
        if (! $hasViDiacritics) {
            // Pure English sentences stay untouched
            $englishMarkers = preg_match_all('/\b(?:i|we|you|my|our|your|the|is|are|was|were|do|does|did|can|could|would|should|will|want|need|build|make|get|buy|have|has|had|this|that|these|those|what|where|when|which|who|why|how|with|from|about|for|and|or|to|of|in|on|please|hello|hi|hey|thanks|thank|price|pricing|refund|policy|warranty|package|service|compare|monthly|support|contact)\b/i', $cleanForScan);
            if ($englishMarkers >= 2) {
                return false;
            }

            // Any accentless Vietnamese message (>= 2 words) goes straight to full-sentence LLM normalization
            return preg_match_all('/[\p{L}]{2,}/u', $cleanForScan) >= 2;
        }

        $protectedSet = array_flip(array_merge(
            array_map('strtolower', $protectedVocab),
            ['web', 'website', 'app', 'shop', 'ad', 'admin', 'bot', 'zalo', 'email', 'mail', 'facebook', 'hotline', 'online', 'sale', 'link', 'sdt']
        ));

        // Catch high-frequency unambiguous Vietnamese chat shorthand inside mixed-diacritic sentences
        // (zero large dictionary: just triggers full-sentence LLM normalization in F3)
        if (preg_match('/(?<![\p{L}\p{N}])(?:ko|nhiu|bnh|mún|zậy|rùi|hok|đc|bgia|ntn)(?![\p{L}\p{N}])/ui', $cleanForScan) === 1
            || preg_match('/\b(?:có|được|giảm|hỗ\s+trợ|bán|làm|nhận|tặng|xuất|gửi)\s+k(?:\s+(?:ạ|nhỉ|nha|nhé|shop|ad))?\s*[?!.]*$/ui', $cleanForScan) === 1) {
            return true;
        }

        if (! preg_match_all('/(?<![\/@.\-_])\b([\p{L}]{2,12})\b(?![\/@.\-_])/u', $cleanForScan, $matches)) {
            return false;
        }

        foreach ($matches[1] as $raw) {
            // Skip ALL-CAPS acronyms (GFI, VPS, CRM, API), TitleCase / CamelCase brand names
            if (mb_strtoupper($raw, 'UTF-8') === $raw || preg_match('/^[A-Z]/u', $raw) === 1) {
                continue;
            }

            $ascii = $this->stripAccents($raw);
            if ($ascii === '' || isset($protectedSet[$ascii])) {
                continue;
            }

            // Non-Vietnamese Telex letters, double Telex vowels, or invalid Vietnamese syllable codas/clusters
            if (preg_match('/[fjwz]|aa|ee|oo|uu|[bdklqrsvx]$|[^n]g$|[^cn]h$/', $ascii) === 1) {
                return true;
            }

            if (preg_match('/^(?:bn|bs|dc|dk|dl|dm|dn|dt|gn|gs|hn|kn|ks|ln|mn|ms|nc|nd|nk|nl|nm|np|ns|nt|pn|ps|sn|st|tb|tc|td|tk|tl|tm|tn|tp|ts|vn|vs)/', $ascii) === 1
                || preg_match('/(?:[bcdfghklmnpqrstvwxz]{4,}|[^aeiouy]{3}$)/', $ascii) === 1) {
                return true;
            }

            $vowelScan = preg_replace('/^(?:gi|qu)(?=[aeiouy])/', '', $ascii) ?? $ascii;
            if (preg_match('/[aeiouy]{3,}/', $vowelScan, $vm) === 1
                && ! in_array($vm[0], ['ieu', 'yeu', 'uoi', 'uai', 'uay', 'oai', 'oay', 'uya', 'oeo', 'uou', 'iua', 'oao', 'uiu'], true)) {
                return true;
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
