<?php

namespace App\Services\Gateway;

use App\Models\User;
use App\Models\WidgetClient;

class GatewayContext
{
    /** @var array<string, mixed> */
    public array $upstreamPayload;

    /** @var array<int, mixed>|null */
    public ?array $requestMessages;

    /** @var array<string, mixed> */
    public array $gatekeeperHints = [];

    /** @var array<string, mixed> */
    public array $ragMeta = [
        'compressed' => false,
        'mode' => 'none',
        'original_tokens' => 0,
        'compressed_tokens' => 0,
        'selected_chunks' => 0,
        'selected_qna' => 0,
        'pruned_files' => null,
    ];

    /** @var list<array<string, mixed>> Real F0->F8 step execution trace (populated only when $traceEnabled is true) */
    public array $traceSteps = [];

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $satekCtx
     */
    public function __construct(
        public array $payload,
        public string $resolvedModel,
        public array $satekCtx,
        public ?User $user = null,
        public ?string $tokenName = null,
        public ?WidgetClient $widgetClient = null,
        public ?string $sessionKey = null,
        public bool $traceEnabled = false,
    ) {
        $this->upstreamPayload = $payload;
        $this->requestMessages = is_array($payload['messages'] ?? null) ? $payload['messages'] : null;
    }

    /**
     * Record a real execution step into the F0->F8 pipeline trace when tracing is active (e.g. Admin Simulator).
     *
     * @param  array<string, mixed>  $details
     */
    public function addTrace(
        string $id,
        string $tier,
        string $title,
        string $status,
        int $durationMs,
        int $tokens = 0,
        float $neurons = 0.0,
        ?string $engine = null,
        ?string $summary = null,
        array $details = [],
    ): void {
        if (! $this->traceEnabled) {
            return;
        }

        $this->traceSteps[] = [
            'id' => $id,
            'tier' => $tier,
            'title' => $title,
            'status' => $status,
            'duration_ms' => max(0, $durationMs),
            'tokens' => max(0, $tokens),
            'neurons' => round(max(0.0, $neurons), 4),
            'engine' => $engine,
            'summary' => $summary,
            'details' => $details,
        ];
    }

    /**
     * Pad remaining unexecuted F0->F8 steps as `skipped` and compute real aggregate token/time/savings summary.
     * Single source of truth shared by both CfGatewayService (Simulator) and GatewayLogger (Request Logs).
     *
     * @return array<string, mixed>
     */
    public function finalizeTrace(?string $keyName = null): array
    {
        $catalog = [
            'F0' => ['Tầng 1', 'Input & Lazy Header FE (kb_hash)'],
            'F1' => ['Tầng 1', 'Chặn 0ms (Hack / Quá dài / Spam / Chỉ ảnh)'],
            'F2' => ['Tầng 1', 'Chào·SĐT & Exact/Alias Hash (trước 20B)'],
            'F3' => ['Tầng 1', 'Chuẩn hóa tiếng Việt chọn lọc (20B / Luna fast)'],
            'F4' => ['Tầng 2', '1-Call Batch Reranker (Q&A · Semantic Cache · File)'],
            'F5' => ['Tầng 2', 'Xây ngữ cảnh AI theo Scope (RAG + Q&A + Summary)'],
            'F6' => ['Tầng 3', 'Định tuyến & Gọi não AI theo Scope'],
            'F7' => ['Tầng 3', 'Hậu kiểm gộp (F7a Audit + F7b 4 Post-Processors)'],
            'F8' => ['Tầng 3', 'Chạy ngầm defer() sau HTTP 200 (0 Worker · 0 Cron)'],
        ];

        $byId = [];
        $exitStep = 'F8';
        foreach ($this->traceSteps as $step) {
            $byId[$step['id']] = $step;
            if (in_array($step['status'], ['blocked', 'hit'], true)) {
                $exitStep = $step['id'];
            }
        }

        $ordered = [];
        $totalTokens = 0;
        $totalNeurons = 0.0;
        $totalMs = 0;

        foreach ($catalog as $id => [$tier, $title]) {
            if (isset($byId[$id])) {
                $step = $byId[$id];
                $ordered[] = $step;
                $totalTokens += (int) ($step['tokens'] ?? 0);
                $totalNeurons += (float) ($step['neurons'] ?? 0.0);
                $totalMs += (int) ($step['duration_ms'] ?? 0);
            } elseif ($id === 'F8' && in_array($exitStep, ['F1', 'F2', 'F3', 'F4'], true)) {
                $ordered[] = [
                    'id' => 'F8',
                    'tier' => $tier,
                    'title' => $title,
                    'status' => 'deferred',
                    'duration_ms' => 0,
                    'tokens' => 0,
                    'neurons' => 0.0,
                    'engine' => 'Laravel defer()',
                    'summary' => "Ghi Log cho {$exitStep} · Lock 6h dọn DB ngầm (0 Worker · 0 Cron)",
                    'details' => ['cache_scheduled' => false],
                ];
            } else {
                $ordered[] = [
                    'id' => $id,
                    'tier' => $tier,
                    'title' => $title,
                    'status' => 'skipped',
                    'duration_ms' => 0,
                    'tokens' => 0,
                    'neurons' => 0.0,
                    'engine' => 'Bỏ qua',
                    'summary' => "Không cần chạy (đã kết thúc sớm ở {$exitStep} · 0 tok)",
                    'details' => [],
                ];
            }
        }

        $origSysTok = (int) ($this->ragMeta['original_tokens'] ?? 0);
        $compSysTok = (int) ($this->ragMeta['compressed_tokens'] ?? 0);
        $savedTokens = $origSysTok > $compSysTok ? ($origSysTok - $compSysTok) : 0;
        $savedPercent = $origSysTok > 0 && $savedTokens > 0
            ? (int) round(($savedTokens / $origSysTok) * 100)
            : ($totalTokens === 0 ? 100 : 0);

        return [
            'exit_step' => $exitStep,
            'key_name' => (string) ($keyName ?? 'none'),
            'total_tokens' => $totalTokens,
            'total_neurons' => round($totalNeurons, 4),
            'total_ms' => $totalMs,
            'saved_tokens' => $savedTokens,
            'saved_percent' => $savedPercent,
            'original_context_tokens' => $origSysTok,
            'compressed_context_tokens' => $compSysTok,
            'steps' => $ordered,
        ];
    }

    public function isSatek(): bool
    {
        return ! empty($this->satekCtx['is_satek']);
    }

    public static function elapsedMs(int $startedAtNs): int
    {
        return (int) max(0, round((hrtime(true) - $startedAtNs) / 1_000_000));
    }

    /**
     * @return array{error: array{message: string, type: string, param: null, code: string}}
     */
    public static function openAiError(string $message, string $type, string $code): array
    {
        return [
            'error' => [
                'message' => $message,
                'type' => $type,
                'param' => null,
                'code' => $code,
            ],
        ];
    }
}
