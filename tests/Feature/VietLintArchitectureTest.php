<?php

namespace Tests\Feature;

use Tests\TestCase;

require_once dirname(__DIR__, 2).'/tools/viet-lint/src/bootstrap.php';

class VietLintArchitectureTest extends TestCase
{
    private string $tempDir = '';

    protected function tearDown(): void
    {
        if ($this->tempDir !== '' && is_dir($this->tempDir)) {
            $this->deleteDirectory($this->tempDir);
        }

        parent::tearDown();
    }

    private function makeFixtureProject(array $files): string
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'vietlint_test_'.bin2hex(random_bytes(6));
        mkdir($root, 0777, true);
        $this->tempDir = $root;

        foreach ($files as $relPath => $content) {
            $full = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relPath);
            $dir = dirname($full);
            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            file_put_contents($full, $content);
        }

        return $root;
    }

    private function deleteDirectory(string $dir): void
    {
        $items = @scandir($dir);
        if (! is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.DIRECTORY_SEPARATOR.$item;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    public function test_real_repository_passes_vietlint_ci_and_strict_presets_with_zero_violations(): void
    {
        $root = base_path();
        $config = \VietLint\Cli::loadProjectConfig($root);
        $this->assertIsArray($config);

        $files = \VietLint\Scanner::scan($root, '', [
            'ignore' => $config['ignore'] ?? [],
        ]);
        $this->assertNotEmpty($files);

        $ciViolations = \VietLint\Linter::run($root, $files, [
            'preset' => 'ci',
            'projectConfig' => $config,
        ]);
        $this->assertSame([], $ciViolations, 'VietLint preset=ci phải đạt 0 lỗi trên repo thật: '.json_encode($ciViolations, JSON_UNESCAPED_UNICODE));

        $strictViolations = \VietLint\Linter::run($root, $files, [
            'preset' => 'strict',
            'projectConfig' => $config,
        ]);
        $this->assertSame([], $strictViolations, 'VietLint preset=strict phải đạt 0 lỗi/cảnh báo ngoài ngoại lệ: '.json_encode($strictViolations, JSON_UNESCAPED_UNICODE));
    }

    public function test_ssot_rules_catch_lab_duplication_missing_neurons_fail_open_drift_and_rogue_http(): void
    {
        $root = $this->makeFixtureProject([
            'app/Services/Simulator/PhpRagLabService.php' => <<<'PHP'
<?php
namespace App\Services\Simulator;

use Illuminate\Support\Facades\Http;

class PhpRagLabService {
    private const GENERIC_BOILERPLATE_TOKENS = ['dich', 'vu'];

    private function hasStrongQnaOverlap(string $q): bool {
        Http::get('https://api.cloudflare.com/client/v4/test');
        return true;
    }
}
PHP,
            'app/Services/Satek/SatekCloudRagService.php' => <<<'PHP'
<?php
namespace App\Services\Satek;

class SatekCloudRagService {
    public function compressPayload(array $p): array {
        return $p;
    }
}
PHP,
            'app/Services/Satek/SatekFastRouterService.php' => <<<'PHP'
<?php
namespace App\Services\Satek;

class SatekFastRouterService {
    public function evaluate(array $payload): array {
        $pass = ['has_kb_overlap' => false, 'has_business_cue' => false];
        if (! $this->reranker->isEnabled()) {
            return $pass;
        }
        $pass['has_kb_overlap'] = true;
        $pass['has_business_cue'] = true;
        return $pass;
    }
}
PHP,
            'app/Services/Gateway/RogueCacheService.php' => <<<'PHP'
<?php
namespace App\Services\Gateway;

class RogueCacheService {
    public function key(): string {
        return 'satek_cloud_rag:v18:abc';
    }
}
PHP,
        ]);

        $files = \VietLint\Scanner::scan($root);
        $violations = \VietLint\Linter::run($root, $files, ['preset' => 'ci', 'crossLayerRoot' => $root]);
        $ruleIds = array_values(array_unique(array_column($violations, 'ruleId')));

        $this->assertContains('RULE-SSOT-001', $ruleIds);
        $this->assertContains('RULE-SSOT-002', $ruleIds);
        $this->assertContains('RULE-SSOT-003', $ruleIds);
        $this->assertContains('RULE-SSOT-004', $ruleIds);
        $this->assertContains('RULE-SSOT-005', $ruleIds);
        $this->assertContains('RULE-SSOT-006', $ruleIds);
    }

    public function test_dup_001_catches_renamed_copy_pasted_method_between_core_and_simulator(): void
    {
        $root = $this->makeFixtureProject([
            'app/Services/Satek/CoreScoringService.php' => <<<'PHP'
<?php
namespace App\Services\Satek;

class CoreScoringService {
    public function computeSpecificOverlap(string $question, array $qna): bool {
        $tokens = array_values(array_filter(explode(' ', trim(strtolower($question))), fn ($t) => strlen($t) >= 2));
        $haystack = strtolower((string) ($qna['question'] ?? ''));
        $hits = 0;
        foreach ($tokens as $tok) {
            if (str_contains($haystack, $tok)) {
                $hits++;
            }
        }
        return $hits >= 2 && count($tokens) > 0;
    }
}
PHP,
            'app/Services/Simulator/LabCopyPasteService.php' => <<<'PHP'
<?php
namespace App\Services\Simulator;

class LabCopyPasteService {
    private function myRenamedOverlapCheck(string $queryText, array $item): bool {
        $words = array_values(array_filter(explode(' ', trim(strtolower($queryText))), fn ($w) => strlen($w) >= 2));
        $target = strtolower((string) ($item['question'] ?? ''));
        $matched = 0;
        foreach ($words as $word) {
            if (str_contains($target, $word)) {
                $matched++;
            }
        }
        return $matched >= 2 && count($words) > 0;
    }
}
PHP,
        ]);

        $files = \VietLint\Scanner::scan($root);
        $violations = \VietLint\Linter::run($root, $files, [
            'preset' => 'ci',
            'group' => 'dup',
            'crossLayerRoot' => $root,
        ]);

        $this->assertCount(1, $violations);
        $this->assertSame('RULE-DUP-001', $violations[0]['ruleId']);
        $this->assertStringContainsString('myRenamedOverlapCheck', (string) $violations[0]['message']);
        $this->assertStringContainsString('computeSpecificOverlap', (string) $violations[0]['message']);
    }

    public function test_multi_tenant_architecture_and_hygiene_rules_catch_violations_without_comment_false_positives(): void
    {
        $root = $this->makeFixtureProject([
            'app/Services/Satek/BadTenantService.php' => <<<'PHP'
<?php
namespace App\Services\Satek;

use App\Http\Controllers\Admin\DashboardController;

class BadTenantService {
    public function run(): string {
        // Comment mentioning 0988434937 or satek.vn MUST NOT trigger false positive
        $hotline = '0988434937';
        $pkg = 'Gói Web Tặng siêu ưu đãi';
        $key = 'sk-proj-abcdefghijklmnopqrstuvwxyz123456';
        $mode = env('APP_ENV');
        dd($hotline, $pkg, $key, $mode);
        return (string) view('admin.index');
    }
}
PHP,
            'app/Services/Satek/ReplyPostProcessors/BrokenProcessor.php' => <<<'PHP'
<?php
namespace App\Services\Satek\ReplyPostProcessors;

class BrokenProcessor {
    public function process(string $reply): string {
        return $reply;
    }
}
PHP,
            'app/Http/Controllers/Api/BypassController.php' => <<<'PHP'
<?php
namespace App\Http\Controllers\Api;

use App\Services\Satek\SatekCloudRagService;

class BypassController {
    public function handle(SatekCloudRagService $rag): void {}
}
PHP,
            'app/Services/Satek/CommentOnlyCleanService.php' => <<<'PHP'
<?php
namespace App\Services\Satek;

class CommentOnlyCleanService {
    public function clean(): string {
        // Example comment: hotline 0988434937 and domain satek.vn and Web Tặng
        return 'dynamic_tenant_value';
    }
}
PHP,
        ]);

        $files = \VietLint\Scanner::scan($root);
        $violations = \VietLint\Linter::run($root, $files, ['preset' => 'ci', 'crossLayerRoot' => $root]);
        $ruleIds = array_values(array_unique(array_column($violations, 'ruleId')));

        $this->assertContains('RULE-MT-001', $ruleIds);
        $this->assertContains('RULE-MT-002', $ruleIds);
        $this->assertContains('RULE-ARCH-003', $ruleIds);
        $this->assertContains('RULE-ARCH-004', $ruleIds);
        $this->assertContains('RULE-ARCH-005', $ruleIds);
        $this->assertContains('RULE-HYG-001', $ruleIds);
        $this->assertContains('RULE-HYG-002', $ruleIds);
        $this->assertContains('RULE-HYG-003', $ruleIds);

        // Zero false positives on comment-only file
        $commentOnlyViolations = array_filter($violations, static fn (array $v): bool => $v['file'] === 'app/Services/Satek/CommentOnlyCleanService.php');
        $this->assertSame([], array_values($commentOnlyViolations));
    }

    public function test_artisan_vietlint_commands_run_cleanly(): void
    {
        ob_start();
        $rulesExit = $this->withoutMockingConsoleOutput()->artisan('vietlint:rules', ['keyword' => 'ssot']);
        $rulesOut = (string) ob_get_clean();

        $this->assertSame(0, $rulesExit);
        $this->assertStringContainsString('RULE-SSOT-001', $rulesOut);
        $this->assertStringContainsString('RULE-SSOT-006', $rulesOut);

        ob_start();
        $checkExit = $this->withoutMockingConsoleOutput()->artisan('vietlint:check', ['--preset' => 'ci']);
        $checkOut = (string) ob_get_clean();

        $this->assertSame(0, $checkExit);
        $this->assertStringContainsString('0 lỗi', $checkOut);
    }
}
