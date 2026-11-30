<?php

namespace App\Console\Commands;

use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Cloudflare\PoolKey;
use Illuminate\Console\Command;

class CfResetPoolCommand extends Command
{
    protected $signature = 'cf:reset-pool {name? : Optional key name to reset; omit to reset all keys}';

    protected $description = 'Clear cooldown, exhaustion, and disabled status for Cloudflare pool keys';

    public function handle(CfKeyPoolService $pool): int
    {
        $name = $this->argument('name');

        if ($name) {
            /** @var PoolKey|null $key */
            $key = $pool->allKeys()->firstWhere('name', $name);
            if (! $key) {
                $this->error("Cloudflare key [{$name}] not found.");

                return self::FAILURE;
            }

            $pool->resetPoolKey($key);
            $this->info("Reset pool key [{$key->name}].");

            return self::SUCCESS;
        }

        $count = $pool->resetAll();
        $this->info("Reset {$count} Cloudflare pool key(s).");

        return self::SUCCESS;
    }
}
