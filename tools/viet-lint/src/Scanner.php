<?php

declare(strict_types=1);

namespace VietLint;

final class Scanner
{
    private const DEFAULT_IGNORED_DIRS = [
        'vendor',
        'node_modules',
        '.git',
        'storage',
        'bootstrap/cache',
        'public',
        'tools',
        'reports',
        'coverage',
        '.husky',
    ];

    /**
     * @param  array{changed?: bool, staged?: bool, ignore?: list<string>}  $options
     * @return list<string> Absolute paths to PHP files
     */
    public static function scan(string $rootDir, string $targetSubPath = '', array $options = []): array
    {
        $normalizedRoot = rtrim(str_replace('\\', '/', realpath($rootDir) ?: $rootDir), '/');
        $customIgnores = is_array($options['ignore'] ?? null) ? $options['ignore'] : [];

        $searchRoot = $targetSubPath !== ''
            ? str_replace('\\', '/', realpath($rootDir.DIRECTORY_SEPARATOR.$targetSubPath) ?: ($normalizedRoot.'/'.ltrim(str_replace('\\', '/', $targetSubPath), '/')))
            : $normalizedRoot;

        if ($targetSubPath !== '' && ! file_exists($searchRoot)) {
            throw new \RuntimeException("Đường dẫn chỉ định không tồn tại: {$targetSubPath}");
        }

        $changed = (bool) ($options['changed'] ?? false);
        $staged = (bool) ($options['staged'] ?? false);

        if ($changed || $staged) {
            if ($changed && $staged) {
                throw new \RuntimeException('Không thể dùng đồng thời cả --changed và --staged.');
            }

            $cmd = $staged
                ? 'git diff --name-only --cached --diff-filter=ACMR'
                : 'git diff --name-only HEAD --diff-filter=ACMR';

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = proc_open($cmd, $descriptors, $pipes, $normalizedRoot);
            if (! is_resource($proc)) {
                throw new \RuntimeException('Không thể chạy lệnh git để quét tệp thay đổi.');
            }
            fclose($pipes[0]);
            $stdout = (string) stream_get_contents($pipes[1]);
            $stderr = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($proc);
            if ($code !== 0) {
                throw new \RuntimeException('Lỗi git diff: '.trim($stderr));
            }

            $files = [];
            foreach (preg_split('/\r\n|\r|\n/', $stdout) ?: [] as $line) {
                $rel = ltrim(str_replace('\\', '/', trim($line)), '/');
                if ($rel === '' || ! str_ends_with(strtolower($rel), '.php')) {
                    continue;
                }
                if (self::shouldIgnore($rel, $customIgnores)) {
                    continue;
                }
                $abs = $normalizedRoot.'/'.$rel;
                if (! is_file($abs)) {
                    continue;
                }
                if ($targetSubPath !== '') {
                    $absNorm = str_replace('\\', '/', realpath($abs) ?: $abs);
                    if (is_file($searchRoot)) {
                        if ($absNorm !== $searchRoot) {
                            continue;
                        }
                    } elseif (! str_starts_with($absNorm, rtrim($searchRoot, '/').'/')) {
                        continue;
                    }
                }
                $files[] = $abs;
            }
            sort($files);

            return $files;
        }

        if (is_file($searchRoot)) {
            $rel = self::relativePath($normalizedRoot, $searchRoot);
            if (! str_ends_with(strtolower($searchRoot), '.php') || self::shouldIgnore($rel, $customIgnores)) {
                return [];
            }

            return [$searchRoot];
        }

        $results = [];
        self::walk($normalizedRoot, $searchRoot, $customIgnores, $results);
        sort($results);

        return $results;
    }

    public static function relativePath(string $rootDir, string $absPath): string
    {
        $root = rtrim(str_replace('\\', '/', realpath($rootDir) ?: $rootDir), '/');
        $abs = str_replace('\\', '/', realpath($absPath) ?: $absPath);

        if (str_starts_with(strtolower($abs), strtolower($root).'/' )) {
            return substr($abs, strlen($root) + 1);
        }

        return ltrim($abs, '/');
    }

    /**
     * @param  list<string>  $customIgnores
     * @param  list<string>  $results
     */
    private static function walk(string $rootDir, string $currentDir, array $customIgnores, array &$results): void
    {
        $entries = @scandir($currentDir);
        if (! is_array($entries)) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $full = $currentDir.'/'.$entry;
            $rel = self::relativePath($rootDir, $full);

            if (self::shouldIgnore($rel, $customIgnores)) {
                continue;
            }

            if (is_dir($full)) {
                self::walk($rootDir, $full, $customIgnores, $results);
            } elseif (is_file($full) && str_ends_with(strtolower($entry), '.php')) {
                $results[] = $full;
            }
        }
    }

    /**
     * @param  list<string>  $customIgnores
     */
    private static function shouldIgnore(string $relPath, array $customIgnores): bool
    {
        $rel = ltrim(str_replace('\\', '/', $relPath), '/');
        $segments = explode('/', $rel);

        foreach (self::DEFAULT_IGNORED_DIRS as $dir) {
            if ($rel === $dir || str_starts_with($rel, $dir.'/') || $segments[0] === $dir) {
                return true;
            }
        }

        foreach ($customIgnores as $ign) {
            $clean = trim(str_replace(['\\', '/**/', '/**', '**/', '*'], ['/', '/', '', '', ''], (string) $ign), '/');
            if ($clean === '') {
                continue;
            }
            if ($rel === $clean || str_starts_with($rel, $clean.'/') || str_contains($rel, '/'.$clean.'/')) {
                return true;
            }
        }

        return false;
    }
}
