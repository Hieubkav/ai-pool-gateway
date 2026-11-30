<?php

namespace App\Services\Cloudflare;

use App\Models\CfKey;

readonly class PoolKey
{
    public function __construct(
        public string $id,
        public string $name,
        public string $accountId,
        public string $apiToken,
        public string $source,
        public ?CfKey $dbModel = null,
    ) {}

    public function fingerprint(): string
    {
        return hash('sha256', $this->accountId.'|'.$this->apiToken);
    }

    public function maskedAccountId(): string
    {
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
