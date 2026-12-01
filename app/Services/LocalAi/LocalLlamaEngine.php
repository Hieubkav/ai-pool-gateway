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
        $prompt = $this->buildCompactPrompt($parsed, $ranked, $query);

        $bin = $diag['binary_path'];
        $model = $diag['model_path'];
        $threads = max(1, min(8, (int) config('cloudflare.local_llama_threads', 2)));
        $ctx = max(256, min(4096, (int) config('cloudflare.local_llama_ctx', 1024)));
        $maxTokens = max(32, min(1024, (int) config('cloudflare.local_llama_max_tokens', 220)));
        $timeout = max(5, min(120, (int) config('cloudflare.local_llama_timeout', 25)));

        $safeTmp = storage_path('app/local-ai/tmp');
        File::ensureDirectoryExists($safeTmp);

        $realBin = realpath($bin) ?: $bin;
        $binDir = dirname($realBin);
        $existingLd = (string) getenv('LD_LIBRARY_PATH');
        $ldPath = $existingLd !== '' ? $binDir.PATH_SEPARATOR.$existingLd : $binDir;

        $command = [
            $realBin,
            '-m', $model,
            '-p', $prompt,
            '-t', (string) $threads,
            '-c', (string) $ctx,
            '-n', (string) $maxTokens,
            '--single-turn',
            '--no-display-prompt',
            '--log-disable',
        ];

        try {
            $process = new Process($command, $binDir, [
                'TMPDIR' => $safeTmp,
                'LD_LIBRARY_PATH' => $ldPath,
            ]);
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

            $output = $this->cleanOutput($process->getOutput());
            if ($output === '') {
                return [
                    'ok' => false,
                    'text' => '',
                    'error' => 'llama-cli returned empty output.',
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
     * Compress Satek system instructions + top retrieved snippets so 2-vCPU prompt eval stays fast.
     *
     * @param  array<string, mixed>  $parsed
     * @param  array{qna: list<array{question: string, answer: string, score: float}>, chunks: list<array{source: string, title: string, content: string, score: float}>}  $ranked
     */
    private function buildCompactPrompt(array $parsed, array $ranked, string $query): string
    {
        $lines = [
            "Bạn là {$parsed['role']}. Xưng hô: {$parsed['dialogue_tone']}.",
            'Trả lời ngắn gọn, lịch sự bằng tiếng Việt (Markdown). Chỉ dùng dữ liệu dưới đây nếu có.',
        ];

        $contextParts = [];
        if (isset($ranked['qna'][0])) {
            $qa = $ranked['qna'][0];
            $contextParts[] = "Q&A: {$qa['question']} => {$qa['answer']}";
        }
        if (isset($ranked['chunks'][0])) {
            $chunk = $ranked['chunks'][0];
            $contextParts[] = "{$chunk['title']}: ".mb_substr($chunk['content'], 0, 750);
        }

        if ($contextParts !== []) {
            $lines[] = "Dữ liệu tham khảo:\n".implode("\n", $contextParts);
        }

        $lines[] = 'Khách hàng: '.($query !== '' ? $query : 'Xin chào');
        $lines[] = 'Trợ lý:';

        return implode("\n\n", $lines);
    }

    private function cleanOutput(string $raw): string
    {
        $clean = str_replace(["\r\n", "\r"], "\n", trim($raw));
        $clean = preg_replace('/\n+>\s*$/u', '', $clean) ?? $clean;

        return trim($clean);
    }

    private function elapsedMs(int $startedAtNs): int
    {
        return (int) max(0, round((hrtime(true) - $startedAtNs) / 1_000_000));
    }
}
