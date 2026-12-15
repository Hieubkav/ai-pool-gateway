<?php

namespace App\Services\Gateway;

use App\Models\AiChunkEmbedding;
use App\Models\CfRequestLog;
use App\Services\Satek\SatekFaqCacheService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Zero-cron Lazy Database Maintenance Service.
 *
 * Runs opportunistically inside deferred post-response callbacks behind a cache lock
 * (default: once every 6 hours) so shared hosting without cron jobs never suffers
 * unbounded growth in FAQ cache, vector embeddings, request logs, or DB cache rows.
 */
class GatewayMaintenanceService
{
    private const LOCK_KEY = 'gateway:lazy_maintenance_lock';

    private const MAX_DELETE_PER_RUN = 2000;

    public function __construct(
        private readonly ?SatekFaqCacheService $faqCache = null,
    ) {}

    /**
     * Trigger maintenance at most once per configured interval without blocking HTTP responses.
     */
    public function maybeRun(): bool
    {
        if (! config('cloudflare.auto_maintenance_enabled', true)) {
            return false;
        }

        $interval = max(300, (int) config('cloudflare.maintenance_interval_seconds', 21600));

        try {
            if (! Cache::add(self::LOCK_KEY, 1, $interval)) {
                return false;
            }
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        $this->runNow();

        return true;
    }

    /**
     * Execute one bounded maintenance sweep across all high-growth tables.
     *
     * @return array{faq_cache: int, embeddings: int, request_logs: int, db_cache: int}
     */
    public function runNow(): array
    {
        $summary = [
            'faq_cache' => 0,
            'embeddings' => 0,
            'request_logs' => 0,
            'db_cache' => 0,
        ];

        try {
            $faq = $this->faqCache ?? app(SatekFaqCacheService::class);
            $summary['faq_cache'] = $faq->pruneNow();
        } catch (Throwable $e) {
            report($e);
        }

        try {
            $summary['embeddings'] = $this->pruneEmbeddings();
        } catch (Throwable $e) {
            report($e);
        }

        try {
            $summary['request_logs'] = $this->pruneRequestLogs();
        } catch (Throwable $e) {
            report($e);
        }

        try {
            $summary['db_cache'] = $this->pruneDatabaseCacheTables();
        } catch (Throwable $e) {
            report($e);
        }

        return $summary;
    }

    /**
     * Prune orphan chunk embeddings untouched past TTL and enforce an LRU row cap.
     */
    public function pruneEmbeddings(): int
    {
        $deleted = 0;
        $ttlDays = max(1, (int) config('cloudflare.embedding_ttl_days', 30));
        $cutoff = now()->subDays($ttlDays);

        $staleIds = AiChunkEmbedding::query()
            ->where(function ($q) use ($cutoff): void {
                $q->where('last_used_at', '<=', $cutoff)
                    ->orWhere(function ($inner) use ($cutoff): void {
                        $inner->whereNull('last_used_at')
                            ->where('updated_at', '<=', $cutoff);
                    });
            })
            ->orderBy('id')
            ->limit(self::MAX_DELETE_PER_RUN)
            ->pluck('id');

        if ($staleIds->isNotEmpty()) {
            $deleted += (int) AiChunkEmbedding::query()->whereIn('id', $staleIds)->delete();
        }

        $maxRows = max(200, (int) config('cloudflare.embedding_max_rows', 10000));
        $total = AiChunkEmbedding::query()->count();

        if ($total > $maxRows) {
            $overflow = min($total - $maxRows, self::MAX_DELETE_PER_RUN);
            $lruIds = AiChunkEmbedding::query()
                ->orderByRaw('COALESCE(last_used_at, created_at) ASC')
                ->orderBy('id')
                ->limit($overflow)
                ->pluck('id');

            if ($lruIds->isNotEmpty()) {
                $deleted += (int) AiChunkEmbedding::query()->whereIn('id', $lruIds)->delete();
            }
        }

        return $deleted;
    }

    /**
     * Prune old gateway request logs past retention window and enforce a max row cap.
     */
    public function pruneRequestLogs(): int
    {
        $deleted = 0;
        $ttlDays = max(1, (int) config('cloudflare.request_log_ttl_days', 30));
        $cutoff = now()->subDays($ttlDays);

        $expiredIds = CfRequestLog::query()
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->limit(self::MAX_DELETE_PER_RUN)
            ->pluck('id');

        if ($expiredIds->isNotEmpty()) {
            $deleted += (int) CfRequestLog::query()->whereIn('id', $expiredIds)->delete();
        }

        $maxRows = max(200, (int) config('cloudflare.request_log_max_rows', 15000));
        $total = CfRequestLog::query()->count();

        if ($total > $maxRows) {
            $overflow = min($total - $maxRows, self::MAX_DELETE_PER_RUN);
            $oldestIds = CfRequestLog::query()
                ->orderBy('id')
                ->limit($overflow)
                ->pluck('id');

            if ($oldestIds->isNotEmpty()) {
                $deleted += (int) CfRequestLog::query()->whereIn('id', $oldestIds)->delete();
            }
        }

        return $deleted;
    }

    /**
     * Clean expired rows from Laravel's database cache tables when using the `database` cache store.
     */
    public function pruneDatabaseCacheTables(): int
    {
        $defaultStore = (string) config('cache.default', 'database');
        $poolStore = (string) (config('cloudflare.cache_store') ?: $defaultStore);

        if ($defaultStore !== 'database' && $poolStore !== 'database') {
            return 0;
        }

        $connection = config('cache.stores.database.connection');
        $table = (string) (config('cache.stores.database.table') ?: 'cache');
        $lockTable = (string) (config('cache.stores.database.lock_table') ?: 'cache_locks');
        $nowUnix = time();
        $deleted = 0;

        $db = $connection ? DB::connection($connection) : DB::connection();
        $schema = $connection ? Schema::connection($connection) : Schema::getFacadeRoot();

        if ($schema->hasTable($table)) {
            $expiredKeys = $db->table($table)
                ->where('expiration', '<=', $nowUnix)
                ->limit(self::MAX_DELETE_PER_RUN)
                ->pluck('key');

            if ($expiredKeys->isNotEmpty()) {
                $deleted += (int) $db->table($table)->whereIn('key', $expiredKeys)->delete();
            }
        }

        if ($schema->hasTable($lockTable)) {
            $expiredLocks = $db->table($lockTable)
                ->where('expiration', '<=', $nowUnix)
                ->limit(self::MAX_DELETE_PER_RUN)
                ->pluck('key');

            if ($expiredLocks->isNotEmpty()) {
                $deleted += (int) $db->table($lockTable)->whereIn('key', $expiredLocks)->delete();
            }
        }

        return $deleted;
    }
}
