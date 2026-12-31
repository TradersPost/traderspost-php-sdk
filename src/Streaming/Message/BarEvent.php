<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

use TradersPost\Streaming\Endpoint;
use UnexpectedValueException;

/**
 * A candlestick bar, forming or closed. It is the whole bar: replace the one you hold with the same `getTime()`. A closed bar can be sent
 * again, corrected. Bars missed while disconnected are not sent again: read them with `bars()->list()` after a `Reconnected`.
 */
final class BarEvent extends ContextMessage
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
        $message->bar = Typed::bar($message->bar());

        return $message->bar === null ? null : $message;
    }

    /**
     * The bar as it came.
     *
     * @return array<string, mixed>
     */
    public function bar(): array
    {
        return Fields::map($this->data(), 'bar');
    }

    /** The bar as a `StreamBar`: the `Bar` model of the REST API with `$symbol`, `$timeframe`, `$session` and `$closed`. */
    public function toBar(): StreamBar
    {
        return $this->bar ??= Typed::bar($this->bar()) ?? throw new UnexpectedValueException('The frame holds no bar.');
    }
}
