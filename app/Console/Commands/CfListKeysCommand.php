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
            $quota = $usage['unit'] === 'requests'
                ? number_format($usage['used'], 0).'/'.number_format($usage['limit']).' req · '.number_format($usage['tokens_used']).'/'.number_format($usage['tokens_limit'])." tok ({$usage['percent']}%)"
                : number_format($usage['used'], 1).' / '.number_format($usage['limit'])." n ({$usage['percent']}%)";

            return [
                'Provider' => $key->providerLabel(),
                'Name' => $key->name,
                'Account ID' => $key->maskedAccountId(),
                'Token' => $key->maskedToken(),
                'Status' => strtoupper($pool->statusOf($key)),
                'Quota (UTC)' => $quota,
                'OK / Fail' => "{$stats['success_count']} / {$stats['failure_count']}",
                'Last Used' => $stats['last_used_at'] ?? '-',
                'Last Error' => $stats['last_error_code'] ?? '-',
            ];
        })->all();

        $this->table(
            ['Provider', 'Name', 'Account ID', 'Token', 'Status', 'Quota (UTC)', 'OK / Fail', 'Last Used', 'Last Error'],
            $rows
        );

        return self::SUCCESS;
    }
}
