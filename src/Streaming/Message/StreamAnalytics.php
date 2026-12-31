<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

/** What an `analytics` event is about: the Analytics results of the TradersPost account `$id`. */
final class StreamAnalytics
{
    public function __construct(public readonly ?string $id)
    {
    }
}
