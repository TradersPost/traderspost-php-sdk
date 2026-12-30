<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

/**
 * Something happened on your TradersPost account: a signal was received, a trade was submitted ... Every kind of app event is read as this
 * class, a kind added later included (its `type()`, `stream()` and `event()` are plain strings). Missed events are not replayed, and one can
 * now and then arrive twice: drop one you have handled by its `eventId()`.
 */
final class AppEvent extends Message
{
    /** The channel: `signals`, `trades` ... */
    public function stream(): string
    {
        return Fields::string($this->raw, 'stream') ?? '';
    }

    /** What happened: `created`, `submitted`, `failed`, `rejected`, `ignored`, `replaced` ... (a new value reads as it is). */
    public function event(): string
    {
        return Fields::string($this->raw, 'event') ?? '';
    }

    /** The id of the event, the same each time it arrives. */
    public function eventId(): string
    {
        return Fields::string($this->raw, 'event_id') ?? '';
    }

    /** The TradersPost account it belongs to. */
    public function accountId(): string
    {
        return Fields::string($this->raw, 'account_id') ?? '';
    }

    /** When it happened (UTC, ISO 8601). */
    public function occurredAt(): string
    {
        return Fields::string($this->raw, 'occurred_at') ?? '';
    }

    /**
     * What it happened to, as ids (`id`, and by kind `webhook_id`, `subscription_id`, `strategy_id`, `status`): read the object from REST
     * when you need more.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return Fields::map($this->raw, 'data');
    }

    /** @return list<string> */
    public function subscriptions(): array
    {
        return Fields::strings($this->raw, 'subscriptions');
    }

    /**
     * Whether a frame of a type no other class reads has the shape of an app event.
     *
     * @internal
     *
     * @param array<string, mixed> $raw
     */
    public static function matches(array $raw): bool
    {
        foreach (['event_id', 'stream', 'event', 'account_id', 'occurred_at'] as $key) {
            if (Fields::string($raw, $key) === null) {
                return false;
            }
        }

        $data = $raw['data'] ?? null;

        // an empty object decodes to an empty array, which is a list too
        return is_array($data) && ($data === [] || !array_is_list($data));
    }
}
