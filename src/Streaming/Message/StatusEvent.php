<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

/**
 * The connection behind a channel is connecting, open, reconnecting or closed. `context()` says whose: a broker account, a market data feed
 * (`$source`) or your TradersPost account (`$accountId`). A failing broker never closes your socket. For your TradersPost account it is the
 * state of the app events (`channel()` is `signals`, `trades` ...): the events that happen while it is not open are not sent later, so read
 * what you need from REST.
 */
final class StatusEvent extends ContextMessage
{
    /** As the server sent it, so a state added later is still readable. */
    public function state(): ?string
    {
        return Fields::string($this->status(), 'state');
    }

    public function knownState(): ?StreamState
    {
        $state = $this->state();

        return $state === null ? null : StreamState::tryFrom($state);
    }

    /** Why it is not open (`auth_failed`, `upstream` ...), null while it is and when no reason is known. */
    public function reason(): ?string
    {
        return Fields::string($this->status(), 'reason');
    }

    /** When it entered this state, the same time as `occurredAt()`. */
    public function since(): ?string
    {
        return Fields::string($this->status(), 'since');
    }

    /** @return array<string, mixed> */
    private function status(): array
    {
        return Fields::map($this->data(), 'status');
    }
}
