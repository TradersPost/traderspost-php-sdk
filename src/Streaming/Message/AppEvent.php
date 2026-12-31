<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

/**
 * Something happened on your TradersPost account: a signal was received, a trade was submitted ... Every kind of app event is read as this
 * class, a kind added later included (its `type()`, `channel()` and `event()` are plain strings). Missed events are not replayed, and one can
 * now and then arrive twice: drop one you have handled by its `eventId()`.
 *
 * What it happened to is in `data()` as ids, under the name of its `type()`: read the object from REST when you need more. `signal()`,
 * `trade()` and `analytics()` read the kinds this version knows, and `$message->data()[$message->type()]` those of a kind added later.
 */
final class AppEvent extends ContextMessage
{
    /** The channel: `signals`, `trades` ... */
    public function channel(): string
    {
        return Fields::string($this->raw, 'channel') ?? '';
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

    /** The signal of a `signal` event, null for another kind. */
    public function signal(): ?StreamSignal
    {
        $signal = Fields::map($this->data(), 'signal');

        return $signal === [] ? null : new StreamSignal(Fields::string($signal, 'id'), Fields::string($signal, 'webhook_id'));
    }

    /** The trade of a `trade` event, null for another kind. */
    public function trade(): ?StreamTrade
    {
        $trade = Fields::map($this->data(), 'trade');

        return $trade === [] ? null : new StreamTrade(
            Fields::string($trade, 'id'),
            Fields::string($trade, 'subscription_id'),
            Fields::string($trade, 'strategy_id'),
            Fields::string($trade, 'status'),
        );
    }

    /** What an `analytics` event is about, null for another kind. */
    public function analytics(): ?StreamAnalytics
    {
        $analytics = Fields::map($this->data(), 'analytics');

        return $analytics === [] ? null : new StreamAnalytics(Fields::string($analytics, 'id'));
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
        foreach (['event_id', 'event', 'channel'] as $key) {
            if (Fields::string($raw, $key) === null) {
                return false;
            }
        }

        if (Fields::string(Fields::map($raw, 'context'), 'account_id') === null) {
            return false;
        }

        $data = $raw['data'] ?? null;

        // an empty object decodes to an empty array, which is a list too
        return is_array($data) && ($data === [] || !array_is_list($data));
    }
}
