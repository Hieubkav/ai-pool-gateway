<?php

namespace App\Services\Gateway;

use App\Models\CfRequestLog;

class GatewayLogger
{
    /**
     * Persist gateway log asynchronously after the HTTP response is flushed.
     *
     * @param  array<string, mixed>|null  $usage
     */
    public function record(
        GatewayContext $context,
        ?string $keyLabel,
        string $model,
        int $statusCode,
        ?array $usage,
        int $durationMs,
        ?string $errorMessage,
        ?string $responseText = null,
        ?string $reasoningText = null,
    ): void {
        $user = $context->user;
        $widgetClient = $context->widgetClient;
        $tokenName = $context->tokenName;
        $requestMessages = $context->requestMessages;

        $write = static function () use (
            $user,
            $widgetClient,
            $tokenName,
            $keyLabel,
            $model,
            $statusCode,
            $usage,
            $durationMs,
            $errorMessage,
            $requestMessages,
            $responseText,
            $reasoningText,
        ): void {
            CfRequestLog::recordGatewayCall(
                user: $user,
                widgetClient: $widgetClient,
                tokenName: $tokenName,
                cfKeyId: null,
                cfKeyLabel: $keyLabel,
                model: $model,
                statusCode: $statusCode,
                usage: $usage,
                durationMs: $durationMs,
                errorMessage: $errorMessage,
                requestMessages: $requestMessages,
                responseText: $responseText,
                reasoningText: $reasoningText,
            );
        };

        $this->defer($write);
    }

    /**
     * Run a side effect after the HTTP response is sent (or immediately in non-test CLI).
     */
    public function defer(callable $callback): void
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            $callback();

            return;
        }

        $executed = false;
        \Illuminate\Support\defer(static function () use ($callback, &$executed): void {
            if ($executed) {
                return;
            }
            $executed = true;
            $callback();
        }, always: true);
    }
}
