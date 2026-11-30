<?php

namespace App\Console\Commands;

use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Cloudflare\PoolKey;
use Illuminate\Console\Command;

class CfListKeysCommand extends Command
{
    protected $signature = 'cf:list-keys';

    protected $description = 'List all Cloudflare keys in the pool (.env + DB) and their live health status';

    public function handle(CfKeyPoolService $pool): int
    {
        $keys = $pool->allKeys();

        if ($keys->isEmpty()) {
            $this->warn('No Cloudflare keys found. Add KEY1=ACCOUNT_ID|API_TOKEN to .env or run: php artisan cf:add-key');

            return self::SUCCESS;
        }

        $rows = $keys->map(function (PoolKey $key) use ($pool): array {
            $stats = $pool->statsOf($key);
            $usage = $pool->usageOf($key);

            return [
                'Source' => strtoupper($key->source),
                'Name' => $key->name,
                'Account ID' => $key->maskedAccountId(),
                'Token' => $key->maskedToken(),
                'Status' => strtoupper($pool->statusOf($key)),
                'Neurons (UTC)' => number_format($usage['neurons_used'], 1).' / '.number_format($usage['neurons_limit']).' ('.$usage['percent'].'%)',
                'OK / Fail' => "{$stats['success_count']} / {$stats['failure_count']}",
                'Last Used' => $stats['last_used_at'] ?? '-',
                'Last Error' => $stats['last_error_code'] ?? '-',
            ];
        })->all();

        $this->table(
            ['Source', 'Name', 'Account ID', 'Token', 'Status', 'Neurons (UTC)', 'OK / Fail', 'Last Used', 'Last Error'],
            $rows
        );

        return self::SUCCESS;
    }
}
