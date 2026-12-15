<?php

namespace App\Services\Satek\ReplyPostProcessors;

interface ReplyPostProcessorInterface
{
    /**
     * Deterministically refine an assistant reply string without mutating upstream context.
     *
     * @param  array<string, mixed>  $ctx
     */
    public function process(string $reply, array $ctx): string;
}
