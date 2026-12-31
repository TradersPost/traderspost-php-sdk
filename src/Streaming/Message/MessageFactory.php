<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

use TradersPost\Streaming\Endpoint;

/** @internal */
final class MessageFactory
{
    /** @param array<string, mixed> $raw */
    public static function make(Endpoint $endpoint, array $raw): Message
    {
        return match (Fields::string($raw, 'type')) {
            'hello' => new Hello($endpoint, $raw),
            'subscribed' => new Subscribed($endpoint, $raw),
            'quote' => new Quote($endpoint, $raw),
            'bar' => BarEvent::read($endpoint, $raw) ?? new Unknown($endpoint, $raw),
            'order' => new OrderEvent($endpoint, $raw),
            'position' => new PositionEvent($endpoint, $raw),
            'snapshot' => new Snapshot($endpoint, $raw),
            'status' => new StatusEvent($endpoint, $raw),
            'access.changed' => new AccessChanged($endpoint, $raw),
            'goodbye' => new Goodbye($endpoint, $raw),
            'error' => new ErrorMessage($endpoint, $raw),
            default => AppEvent::matches($raw) ? new AppEvent($endpoint, $raw) : new Unknown($endpoint, $raw),
        };
    }
}
