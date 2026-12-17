<?php

declare(strict_types=1);

namespace VietLint;

use VietLint\Rules\ArchitectureRules;
use VietLint\Rules\DuplicateMethodDetector;
use VietLint\Rules\HygieneRules;
use VietLint\Rules\MultiTenantRules;
use VietLint\Rules\SsotRules;

final class Linter
{
    /**
     * @param  list<string>  $files
     * @param  array{
     *   preset?: string,
     *   group?: ?string,
     *   rule?: ?string,
     *   projectConfig?: ?array<string, mixed>,
     *   crossLayerRoot?: ?string
     * }  $options
     * @return list<array<string, mixed>>
     */
    public static function run(string $projectRoot, array $files, array $options = []): array
    {
        $preset = strtolower((string) ($options['preset'] ?? 'ci'));
        $groupFilter = isset($options['group']) && $options['group'] !== '' ? strtolower((string) $options['group']) : null;
        $ruleFilter = isset($options['rule']) && $options['rule'] !== '' ? strtolower((string) $options['rule']) : null;
        $catalogById = RuleCatalog::byId();

        $violations = [];
        $analyzed = [];
        $hasLabInBatch = false;
        $hasCoreInBatch = false;

        foreach ($files as $absPath) {
            if (! is_file($absPath)) {
                continue;
            }
            $relPath = Scanner::relativePath($projectRoot, $absPath);
            $content = @file_get_contents($absPath);
            if ($content === false) {
                continue;
            }

            $analysis = Tokenizer::analyze($content);

            if (self::isLabOrAdminFile($relPath)) {
                $hasLabInBatch = true;
                $analyzed[$relPath] = [
                    'absPath' => $absPath,
                    'analysis' => [
                        'valid' => $analysis['valid'],
                        'lines' => $analysis['lines'],
                        'methods' => $analysis['methods'],
                    ],
                ];
            } elseif (self::isCorePipelineFile($relPath)) {
                $hasCoreInBatch = true;
                $analyzed[$relPath] = [
                    'absPath' => $absPath,
                    'analysis' => [
                        'valid' => $analysis['valid'],
                        'lines' => $analysis['lines'],
                        'methods' => $analysis['methods'],
                    ],
                ];
            }

            $fileViolations = array_merge(
                HygieneRules::check($relPath, $absPath, $analysis),
                SsotRules::check($relPath, $absPath, $analysis),
                MultiTenantRules::check($relPath, $absPath, $analysis),
                ArchitectureRules::check($relPath, $absPath, $analysis),
            );

            foreach ($fileViolations as $v) {
                $violations[] = $v;
            }
        }

        // Cross-layer AST-normalized duplicate method detection (RULE-DUP-001)
        $shouldRunDup = ($groupFilter === null || $groupFilter === 'dup')
            && ($ruleFilter === null || $ruleFilter === 'rule-dup-001' || $ruleFilter === 'no-cross-layer-method-duplication');

        if ($shouldRunDup && ($hasLabInBatch || $hasCoreInBatch)) {
            $coreIndex = [];
            $labIndex = [];

            // Seed from already analyzed files
            foreach ($analyzed as $relPath => $entry) {
                if (self::isCorePipelineFile($relPath)) {
                    $coreIndex[$relPath] = $entry;
                } elseif (self::isLabOrAdminFile($relPath)) {
                    $labIndex[$relPath] = $entry;
                }
            }

            // If running on --staged/--path subset, load counterpart layer from disk so cross-layer duplicates are never missed
            $crossRoot = (string) ($options['crossLayerRoot'] ?? $projectRoot);
            if ($hasLabInBatch && $coreIndex === []) {
                foreach (['app/Services/Satek', 'app/Services/Gateway', 'app/Services/Nlp'] as $sub) {
                    $dir = $crossRoot.'/'.$sub;
                    if (is_dir($dir)) {
                        foreach (Scanner::scan($crossRoot, $sub) as $abs) {
                            $rel = Scanner::relativePath($crossRoot, $abs);
                            if (! isset($coreIndex[$rel])) {
                                $raw = @file_get_contents($abs);
                                if ($raw !== false) {
                                    $coreIndex[$rel] = ['absPath' => $abs, 'analysis' => Tokenizer::analyze($raw)];
                                }
                            }
                        }
                    }
                }
            }

            if ($hasCoreInBatch && $labIndex === []) {
                foreach (['app/Services/Simulator', 'app/Http/Controllers/Admin'] as $sub) {
                    $dir = $crossRoot.'/'.$sub;
                    if (is_dir($dir)) {
                        foreach (Scanner::scan($crossRoot, $sub) as $abs) {
                            $rel = Scanner::relativePath($crossRoot, $abs);
                            if (! isset($labIndex[$rel])) {
                                $raw = @file_get_contents($abs);
                                if ($raw !== false) {
                                    $labIndex[$rel] = ['absPath' => $abs, 'analysis' => Tokenizer::analyze($raw)];
                                }
                            }
                        }
                    }
                }
            }

            foreach (DuplicateMethodDetector::detectCrossLayerDuplicates($coreIndex, $labIndex) as $dupV) {
                $violations[] = $dupV;
            }
        }

        // Filter by preset, group, and specific rule
        $filtered = [];
        foreach ($violations as $v) {
            $meta = $catalogById[$v['ruleId']] ?? null;
            if ($meta !== null) {
                $presets = $meta['presets'] ?? ['ci', 'strict', 'migration'];
                if ($preset === 'ci' && ! in_array('ci', $presets, true)) {
                    continue;
                }
                if ($preset === 'ci' && ($v['severity'] ?? 'error') !== 'error') {
                    continue;
                }
            }

            if ($groupFilter !== null && strtolower((string) ($v['group'] ?? '')) !== $groupFilter) {
                continue;
            }

            if ($ruleFilter !== null) {
                $idMatch = strtolower((string) ($v['ruleId'] ?? '')) === $ruleFilter;
                $codeMatch = strtolower((string) ($v['ruleCode'] ?? '')) === $ruleFilter;
                if (! $idMatch && ! $codeMatch) {
                    continue;
                }
            }

            $filtered[] = $v;
        }

        // Apply approved exceptions from .vietlintrc.json (except in migration report mode)
        $exceptions = $options['projectConfig']['exceptions'] ?? null;
        if ($preset !== 'migration' && is_array($exceptions) && $exceptions !== []) {
            $filtered = array_values(array_filter($filtered, static function (array $v) use ($exceptions): bool {
                foreach ($exceptions as $exc) {
                    if (! is_array($exc)) {
                        continue;
                    }
                    $excRule = (string) ($exc['rule'] ?? '');
                    $ruleMatch = $excRule === '' || $excRule === $v['ruleId'] || $excRule === $v['ruleCode'];

                    $normFile = str_replace('\\', '/', (string) ($v['file'] ?? ''));
                    $excPath = str_replace('\\', '/', (string) ($exc['path'] ?? ($exc['file'] ?? '')));
                    $pathMatch = $excPath === '' || $normFile === $excPath || str_starts_with($normFile, rtrim($excPath, '/').'/');

                    if ($ruleMatch && $pathMatch) {
                        return false;
                    }
                }

                return true;
            }));
        }

        usort($filtered, static function (array $a, array $b): int {
            $sevA = ($a['severity'] ?? 'warn') === 'error' ? 0 : 1;
            $sevB = ($b['severity'] ?? 'warn') === 'error' ? 0 : 1;
            if ($sevA !== $sevB) {
                return $sevA <=> $sevB;
            }
            $fileCmp = strcmp((string) ($a['file'] ?? ''), (string) ($b['file'] ?? ''));
            if ($fileCmp !== 0) {
                return $fileCmp;
            }

            return ((int) ($a['line'] ?? 0)) <=> ((int) ($b['line'] ?? 0));
        });

        return $filtered;
    }

    private static function isCorePipelineFile(string $relPath): bool
    {
        return str_starts_with($relPath, 'app/Services/Satek/')
            || str_starts_with($relPath, 'app/Services/Gateway/')
            || str_starts_with($relPath, 'app/Services/Nlp/');
    }

    private static function isLabOrAdminFile(string $relPath): bool
    {
        return str_starts_with($relPath, 'app/Services/Simulator/')
            || str_starts_with($relPath, 'app/Http/Controllers/Admin/');
    }
}
