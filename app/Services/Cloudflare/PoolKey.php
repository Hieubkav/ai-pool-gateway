<?php

namespace App\Services\Cloudflare;

readonly class PoolKey
{
    public function __construct(
        public string $id,
        public string $name,
        public string $accountId,
        public string $apiToken,
        public string $source = 'env',
        public string $provider = 'cloudflare',
    ) {}

    public function isGroq(): bool
    {
        return $this->provider === 'groq';
    }

    public function isLuna(): bool
    {
        return $this->provider === 'luna';
    }

    public function isCloudflare(): bool
    {
        return $this->provider === 'cloudflare';
    }

    public function providerLabel(): string
    {
        return match ($this->provider) {
            'luna' => 'LUNA',
            'groq' => 'GROQ',
            default => 'CLOUDFLARE',
        };
    }

    public function fingerprint(): string
    {
        return hash('sha256', $this->provider.'|'.$this->accountId.'|'.$this->apiToken);
    }

    public function maskedAccountId(): string
    {
        if ($this->isLuna()) {
            return 'openai-luna';
        }

        if ($this->isGroq()) {
            return 'groq-api';
        }

        return self::mask($this->accountId);
    }

    public function maskedToken(): string
    {
        return self::mask($this->apiToken);
    }

    private static function mask(string $value): string
    {
        if (strlen($value) <= 8) {
            return str_repeat('*', strlen($value));
        }

        return substr($value, 0, 4).'...'.substr($value, -4);
    }
}
