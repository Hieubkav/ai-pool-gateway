<?php

namespace App\Services\Cloudflare;

use App\Models\User;
use App\Models\WidgetClient;
use App\Services\Gateway\GatewayContext;
use App\Services\Gateway\Stages\AbuseBurstStage;
use App\Services\Gateway\Stages\FaqCacheStage;
use App\Services\Gateway\Stages\FastRouterStage;
use App\Services\Gateway\Stages\QueryNormalizationStage;
use App\Services\Gateway\Stages\SecurityAndMediaStage;
use App\Services\Gateway\Stages\UpstreamExecutionStage;
use App\Services\Satek\SatekChatGuardService;

class CfGatewayService
{
    private readonly QueryNormalizationStage $queryNormalizationStage;

    public function __construct(
        private readonly CloudflareAiClient $client,
        private readonly SatekChatGuardService $satekGuard,
        private readonly SecurityAndMediaStage $securityAndMediaStage,
        private readonly FaqCacheStage $faqCacheStage,
        private readonly AbuseBurstStage $abuseBurstStage,
        private readonly FastRouterStage $fastRouterStage,
        private readonly UpstreamExecutionStage $upstreamStage,
        ?QueryNormalizationStage $queryNormalizationStage = null,
    ) {
        $this->queryNormalizationStage = $queryNormalizationStage ?? app(QueryNormalizationStage::class);
    }

    /**
     * Execute a chat completion request through the ordered Gateway pipeline.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name?: string}
     */
    public function chatCompletions(
        array $payload,
        ?User $user = null,
        ?string $tokenName = null,
        ?WidgetClient $widgetClient = null,
    ): array {
        $context = new GatewayContext(
            payload: $payload,
            resolvedModel: $this->client->resolveModel($payload['model'] ?? null),
            satekCtx: $this->satekGuard->analyze($payload),
            user: $user,
            tokenName: $tokenName,
            widgetClient: $widgetClient,
        );

        $stages = [
            $this->securityAndMediaStage,
            $this->queryNormalizationStage,
            $this->faqCacheStage,
            $this->abuseBurstStage,
            $this->fastRouterStage,
        ];

        foreach ($stages as $stage) {
            $shortCircuit = $stage->handle($context);
            if ($shortCircuit !== null) {
                return $shortCircuit;
            }
        }

        return $this->upstreamStage->handle($context);
    }
}
