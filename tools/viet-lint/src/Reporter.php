<?php

declare(strict_types=1);

namespace VietLint;

final class Reporter
{
    private const C_RESET = "\033[0m";
    private const C_BOLD = "\033[1m";
    private const C_DIM = "\033[2m";
    private const C_RED = "\033[31m";
    private const C_YELLOW = "\033[33m";
    private const C_CYAN = "\033[36m";
    private const C_GREEN = "\033[32m";
    private const C_GRAY = "\033[90m";

    public static function renderRules(string $format = 'text', ?string $keyword = null): int
    {
        $rules = RuleCatalog::all();
        if ($keyword !== null && $keyword !== '') {
            $kw = strtolower($keyword);
            $rules = array_values(array_filter($rules, static function (array $r) use ($kw): bool {
                if (
                    str_contains(strtolower($r['group']), $kw)
                    || str_contains(strtolower($r['code']), $kw)
                    || str_contains(strtolower($r['id']), $kw)
                    || str_contains(strtolower($r['name']), $kw)
                ) {
                    return true;
                }
                foreach ($r['presets'] as $p) {
                    if (str_contains(strtolower($p), $kw)) {
                        return true;
                    }
                }

                return false;
            }));
        }

        if ($format === 'json') {
            echo json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;

            return 0;
        }

        $label = $keyword ? ' [Lọc theo: "'.$keyword.'"]' : '';
        echo "\n# Danh mục quy tắc kiến trúc AI Pool Gateway (".count($rules)." quy tắc){$label}:\n\n";

        if ($rules === []) {
            echo self::C_DIM.'  Không tìm thấy quy tắc nào khớp với từ khóa "'.$keyword.'".'.self::C_RESET."\n\n";

            return 0;
        }

        foreach ($rules as $rule) {
            $sev = $rule['severity'] === 'error'
                ? self::C_RED.'[lỗi]'.self::C_RESET
                : self::C_YELLOW.'[cảnh báo]'.self::C_RESET;
            $presetsLabel = self::C_DIM.' [Presets: '.implode(', ', $rule['presets']).']'.self::C_RESET;

            echo "{$sev} ".self::C_CYAN.$rule['id'].self::C_RESET.' '.self::C_BOLD.$rule['code'].self::C_RESET.$presetsLabel."\n";
            echo '  '.self::C_RED.'Vi phạm :'.self::C_RESET.' '.$rule['forbidden']."\n";
            echo '  '.self::C_GREEN.'Cách sửa:'.self::C_RESET.' '.$rule['allowed']."\n\n";
        }

        return 0;
    }

    /**
     * @param  list<array<string, mixed>>  $violations
     * @param  array{scannedFiles: int, elapsedMs: int, preset: string, targetPath: string}  $meta
     * @param  array{format?: string, report?: ?string, max?: int|string}  $options
     */
    public static function renderResults(array $violations, array $meta, array $options = []): int
    {
        $format = strtolower((string) ($options['format'] ?? 'text'));
        $preset = strtolower((string) ($meta['preset'] ?? 'ci'));
        $reportPath = $options['report'] ?? null;
        $maxRaw = $options['max'] ?? 100;
        $max = strtolower((string) $maxRaw) === 'all' ? PHP_INT_MAX : max(1, (int) $maxRaw);

        $errors = array_values(array_filter($violations, static fn (array $v): bool => ($v['severity'] ?? 'error') === 'error'));
        $warnings = array_values(array_filter($violations, static fn (array $v): bool => ($v['severity'] ?? 'error') === 'warn'));

        $summary = [
            'scannedFiles' => $meta['scannedFiles'],
            'errors' => count($errors),
            'warnings' => count($warnings),
            'elapsedMs' => $meta['elapsedMs'],
            'preset' => $preset,
            'targetPath' => $meta['targetPath'],
        ];

        $payload = [
            'timestamp' => gmdate('c'),
            'summary' => $summary,
            'violations' => $violations,
        ];

        if ($reportPath !== null && $reportPath !== '') {
            $dir = dirname((string) $reportPath);
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (@file_put_contents((string) $reportPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
                fwrite(STDERR, "Không thể lưu file báo cáo JSON: {$reportPath}\n");

                return 2;
            }
        }

        if ($format === 'json') {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
        } else {
            echo "\n# Kiểm tra kiến trúc VietLint (AI Pool Gateway): "
                .self::C_BOLD.count($errors).' lỗi'.self::C_RESET.', '
                .self::C_YELLOW.count($warnings).' cảnh báo'.self::C_RESET.', '
                .$meta['scannedFiles'].' tệp tin, '
                .$meta['elapsedMs'].'ms '
                .self::C_CYAN.'[Preset: '.$preset.']'.self::C_RESET."\n\n";

            if ($reportPath !== null && $reportPath !== '') {
                echo "Báo cáo JSON đã lưu tại: {$reportPath}\n\n";
            }

            if ($violations === []) {
                echo self::C_GREEN.'✅ ĐẠT CHUẨN KIẾN TRÚC & SSOT — Không có vi phạm nào ('.$meta['targetPath'].').'.self::C_RESET."\n\n";
            } else {
                $shown = array_slice($violations, 0, $max);
                foreach ($shown as $v) {
                    $isErr = ($v['severity'] ?? 'error') === 'error';
                    $badge = $isErr
                        ? self::C_RED.'[LỖI]'.self::C_RESET
                        : self::C_YELLOW.'[CẢNH BÁO]'.self::C_RESET;
                    $loc = ($v['file'] ?? '').':'.((int) ($v['line'] ?? 1));

                    echo "{$badge} ".self::C_CYAN.$v['ruleId'].self::C_RESET.' '.self::C_BOLD.$v['ruleCode'].self::C_RESET.' '.self::C_GRAY.$loc.self::C_RESET."\n";
                    echo '  Vấn đề  : '.$v['message']."\n";
                    if (! empty($v['snippet'])) {
                        echo '  Đoạn mã : '.self::C_DIM.$v['snippet'].self::C_RESET."\n";
                    }
                    echo '  Cách sửa: '.self::C_GREEN.$v['fix'].self::C_RESET."\n\n";
                }

                $hidden = count($violations) - count($shown);
                if ($hidden > 0) {
                    echo self::C_DIM."... còn {$hidden} vi phạm khác (dùng --max=all để xem toàn bộ).".self::C_RESET."\n\n";
                }
            }
        }

        if ($preset === 'strict') {
            return (count($errors) > 0 || count($warnings) > 0) ? 1 : 0;
        }

        return count($errors) > 0 ? 1 : 0;
    }
}
