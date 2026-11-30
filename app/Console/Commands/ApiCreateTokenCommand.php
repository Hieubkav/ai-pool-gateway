<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ApiCreateTokenCommand extends Command
{
    protected $signature = 'api:create-token
        {name=default : Token name (e.g. mobile-app, n8n, local-test)}
        {--email=api@local.test : User email owning the Sanctum token}';

    protected $description = 'Create a Sanctum Bearer token for calling POST /api/chat/completions';

    public function handle(): int
    {
        $tokenName = trim((string) $this->argument('name'));
        $email = trim((string) $this->option('email'));

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'API Client',
                'password' => Str::random(32),
            ]
        );

        $token = $user->createToken($tokenName);

        $this->info("Created Sanctum token [{$tokenName}] for {$user->email}:");
        $this->line('');
        $this->line($token->plainTextToken);
        $this->line('');
        $this->comment('Store this token safely; it will not be shown again.');

        return self::SUCCESS;
    }
}
