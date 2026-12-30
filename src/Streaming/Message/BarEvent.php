<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

use TradersPost\Streaming\Endpoint;
use UnexpectedValueException;

/**
 * A candlestick bar, forming or closed. It is the whole bar: replace the one you hold with the same `getTime()`. A closed bar can be sent
 * again, corrected. Bars missed while disconnected are not sent again: read them with `bars()->list()` after a `Reconnected`.
 */
final class BarEvent extends Message
{
    private ?StreamBar $bar = null;

    /**
     * @param array<string, mixed> $raw
     *
     * @return ?self null when the frame holds no bar this version reads
     *
     * @internal
     */
    public static function read(Endpoint $endpoint, array $raw): ?self
    {
        $message = new self($endpoint, $raw);
        $message->bar = Typed::bar($message->data());

        return $message->bar === null ? null : $message;
    }

    /** @return list<string> the ids of the subscriptions this frame is for */
    public function subscriptions(): array
    {
        return Fields::strings($this->raw, 'subscriptions');
    }

    /**
     * Where the bar came from: an account (`connection_account_id`, `mode`, `broker_slug`, `platform_broker_slug`) or a market data feed (`source`).
     *
     * @return array<string, mixed>
     */
    public function source(): array
    {
        return Fields::map($this->raw, 'source');
    }

    /**
     * The `data` of the frame as it came.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return Fields::map($this->raw, 'data');
    }

    /** The bar as a `StreamBar`: the `Bar` model of the REST API with `$symbol`, `$timeframe`, `$session` and `$closed`. */
    public function toBar(): StreamBar
    {
        return $this->bar ??= Typed::bar($this->data()) ?? throw new UnexpectedValueException('The frame holds no bar.');
    }
}
