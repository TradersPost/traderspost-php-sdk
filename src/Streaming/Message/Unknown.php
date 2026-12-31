<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

use DateTimeImmutable;

/**
 * A message whose type this version of the SDK does not know, or a `bar` without its data (and the answers `unsubscribed` and `modified`).
 * When it is an event, its envelope is read as that of every event; each member is null when the message has none. `$raw` has all of it.
 */
final class Unknown extends Message
{
    /** @return list<string>|null */
    public function subscriptions(): ?array
    {
        return is_array($this->raw['subscriptions'] ?? null) ? Fields::strings($this->raw, 'subscriptions') : null;
    }

    public function context(): ?StreamContext
    {
        return StreamContext::read($this->raw);
    }

    public function channel(): ?string
    {
        return Fields::string($this->raw, 'channel');
    }

    public function event(): ?string
    {
        return Fields::string($this->raw, 'event');
    }

    public function occurredAt(): ?DateTimeImmutable
    {
        return Fields::time($this->raw, 'occurred_at');
    }

    /** @return array<string, mixed>|null the `data` as it came */
    public function data(): ?array
    {
        return is_array($this->raw['data'] ?? null) ? Fields::map($this->raw, 'data') : null;
    }
}
