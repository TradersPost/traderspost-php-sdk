<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

use DateTimeImmutable;

/**
 * An event of the stream: something changed, or the state after it. All have the same envelope, whatever their `type()`. An answer to a
 * command, a `hello` and a `goodbye` are not events.
 */
abstract class EventMessage extends Message
{
    /** @return list<string> the ids of the subscriptions the event is for; empty when it is about the whole connection (`access.changed`) */
    public function subscriptions(): array
    {
        return Fields::strings($this->raw, 'subscriptions');
    }

    /** Whose the event is, null when it is about the credential itself (`access.changed`). */
    public function context(): ?StreamContext
    {
        return StreamContext::read($this->raw);
    }

    /** `quotes`, `bars`, `orders`, `positions`, or the channel of an app event (`signals`, `trades` ...); null when it is about none. */
    public function channel(): ?string
    {
        return Fields::string($this->raw, 'channel');
    }

    /** What happened, null when the source does not name it (a quote, a bar, a position, a snapshot and a status have none). */
    public function event(): ?string
    {
        return Fields::string($this->raw, 'event');
    }

    /** When it happened, as the source says; null when it does not say. `ts()` is when the server sent the message. */
    public function occurredAt(): ?DateTimeImmutable
    {
        return Fields::time($this->raw, 'occurred_at');
    }

    /**
     * The `data` of the frame as it came: named objects, such as `['order' => [...], 'fill' => null]`.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return Fields::map($this->raw, 'data');
    }
}
