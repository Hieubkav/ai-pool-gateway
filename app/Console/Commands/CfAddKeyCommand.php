<?php

namespace App\Console\Commands;

use App\Models\CfKey;
use App\Services\Cloudflare\CfKeyPoolService;
use Illuminate\Console\Command;

class CfAddKeyCommand extends Command
{
    protected $signature = 'cf:add-key
        {name? : Unique label for this Cloudflare account key (e.g. acc-1)}
        {account_id? : Cloudflare 32-character Account ID}
        {api_token? : Cloudflare Workers AI API Token}';

    protected $description = 'Add or update a Cloudflare Workers AI Account ID + API Token pair in the MySQL pool';

    public function handle(CfKeyPoolService $pool): int
    {
        $name = $this->argument('name') ?: $this->ask('Key label (e.g. acc-1)');
        $accountId = trim((string) ($this->argument('account_id') ?: $this->ask('Cloudflare Account ID')));
        $apiToken = trim((string) ($this->argument('api_token') ?: $this->secret('Cloudflare Workers AI API Token')));

        if ($name === '' || $accountId === '' || $apiToken === '') {
            $this->error('name, account_id, and api_token are all required.');

            return self::FAILURE;
        }

        $key = CfKey::updateOrCreate(
            ['name' => $name],
            [
                'account_id' => $accountId,
                'api_token' => $apiToken,
                'is_active' => true,
            ]
        );

        $pool->resetKey($key);

        $this->info("Saved Cloudflare pool key [{$key->name}] (Account: {$key->account_id}, Token: {$key->maskedToken()}).");

        return self::SUCCESS;
    }
}
