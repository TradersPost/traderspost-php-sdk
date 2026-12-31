<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

/**
 * Whose an event is. One of three, the members of the others being null: a broker account (`$connectionAccountId`, `$mode`, `$brokerSlug`,
 * `$platformBrokerSlug`), a market data feed (`$source`) or your TradersPost account (`$accountId`). A member this version does not know is
 * in `$message->raw['context']`.
 */
final class StreamContext
{
    /**
     * @param ?string $mode               `paper` or `live`
     * @param ?string $brokerSlug         the broker you see, such as `topstep`
     * @param ?string $platformBrokerSlug the platform that carries its streams, such as `projectx`; the same as `$brokerSlug` when there is no other
     * @param ?string $source             the id of the feed, as in `Hello::sources()`, such as `massive`
     */
    public function __construct(
        public readonly ?string $connectionAccountId = null,
        public readonly ?string $mode = null,
        public readonly ?string $brokerSlug = null,
        public readonly ?string $platformBrokerSlug = null,
        public readonly ?string $source = null,
        public readonly ?string $accountId = null,
    ) {
    }

    /**
     * @param array<string, mixed> $raw a frame
     *
     * @return ?self null when its `context` is null or missing
     *
     * @internal
     */
    public static function read(array $raw): ?self
    {
        if (!is_array($raw['context'] ?? null)) {
            return null;
        }

        $context = Fields::map($raw, 'context');

        return new self(
            Fields::string($context, 'connection_account_id'),
            Fields::string($context, 'mode'),
            Fields::string($context, 'broker_slug'),
            Fields::string($context, 'platform_broker_slug'),
            Fields::string($context, 'source'),
            Fields::string($context, 'account_id'),
        );
    }
}
