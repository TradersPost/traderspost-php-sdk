<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

/** The signal of a `signal` event: read it from REST by its id. */
final class StreamSignal
{
    public function __construct(public readonly ?string $id, public readonly ?string $webhookId)
    {
    }
}
