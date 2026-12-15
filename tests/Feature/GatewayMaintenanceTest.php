<?php

namespace Tests\Feature;

use App\Models\AiChunkEmbedding;
use App\Models\AiFaqCache;
use App\Models\CfRequestLog;
use App\Services\Gateway\GatewayMaintenanceService;
use App\Services\Satek\CloudflareEmbeddingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GatewayMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_prunes_expired_faq_orphan_embeddings_old_logs_and_db_cache_without_cron(): void
    {
        config()->set('cache.default', 'database');
        config()->set('cloudflare.embedding_ttl_days', 30);
        config()->set('cloudflare.embedding_max_rows', 200);
        config()->set('cloudflare.request_log_ttl_days', 30);
        config()->set('cloudflare.request_log_max_rows', 200);

        // 1. FAQ cache: 1 expired row + 1 active row
        AiFaqCache::query()->create([
            'kb_hash' => str_repeat('a', 64),
            'language' => 'vi',
            'question_hash' => hash('sha256', 'gia nieng rang bao nhieu'),
            'question_raw' => 'Giá niềng răng bao nhiêu?',
            'question_normalized' => 'gia nieng rang bao nhieu',
            'question_tokens' => ['gia', 'nieng', 'rang', 'bao', 'nhieu'],
            'reply_clean' => 'Gói niềng răng từ 25.000.000đ.',
            'topic' => 'niềng răng',
            'expires_at' => now()->subDay(),
        ]);

        $freshFaq = AiFaqCache::query()->create([
            'kb_hash' => str_repeat('b', 64),
            'language' => 'vi',
            'question_hash' => hash('sha256', 'gia tay trang rang'),
            'question_raw' => 'Giá tẩy trắng răng bao nhiêu?',
            'question_normalized' => 'gia tay trang rang',
            'question_tokens' => ['gia', 'tay', 'trang', 'rang'],
            'reply_clean' => 'Dịch vụ tẩy trắng răng giá 2.500.000đ.',
            'topic' => 'tẩy trắng',
            'expires_at' => now()->addDays(5),
        ]);

        // 2. Embeddings: 1 orphan (>30d untouched) + 1 active chunk
        $vec = AiChunkEmbedding::encodeNormalizedVector([1.0, 0.0, 0.0, 0.0]);
        $orphanEmb = AiChunkEmbedding::query()->create([
            'chunk_hash' => hash('sha256', 'orphan-dental-old-price'),
            'model' => '@cf/baai/bge-m3',
            'dimensions' => 4,
            'vector_b64' => $vec,
            'last_used_at' => now()->subDays(45),
        ]);
        $activeEmb = AiChunkEmbedding::query()->create([
            'chunk_hash' => hash('sha256', 'active-dental-new-price'),
            'model' => '@cf/baai/bge-m3',
            'dimensions' => 4,
            'vector_b64' => $vec,
            'last_used_at' => now()->subDays(2),
        ]);

        // 3. Request logs: 1 expired (>30d) + 1 recent
        $oldLog = CfRequestLog::query()->create([
            'cf_key_label' => 'KEY1',
            'model' => 'openai/gpt-oss-20b',
            'status_code' => 200,
            'duration_ms' => 450,
        ]);
        DB::table('cf_request_logs')->where('id', $oldLog->id)->update([
            'created_at' => now()->subDays(40),
            'updated_at' => now()->subDays(40),
        ]);

        $freshLog = CfRequestLog::query()->create([
            'cf_key_label' => 'KEY2',
            'model' => 'openai/gpt-oss-120b',
            'status_code' => 200,
            'duration_ms' => 1120,
        ]);

        // 4. Laravel database cache table: 1 expired key + 1 live key
        DB::table('cache')->insert([
            [
                'key' => 'satek_cloud_rag:v13:expired_old_kb',
                'value' => serialize(['stale' => true]),
                'expiration' => time() - 3600,
            ],
            [
                'key' => 'satek_cloud_rag:v13:active_kb',
                'value' => serialize(['fresh' => true]),
                'expiration' => time() + 3600,
            ],
        ]);
        DB::table('cache_locks')->insert([
            [
                'key' => 'stale_lock',
                'owner' => 'old-worker',
                'expiration' => time() - 120,
            ],
        ]);

        /** @var GatewayMaintenanceService $maintenance */
        $maintenance = app(GatewayMaintenanceService::class);
        $summary = $maintenance->runNow();

        $this->assertSame(1, $summary['faq_cache']);
        $this->assertSame(1, $summary['embeddings']);
        $this->assertSame(1, $summary['request_logs']);
        $this->assertSame(2, $summary['db_cache']);

        $this->assertDatabaseHas('ai_faq_caches', ['id' => $freshFaq->id]);
        $this->assertDatabaseMissing('ai_chunk_embeddings', ['id' => $orphanEmb->id]);
        $this->assertDatabaseHas('ai_chunk_embeddings', ['id' => $activeEmb->id]);
        $this->assertDatabaseMissing('cf_request_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('cf_request_logs', ['id' => $freshLog->id]);
        $this->assertDatabaseMissing('cache', ['key' => 'satek_cloud_rag:v13:expired_old_kb']);
        $this->assertDatabaseHas('cache', ['key' => 'satek_cloud_rag:v13:active_kb']);
        $this->assertDatabaseMissing('cache_locks', ['key' => 'stale_lock']);
    }

    public function test_embedding_read_refreshes_stale_last_used_at_so_active_chunks_survive_pruning(): void
    {
        $chunk = [
            'source' => 'bang_gia_spa.md',
            'title' => 'Liệu trình chăm sóc da',
            'content' => 'Gói chăm sóc da chuyên sâu giá 650.000đ mỗi buổi.',
        ];
        $model = '@cf/baai/bge-m3';
        $formatted = "[bang gia spa - Liệu trình chăm sóc da]\nGói chăm sóc da chuyên sâu giá 650.000đ mỗi buổi.";
        $hash = hash('sha256', $model.'||'.$formatted);

        $staleAt = now()->subDays(29);
        $row = AiChunkEmbedding::query()->create([
            'chunk_hash' => $hash,
            'model' => $model,
            'dimensions' => 4,
            'vector_b64' => AiChunkEmbedding::encodeNormalizedVector([0.5, 0.5, 0.5, 0.5]),
            'last_used_at' => $staleAt,
        ]);

        /** @var CloudflareEmbeddingService $embeddings */
        $embeddings = app(CloudflareEmbeddingService::class);
        $vectors = $embeddings->embedChunksWithCache([$chunk]);

        $this->assertArrayHasKey(0, $vectors);
        $row->refresh();
        $this->assertNotNull($row->last_used_at);
        $this->assertTrue($row->last_used_at->gt(now()->subMinute()));
    }

    public function test_maybe_run_respects_cache_lock_and_artisan_prune_command_succeeds(): void
    {
        Cache::forget('gateway:lazy_maintenance_lock');
        config()->set('cloudflare.auto_maintenance_enabled', true);
        config()->set('cloudflare.maintenance_interval_seconds', 3600);

        /** @var GatewayMaintenanceService $maintenance */
        $maintenance = app(GatewayMaintenanceService::class);

        $this->assertTrue($maintenance->maybeRun());
        // Second call inside lock window must be a cheap no-op
        $this->assertFalse($maintenance->maybeRun());

        $this->artisan('gateway:prune')
            ->expectsOutputToContain('Pruned: faq_cache=0, embeddings=0, request_logs=0, db_cache=0')
            ->assertExitCode(0);
    }
}
