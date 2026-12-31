<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

/** The trade of a `trade` event: read it from REST by its id. */
final class StreamTrade
{
    /** @param ?string $status as the server sent it (`submitted`, `failed` ...) */
    public function __construct(
        public readonly ?string $id,
        public readonly ?string $subscriptionId,
        public readonly ?string $strategyId,
        public readonly ?string $status,
    ) {
    }
}
