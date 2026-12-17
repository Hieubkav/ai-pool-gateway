<?php

declare(strict_types=1);

namespace VietLint;

final class Tokenizer
{
    /**
     * Tokenize a PHP file into rich structured metadata using PHP's native lexer.
     *
     * @return array{
     *   valid: bool,
     *   parse_error: ?string,
     *   lines: list<string>,
     *   line_count: int,
     *   tokens: list<array{id: int|string, text: string, line: int}>,
     *   imports: list<array{class: string, line: int}>,
     *   classes: list<array{name: string, kind: string, implements: list<string>, line: int}>,
     *   constants: list<array{name: string, line: int}>,
     *   strings: list<array{value: string, raw: string, line: int}>,
     *   calls: list<array{name: string, qualifier: ?string, line: int}>,
     *   methods: list<array{name: string, visibility: string, start_line: int, end_line: int, body_raw: string, normalized_tokens: list<string>, token_count: int}>
     * }
     */
    public static function analyze(string $content): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $lineCount = count($lines);

        try {
            $rawTokens = \PhpToken::tokenize($content, TOKEN_PARSE);
        } catch (\ParseError $e) {
            return [
                'valid' => false,
                'parse_error' => $e->getMessage().' (line '.$e->getLine().')',
                'lines' => $lines,
                'line_count' => $lineCount,
                'tokens' => [],
                'imports' => [],
                'classes' => [],
                'constants' => [],
                'strings' => [],
                'calls' => [],
                'methods' => [],
            ];
        }

        $tokens = [];
        foreach ($rawTokens as $tok) {
            $tokens[] = [
                'id' => $tok->id,
                'text' => $tok->text,
                'line' => $tok->line,
            ];
        }

        $imports = self::extractImports($tokens);
        $classes = self::extractClasses($tokens);
        $constants = self::extractConstants($tokens);
        $strings = self::extractStrings($tokens);
        $calls = self::extractCalls($tokens);
        $methods = self::extractMethods($tokens);

        return [
            'valid' => true,
            'parse_error' => null,
            'lines' => $lines,
            'line_count' => $lineCount,
            'imports' => $imports,
            'classes' => $classes,
            'constants' => $constants,
            'strings' => $strings,
            'calls' => $calls,
            'methods' => $methods,
        ];
    }

    /**
     * @param  list<array{id: int|string, text: string, line: int}>  $tokens
     * @return list<array{class: string, line: int}>
     */
    private static function extractImports(array $tokens): array
    {
        $imports = [];
        $count = count($tokens);
        $braceDepth = 0;

        for ($i = 0; $i < $count; $i++) {
            $tok = $tokens[$i];
            if ($tok['text'] === '{') {
                $braceDepth++;
                continue;
            }
            if ($tok['text'] === '}') {
                $braceDepth = max(0, $braceDepth - 1);
                continue;
            }

            if ($braceDepth === 0 && $tok['id'] === T_USE) {
                $line = $tok['line'];
                $buf = '';
                $j = $i + 1;
                while ($j < $count && $tokens[$j]['text'] !== ';' && $tokens[$j]['text'] !== '(') {
                    if ($tokens[$j]['id'] !== T_COMMENT && $tokens[$j]['id'] !== T_DOC_COMMENT) {
                        $buf .= $tokens[$j]['text'];
                    }
                    $j++;
                }
                if ($j < $count && $tokens[$j]['text'] === ';') {
                    $clean = trim(preg_replace('/\s+/', ' ', $buf) ?? '');
                    if ($clean !== '') {
                        $imports[] = ['class' => $clean, 'line' => $line];
                    }
                }
            }
        }

        return $imports;
    }

    /**
     * @param  list<array{id: int|string, text: string, line: int}>  $tokens
     * @return list<array{name: string, kind: string, implements: list<string>, line: int}>
     */
    private static function extractClasses(array $tokens): array
    {
        $classes = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $id = $tokens[$i]['id'];
            if (! in_array($id, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
                continue;
            }
            // Skip anonymous classes `new class` or `Foo::class`
            $prev = self::prevSignificant($tokens, $i);
            if ($prev !== null && in_array($prev['id'], [T_NEW, T_DOUBLE_COLON], true)) {
                continue;
            }

            $next = self::nextSignificant($tokens, $i);
            if ($next === null || $next['id'] !== T_STRING) {
                continue;
            }

            $implements = [];
            $j = $i + 1;
            $inImplements = false;
            $currentIface = '';
            while ($j < $count && $tokens[$j]['text'] !== '{') {
                $t = $tokens[$j];
                if ($t['id'] === T_IMPLEMENTS) {
                    $inImplements = true;
                } elseif ($inImplements) {
                    if ($t['text'] === ',') {
                        if (trim($currentIface) !== '') {
                            $implements[] = trim($currentIface);
                        }
                        $currentIface = '';
                    } elseif (! in_array($t['id'], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                        $currentIface .= $t['text'];
                    }
                }
                $j++;
            }
            if ($inImplements && trim($currentIface) !== '') {
                $implements[] = trim($currentIface);
            }

            $classes[] = [
                'name' => $next['text'],
                'kind' => strtolower($tokens[$i]['text']),
                'implements' => $implements,
                'line' => $tokens[$i]['line'],
            ];
        }

        return $classes;
    }

    /**
     * @param  list<array{id: int|string, text: string, line: int}>  $tokens
     * @return list<array{name: string, line: int}>
     */
    private static function extractConstants(array $tokens): array
    {
        $constants = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if ($tokens[$i]['id'] !== T_CONST) {
                continue;
            }
            $next = self::nextSignificant($tokens, $i);
            if ($next !== null && $next['id'] === T_STRING) {
                $constants[] = [
                    'name' => $next['text'],
                    'line' => $next['line'],
                ];
            }
        }

        return $constants;
    }

    /**
     * @param  list<array{id: int|string, text: string, line: int}>  $tokens
     * @return list<array{value: string, raw: string, line: int}>
     */
    private static function extractStrings(array $tokens): array
    {
        $strings = [];
        foreach ($tokens as $tok) {
            if ($tok['id'] === T_CONSTANT_ENCAPSED_STRING) {
                $raw = $tok['text'];
                $unquoted = strlen($raw) >= 2 ? substr($raw, 1, -1) : $raw;
                $strings[] = [
                    'value' => $unquoted,
                    'raw' => $raw,
                    'line' => $tok['line'],
                ];
            } elseif ($tok['id'] === T_ENCAPSED_AND_WHITESPACE) {
                $strings[] = [
                    'value' => $tok['text'],
                    'raw' => $tok['text'],
                    'line' => $tok['line'],
                ];
            }
        }

        return $strings;
    }

    /**
     * @param  list<array{id: int|string, text: string, line: int}>  $tokens
     * @return list<array{name: string, qualifier: ?string, line: int}>
     */
    private static function extractCalls(array $tokens): array
    {
        $calls = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $tok = $tokens[$i];
            if ($tok['id'] !== T_STRING) {
                continue;
            }

            $next = self::nextSignificant($tokens, $i);
            if ($next === null || $next['text'] !== '(') {
                continue;
            }

            $prev = self::prevSignificant($tokens, $i);
            if ($prev !== null && in_array($prev['id'], [T_FUNCTION, T_NEW], true)) {
                continue;
            }

            $qualifier = null;
            if ($prev !== null && in_array($prev['id'], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true)) {
                $beforePrev = self::prevSignificantBefore($tokens, $i, 2);
                $qualifier = ($beforePrev['text'] ?? '').$prev['text'];
            }

            $calls[] = [
                'name' => $tok['text'],
                'qualifier' => $qualifier,
                'line' => $tok['line'],
            ];
        }

        return $calls;
    }

    /**
     * @param  list<array{id: int|string, text: string, line: int}>  $tokens
     * @return list<array{name: string, visibility: string, start_line: int, end_line: int, body_raw: string, normalized_tokens: list<string>, token_count: int}>
     */
    private static function extractMethods(array $tokens): array
    {
        $methods = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if ($tokens[$i]['id'] !== T_FUNCTION) {
                continue;
            }

            $nameTok = self::nextSignificant($tokens, $i);
            if ($nameTok === null || $nameTok['id'] !== T_STRING) {
                // Closure
                continue;
            }

            $visibility = 'public';
            $scanBack = $i - 1;
            $steps = 0;
            while ($scanBack >= 0 && $steps < 8) {
                $bt = $tokens[$scanBack];
                if (in_array($bt['id'], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $scanBack--;
                    continue;
                }
                if ($bt['id'] === T_PRIVATE) {
                    $visibility = 'private';
                    break;
                }
                if ($bt['id'] === T_PROTECTED) {
                    $visibility = 'protected';
                    break;
                }
                if ($bt['id'] === T_PUBLIC) {
                    $visibility = 'public';
                    break;
                }
                if (! in_array($bt['id'], [T_STATIC, T_FINAL, T_ABSTRACT], true)) {
                    break;
                }
                $scanBack--;
                $steps++;
            }

            // Find opening brace `{` (or `;` for abstract/interface)
            $j = $i + 1;
            while ($j < $count && $tokens[$j]['text'] !== '{' && $tokens[$j]['text'] !== ';') {
                $j++;
            }
            if ($j >= $count || $tokens[$j]['text'] !== '{') {
                continue;
            }

            $bodyStartIdx = $j;
            $depth = 0;
            $bodyRaw = '';
            $normalized = [];
            $endLine = $tokens[$i]['line'];

            for ($k = $bodyStartIdx; $k < $count; $k++) {
                $t = $tokens[$k];
                $bodyRaw .= $t['text'];
                $endLine = $t['line'];

                if ($t['text'] === '{' || $t['id'] === T_CURLY_OPEN || $t['id'] === T_DOLLAR_OPEN_CURLY_BRACES) {
                    $depth++;
                } elseif ($t['text'] === '}') {
                    $depth--;
                }

                // Collect normalized tokens for AST-like structural duplicate detection
                if (! in_array($t['id'], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    if ($t['id'] === T_VARIABLE) {
                        $normalized[] = '$VAR';
                    } elseif ($t['id'] === T_LNUMBER || $t['id'] === T_DNUMBER) {
                        $normalized[] = 'NUM';
                    } elseif ($t['id'] === T_CONSTANT_ENCAPSED_STRING) {
                        // Keep short semantic strings (<= 32 chars) lowercased, abstract long prose
                        $val = strlen($t['text']) <= 34 ? strtolower($t['text']) : 'STR_LONG';
                        $normalized[] = $val;
                    } else {
                        $normalized[] = strtolower($t['text']);
                    }
                }

                if ($depth === 0) {
                    break;
                }
            }

            $methods[] = [
                'name' => $nameTok['text'],
                'visibility' => $visibility,
                'start_line' => $tokens[$i]['line'],
                'end_line' => $endLine,
                'body_raw' => $bodyRaw,
                'normalized_tokens' => $normalized,
                'token_count' => count($normalized),
            ];
        }

        return $methods;
    }

    /**
     * @param  list<array{id: int|string, text: string, line: int}>  $tokens
     * @return ?array{id: int|string, text: string, line: int}
     */
    private static function nextSignificant(array $tokens, int $idx): ?array
    {
        $count = count($tokens);
        for ($j = $idx + 1; $j < $count; $j++) {
            if (! in_array($tokens[$j]['id'], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $tokens[$j];
            }
        }

        return null;
    }

    /**
     * @param  list<array{id: int|string, text: string, line: int}>  $tokens
     * @return ?array{id: int|string, text: string, line: int}
     */
    private static function prevSignificant(array $tokens, int $idx): ?array
    {
        for ($j = $idx - 1; $j >= 0; $j--) {
            if (! in_array($tokens[$j]['id'], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $tokens[$j];
            }
        }

        return null;
    }

    /**
     * @param  list<array{id: int|string, text: string, line: int}>  $tokens
     * @return ?array{id: int|string, text: string, line: int}
     */
    private static function prevSignificantBefore(array $tokens, int $idx, int $nth): ?array
    {
        $seen = 0;
        for ($j = $idx - 1; $j >= 0; $j--) {
            if (! in_array($tokens[$j]['id'], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $seen++;
                if ($seen === $nth) {
                    return $tokens[$j];
                }
            }
        }

        return null;
    }
}
