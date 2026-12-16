<?php

namespace App\Services\Gateway;

use App\Models\CfRequestLog;

class GatewayLogger
{
    public function __construct(
        private readonly ?GatewayMaintenanceService $maintenance = null,
    ) {}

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
        $maintenance = $this->maintenance;

        $write = static function () use (
            $context,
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
            $maintenance,
        ): void {
            $pipelineTrace = ($context->traceEnabled && $context->traceSteps !== [])
                ? $context->finalizeTrace($keyLabel)
                : null;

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
                pipelineTrace: $pipelineTrace,
            );

            try {
                ($maintenance ?? app(GatewayMaintenanceService::class))->maybeRun();
            } catch (\Throwable $e) {
                report($e);
            }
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
