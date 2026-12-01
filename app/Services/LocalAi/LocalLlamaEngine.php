<?php

namespace App\Services\LocalAi;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

class LocalLlamaEngine
{
    public function __construct(
        private readonly LocalAiSettingsService $settings,
        private readonly SatekPromptParser $parser,
        private readonly LocalRagEngine $rag,
        private readonly VietnameseTextHelper $text,
    ) {}

    /**
     * Run local llama.cpp CLI binary with RAG pre-filtering to fit constrained shared-hosting CPUs.
     *
     * @param  array<int, mixed>  $messages
     * @return array{ok: bool, text: string, error: ?string, duration_ms: int}
     */
    public function generate(array $messages, string $defaultKnowledge = ''): array
    {
        $startedAt = hrtime(true);
        $diag = $this->settings->diagnostics();

        if (! $diag['llama_ready']) {
            return [
                'ok' => false,
                'text' => '',
                'error' => 'Local llama.cpp binary or model is not ready on this server.',
                'duration_ms' => $this->elapsedMs($startedAt),
            ];
        }

        $parsed = $this->parser->parse($messages, $defaultKnowledge);
        $query = trim($parsed['latest_user_message']);
        $ranked = $this->rag->rankMatches($query, $parsed);
        $systemPrompt = $this->buildSystemPrompt($parsed, $ranked);
        $userPrompt = $this->buildUserPrompt($query);

        $bin = $diag['binary_path'];
        $model = $diag['model_path'];
        $threads = max(1, min(8, (int) config('cloudflare.local_llama_threads', 2)));
        $ctx = max(256, min(4096, (int) config('cloudflare.local_llama_ctx', 1024)));
        $maxTokens = max(32, min(1024, (int) config('cloudflare.local_llama_max_tokens', 220)));
        $timeout = max(5, min(180, (int) config('cloudflare.local_llama_timeout', 60)));

        $safeTmp = storage_path('app/local-ai/tmp');
        File::ensureDirectoryExists($safeTmp);

        $realBin = realpath($bin) ?: $bin;
        $binDir = dirname($realBin);
        $existingLd = (string) getenv('LD_LIBRARY_PATH');
        $ldPath = $existingLd !== '' ? $binDir.PATH_SEPARATOR.$existingLd : $binDir;

        $env = [
            'TMPDIR' => $safeTmp,
            'LD_LIBRARY_PATH' => $ldPath,
            'OMP_NUM_THREADS' => (string) $threads,
            'LANG' => 'C.UTF-8',
            'LC_ALL' => 'C.UTF-8',
        ];

        $capShim = $this->findCap2CpuShim($bin, $binDir);
        if ($capShim !== null) {
            $existingPreload = (string) getenv('LD_PRELOAD');
            $env['LD_PRELOAD'] = $existingPreload !== '' ? $capShim.PATH_SEPARATOR.$existingPreload : $capShim;
        }

        $command = [
            $realBin,
            '-m', $model,
            '-sys', $systemPrompt,
            '-p', $userPrompt,
            '--temp', '0.2',
            '--repeat-penalty', '1.12',
            '-t', (string) $threads,
            '-tb', (string) $threads,
            '-c', (string) $ctx,
            '-n', (string) $maxTokens,
            '-st',
            '--no-warmup',
            '--no-display-prompt',
            '--no-show-timings',
            '--simple-io',
            '--log-disable',
        ];

        try {
            $process = new Process($command, $binDir, $env);
            $process->setTimeout((float) $timeout);
            $process->run();

            if (! $process->isSuccessful()) {
                $err = trim($process->getErrorOutput() ?: $process->getOutput());

                return [
                    'ok' => false,
                    'text' => '',
                    'error' => $err !== '' ? mb_substr($err, 0, 500) : 'llama-cli exited with code '.$process->getExitCode(),
                    'duration_ms' => $this->elapsedMs($startedAt),
                ];
            }

            $output = $this->cleanOutput($process->getOutput(), $userPrompt);
            if ($output === '') {
                return [
                    'ok' => false,
                    'text' => '',
                    'error' => 'llama-cli returned empty output.',
                    'duration_ms' => $this->elapsedMs($startedAt),
                ];
            }

            if (preg_match('/[\x{4E00}-\x{9FFF}]{2,}/u', $output)) {
                return [
                    'ok' => false,
                    'text' => '',
                    'error' => 'llama-cli output leaked non-Vietnamese CJK text.',
                    'duration_ms' => $this->elapsedMs($startedAt),
                ];
            }

            if ($this->isUnhelpfulRefusalOrGreeting($output, $query, $ranked)) {
                return [
                    'ok' => false,
                    'text' => '',
                    'error' => 'llama-cli returned generic greeting or refusal despite matched knowledge.',
                    'duration_ms' => $this->elapsedMs($startedAt),
                ];
            }

            return [
                'ok' => true,
                'text' => $output,
                'error' => null,
                'duration_ms' => $this->elapsedMs($startedAt),
            ];
        } catch (ProcessTimedOutException) {
            return [
                'ok' => false,
                'text' => '',
                'error' => "llama-cli timed out after {$timeout}s.",
                'duration_ms' => $this->elapsedMs($startedAt),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'text' => '',
                'error' => mb_substr($e->getMessage(), 0, 500),
                'duration_ms' => $this->elapsedMs($startedAt),
            ];
        }
    }

    /**
     * Pass the tenant's own role, rules, and compact RAG context into -sys so any industry system prompt works natively.
     *
     * @param  array<string, mixed>  $parsed
     * @param  array{qna: list<array{question: string, answer: string, score: float}>, chunks: list<array{source: string, title: string, content: string, score: float}>, top_score: float}  $ranked
     */
    private function buildSystemPrompt(array $parsed, array $ranked): string
    {
        $hasVietnamese = (bool) preg_match('/[àáạảãâấầậẩẫăắằặẳẵèéẹẻẽêếềệểễìíịỉĩòóọỏõôốồộổỗơớờợởỡùúụủũưứừựửữỳýỵỷỹđ]/ui', $parsed['system_prompt'].$parsed['latest_user_message']);
        $languageRule = $hasVietnamese
            ? "Trả lời ngắn gọn, tự nhiên bằng 100% tiếng Việt (xưng {$parsed['bot_pronoun']}, gọi khách là {$parsed['user_pronoun']})."
            : "Reply concisely in the user's language (role: {$parsed['role']}).";

        $lines = [
            "Vai trò: {$parsed['role']}.",
            "{$languageRule} Chỉ dựa vào Tài liệu bên dưới để trả lời trực tiếp câu hỏi của khách, không tự bịa số liệu ngoài tài liệu.",
        ];

        $customRules = trim((string) ($parsed['compact_instructions'] ?? ''));
        if ($customRules !== '') {
            $lines[] = 'Yêu cầu bổ sung: '.$customRules;
        }

        $contextParts = [];
        if (isset($ranked['qna'][0])) {
            $qa = $ranked['qna'][0];
            $contextParts[] = "- {$qa['question']}: {$qa['answer']}";
        }
        if (isset($ranked['chunks'][0])) {
            $topChunk = $ranked['chunks'][0];
            $header = in_array($topChunk['title'], ['System Prompt', 'Kho kiến thức', 'Kiến thức mặc định'], true)
                ? ''
                : ($topChunk['source'] !== '' && $topChunk['source'] !== $topChunk['title'] ? "{$topChunk['source']} - {$topChunk['title']}\n" : "{$topChunk['title']}\n");
            $snippet = $header.$topChunk['content'];

            $secondChunk = $ranked['chunks'][1] ?? null;
            if ($secondChunk !== null && $secondChunk['source'] === $topChunk['source']) {
                $snippet .= "\n\n{$secondChunk['title']}\n{$secondChunk['content']}";
            }

            $contextParts[] = $this->clipOnLineBoundary($snippet, 950);
        } elseif ($parsed['knowledge_chunks'] !== []) {
            $overviewParts = [];
            foreach (array_slice($parsed['knowledge_chunks'], 0, 3) as $chunk) {
                $overviewParts[] = $this->clipOnLineBoundary($chunk['title'].":\n".$chunk['content'], 280);
            }
            $contextParts[] = implode("\n\n", $overviewParts);
        }

        if ($contextParts !== []) {
            $lines[] = "Tài liệu tham khảo:\n".implode("\n", $contextParts);
        }

        return implode("\n\n", $lines);
    }

    /**
     * Detect canned greetings or false AI refusals when RAG already matched relevant pricing/service facts.
     *
     * @param  array{qna?: list<mixed>, chunks?: list<mixed>, top_score?: float}  $ranked
     */
    public function isUnhelpfulRefusalOrGreeting(string $output, string $query, array $ranked): bool
    {
        $topScore = (float) ($ranked['top_score'] ?? 0.0);
        if ($topScore < 0.85 || $this->text->tokenize($query, true) === []) {
            return false;
        }

        $lower = mb_strtolower($output, 'UTF-8');

        if (preg_match('/(?:không có khả năng (?:bán|cung cấp)|không thể hỗ trợ.{0,30}(?:bán|tư vấn)|tôi là (?:một )?trợ lý ai.{0,45}không (?:thể|có khả năng)|không thể tiếp tục dịch vụ|không có thông tin cụ thể|chưa có thông tin cụ thể|không thể cung cấp thông tin)/ui', $lower)) {
            return true;
        }

        return mb_strlen($output, 'UTF-8') <= 140
            && ! preg_match('/\d/u', $output)
            && preg_match('/(?:xin\s+chào|chào\s+bạn|có\s+thể\s+giúp\s+gì|hỗ\s+trợ\s+gì|tư\s+vấn\s+(?:về\s+)?sản\s+phẩm\s+nào)/ui', $lower) === 1;
    }

    private function buildUserPrompt(string $query): string
    {
        return $query !== '' ? mb_substr($query, 0, 260) : 'Xin chào';
    }

    private function clipOnLineBoundary(string $text, int $maxLength): string
    {
        $trimmed = trim($text);
        if (mb_strlen($trimmed, 'UTF-8') <= $maxLength) {
            return $trimmed;
        }

        $slice = mb_substr($trimmed, 0, $maxLength, 'UTF-8');
        $lastNewline = strrpos($slice, "\n");
        if ($lastNewline !== false && $lastNewline > (int) ($maxLength * 0.4)) {
            return trim(substr($slice, 0, $lastNewline));
        }

        return trim($slice);
    }

    private function findCap2CpuShim(string $configuredBin, string $realBinDir): ?string
    {
        $candidates = [
            dirname($configuredBin).DIRECTORY_SEPARATOR.'libcap2cpu.so',
            $realBinDir.DIRECTORY_SEPARATOR.'libcap2cpu.so',
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return realpath($path) ?: $path;
            }
        }

        return null;
    }

    /**
     * Strip llama-cli 1.1.0-dev interactive banner, echoed prompt (even if truncated mid-UTF8), timings, and footer.
     */
    public function cleanOutput(string $raw, string $userPrompt = ''): string
    {
        $clean = mb_scrub(str_replace(["\r\n", "\r"], "\n", $raw), 'UTF-8');

        $truncatedMarker = '... (truncated)';
        $truncPos = strrpos($clean, $truncatedMarker);
        if ($truncPos !== false) {
            $afterNewline = strpos($clean, "\n", $truncPos);
            $clean = $afterNewline !== false ? substr($clean, $afterNewline + 1) : '';
        }

        if ($userPrompt !== '') {
            $normPrompt = str_replace(["\r\n", "\r"], "\n", trim($userPrompt));
            $lines = explode("\n", $normPrompt);
            $lastLine = trim((string) end($lines));

            $pos = strrpos($clean, "\n> ".$normPrompt."\n");
            if ($pos !== false) {
                $clean = substr($clean, $pos + strlen("\n> ".$normPrompt."\n"));
            } elseif ($lastLine !== '') {
                $posLast = strrpos($clean, $lastLine."\n");
                if ($posLast !== false) {
                    $clean = substr($clean, $posLast + strlen($lastLine."\n"));
                }
            }
        }

        $clean = preg_replace('/^.*?available commands:.*?\/glob\b[^\n]*\n+/su', '', $clean) ?? $clean;
        $clean = preg_replace('/\n+\[\s*Prompt:\s*[\d.]+\s*t\/s.*$/su', '', $clean) ?? $clean;
        $clean = preg_replace('/\n+Exiting\.{0,3}\s*$/u', '', $clean) ?? $clean;
        $clean = preg_replace('/\n+>\s*$/u', '', $clean) ?? $clean;
        $clean = preg_replace('/^(?:Trả lời(?:\s+ngắn gọn)?|Trợ lý(?:\s+AI)?)\s*:\s*/ui', '', trim($clean)) ?? $clean;

        return trim($clean);
    }

    private function elapsedMs(int $startedAtNs): int
    {
        return (int) max(0, round((hrtime(true) - $startedAtNs) / 1_000_000));
    }
}
