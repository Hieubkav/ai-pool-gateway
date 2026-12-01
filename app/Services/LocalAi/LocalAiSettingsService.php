<?php

namespace App\Services\LocalAi;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;

class LocalAiSettingsService
{
    public const ENGINE_PHP_RAG = 'php_rag';

    public const ENGINE_LLAMA_CPP = 'llama_cpp';

    /** @var list<string> */
    public const ENGINES = [
        self::ENGINE_PHP_RAG,
        self::ENGINE_LLAMA_CPP,
    ];

    private const CACHE_ENGINE_KEY = 'local_ai:engine';

    private const CACHE_KNOWLEDGE_KEY = 'local_ai:default_knowledge';

    private const CACHE_LLAMA_BIN_KEY = 'local_ai:llama_bin';

    private const CACHE_LLAMA_MODEL_KEY = 'local_ai:llama_model';

    public function activeEngine(): string
    {
        $cached = $this->cache()->get(self::CACHE_ENGINE_KEY);
        $raw = is_string($cached) && $cached !== ''
            ? $cached
            : (string) config('cloudflare.local_engine', self::ENGINE_PHP_RAG);

        return in_array($raw, self::ENGINES, true) ? $raw : self::ENGINE_PHP_RAG;
    }

    public function setEngine(string $engine): void
    {
        if (! in_array($engine, self::ENGINES, true)) {
            throw new \InvalidArgumentException("Unsupported local engine [{$engine}].");
        }

        $this->cache()->forever(self::CACHE_ENGINE_KEY, $engine);
    }

    public function defaultKnowledge(): string
    {
        $cached = $this->cache()->get(self::CACHE_KNOWLEDGE_KEY);
        if (is_string($cached)) {
            return trim($cached);
        }

        return trim((string) config('cloudflare.local_default_knowledge', ''));
    }

    public function setDefaultKnowledge(string $knowledge): void
    {
        $trimmed = trim($knowledge);
        if ($trimmed === '') {
            $this->cache()->forget(self::CACHE_KNOWLEDGE_KEY);

            return;
        }

        $this->cache()->forever(self::CACHE_KNOWLEDGE_KEY, mb_substr($trimmed, 0, 20000));
    }

    public function llamaBinaryPath(): string
    {
        $cached = $this->cache()->get(self::CACHE_LLAMA_BIN_KEY);
        if (is_string($cached) && trim($cached) !== '') {
            return trim($cached);
        }

        return trim((string) config('cloudflare.local_llama_bin', storage_path('app/local-ai/bin/llama-cli')));
    }

    public function llamaModelPath(): string
    {
        $cached = $this->cache()->get(self::CACHE_LLAMA_MODEL_KEY);
        if (is_string($cached) && trim($cached) !== '') {
            return trim($cached);
        }

        return trim((string) config('cloudflare.local_llama_model', storage_path('app/local-ai/models/model.gguf')));
    }

    public function setLlamaPaths(?string $binPath, ?string $modelPath): void
    {
        $bin = trim((string) $binPath);
        $model = trim((string) $modelPath);

        if ($bin === '') {
            $this->cache()->forget(self::CACHE_LLAMA_BIN_KEY);
        } else {
            $this->cache()->forever(self::CACHE_LLAMA_BIN_KEY, $bin);
        }

        if ($model === '') {
            $this->cache()->forget(self::CACHE_LLAMA_MODEL_KEY);
        } else {
            $this->cache()->forever(self::CACHE_LLAMA_MODEL_KEY, $model);
        }
    }

    public function isExplicitLocalModel(?string $requestedModel): bool
    {
        $normalized = strtolower(trim((string) $requestedModel));
        if ($normalized === '') {
            return false;
        }

        $aliases = array_map(
            static fn (mixed $item): string => strtolower(trim((string) $item)),
            (array) config('cloudflare.local_model_aliases', [])
        );

        $configuredId = strtolower(trim((string) config('cloudflare.local_model_id', 'vitrasau-local')));
        if ($configuredId !== '') {
            $aliases[] = $configuredId;
        }

        return in_array($normalized, array_filter($aliases), true);
    }

    /**
     * @return array{
     *     engine: string,
     *     proc_open_enabled: bool,
     *     binary_path: string,
     *     binary_exists: bool,
     *     binary_executable: bool,
     *     model_path: string,
     *     model_exists: bool,
     *     model_size_mb: float,
     *     llama_ready: bool
     * }
     */
    public function diagnostics(): array
    {
        $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
        $procOpenEnabled = function_exists('proc_open') && ! in_array('proc_open', $disabled, true);

        $bin = $this->llamaBinaryPath();
        $binExists = $bin !== '' && is_file($bin);
        $binExecutable = $binExists && (is_executable($bin) || DIRECTORY_SEPARATOR === '\\');

        $model = $this->llamaModelPath();
        $modelExists = $model !== '' && is_file($model);
        $modelBytes = $modelExists ? (int) (@filesize($model) ?: 0) : 0;

        return [
            'engine' => $this->activeEngine(),
            'proc_open_enabled' => $procOpenEnabled,
            'binary_path' => $bin,
            'binary_exists' => $binExists,
            'binary_executable' => $binExecutable,
            'model_path' => $model,
            'model_exists' => $modelExists,
            'model_size_mb' => round($modelBytes / 1_048_576, 1),
            'llama_ready' => $procOpenEnabled && $binExists && $binExecutable && $modelExists && $modelBytes > 0,
        ];
    }

    private function cache(): CacheRepository
    {
        $store = config('cloudflare.cache_store');

        return $store ? Cache::store($store) : Cache::store();
    }
}
