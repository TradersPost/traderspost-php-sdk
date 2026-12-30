<?php

declare(strict_types=1);

namespace TradersPost\Streaming;

use TradersPost\Exception\InvalidArgumentException;
use TradersPost\Model\BarSessionChoice;
use TradersPost\Model\BarTimeframe;

/**
 * What to receive. Quotes and bars are on the market endpoint, orders and positions on the trading endpoint, app events on the events endpoint; a
 * stream opens the endpoints of the subscriptions you give it and sends them again after every reconnect.
 */
final class Subscription
{
    /** @param array<string, mixed> $command */
    private function __construct(public readonly Endpoint $endpoint, private readonly array $command)
    {
        // refused here: a command is written later, perhaps after others have waited their turn
        if (json_encode($command) === false) {
            throw new InvalidArgumentException('The subscription cannot be sent: ' . json_last_error_msg() . ' (every name in it must be UTF-8).');
        }
    }

    /**
     * @param list<string>                                      $symbols       as the REST routes spell them (`AAPL`, `BTC-USD`, `ESZ2026`)
     * @param ?int                                              $minIntervalMs at most one quote per symbol in that many milliseconds (0 to 60000)
     * @param 'all'|list<string|array<string, string>>|null     $accounts      `all`, connection account ids, or `['connection_account_id' => ..., 'mode' => 'paper']`; left out (null) it is `all`, unless you give `$sources`, when no account is read. A list is sent as it is but for ids, which are lower-cased, an empty one too, which the gateway refuses
     * @param list<string>|null                                 $sources       TradersPost's own market data feeds, as `hello.sources` lists them (`massive`, `traderspost`); they are named feeds, not accounts
     *                                                                         (a TradersPost Paper account streams quotes without naming one). Name `accounts: 'all'` as well to read your accounts' quotes too.
     */
    public static function quotes(array $symbols, ?int $minIntervalMs = null, string|array|null $accounts = null, ?array $sources = null): self
    {
        return self::market('quotes', $symbols, $accounts, $minIntervalMs === null ? [] : ['min_interval_ms' => $minIntervalMs], $sources);
    }

    /**
     * Candlestick bars, forming and closed. Subscribe once for each timeframe.
     *
     * @param list<string>                                  $symbols  as for `quotes()`
     * @param ?BarSessionChoice                             $session  the hours the bars of a stock cover: regular (the default) or extended; other markets have one session
     * @param 'all'|list<string|array<string, string>>|null $accounts as for `quotes()`
     * @param list<string>|null                             $sources  as for `quotes()`
     */
    public static function bars(array $symbols, BarTimeframe $timeframe, ?BarSessionChoice $session = null, string|array|null $accounts = null, ?array $sources = null): self
    {
        if ($timeframe === BarTimeframe::UNRECOGNIZED || $session === BarSessionChoice::UNRECOGNIZED) {
            throw new InvalidArgumentException('UNRECOGNIZED stands for a value the server sent: name a timeframe and a session.');
        }

        $bars = ['timeframe' => $timeframe->value] + ($session === null ? [] : ['session' => $session->value]);

        return self::market('bars', $symbols, $accounts, $bars, $sources);
    }

    /**
     * @param 'all'|list<string|array<string, string>> $accounts
     * @param list<string>|null                        $assetClasses narrow to some asset classes
     * @param list<string>|null                        $events       narrow the orders to some order events (`filled`, `canceled` ...)
     */
    public static function orders(string|array $accounts = 'all', ?array $assetClasses = null, ?array $events = null): self
    {
        return self::trading(['orders'], $accounts, $assetClasses, $events);
    }

    /**
     * @param 'all'|list<string|array<string, string>> $accounts
     * @param list<string>|null                        $assetClasses
     */
    public static function positions(string|array $accounts = 'all', ?array $assetClasses = null): self
    {
        return self::trading(['positions'], $accounts, $assetClasses, null);
    }

    /**
     * Orders and positions in one subscription.
     *
     * @param 'all'|list<string|array<string, string>> $accounts
     * @param list<string>|null                        $assetClasses
     */
    public static function trade(string|array $accounts = 'all', ?array $assetClasses = null): self
    {
        return self::trading(['orders', 'positions'], $accounts, $assetClasses, null);
    }

    /**
     * The events of your TradersPost account (signals received, trades submitted ...), on the events endpoint, which needs the scope
     * `stream:events`. They arrive as `AppEvent` messages. They are not tied to a broker connection, so there are no accounts to name.
     * Missed events are not replayed: read the current state from REST after connecting.
     *
     * @param list<string> $channels `signals` and `trades`; a newer channel works by naming it, and the server refuses one it does not know
     */
    public static function appEvents(array $channels = ['signals', 'trades']): self
    {
        if ($channels === []) {
            throw new InvalidArgumentException('Name at least one channel.');
        }

        return new self(Endpoint::Events, ['op' => 'subscribe', 'channels' => $channels]);
    }

    /**
     * This subscription without the accounts that are gone: itself when it names none of them, and null when nothing is left to receive
     * (no account and no source). An empty list is never made, and the key is only left out when there are sources.
     *
     * @internal
     *
     * @param \Closure(string, ?string): bool $gone whether an entry is gone, by its connection account id and the mode it names, if any
     */
    public function withoutAccounts(\Closure $gone): ?self
    {
        $accounts = $this->command['accounts'] ?? null;

        if (!is_array($accounts)) {
            return $this;
        }

        $left = array_values(array_filter($accounts, static function (mixed $account) use ($gone): bool {
            $id = is_array($account) ? ($account['connection_account_id'] ?? null) : $account;
            $mode = is_array($account) ? ($account['mode'] ?? null) : null;

            return !is_string($id) || !$gone($id, is_string($mode) ? $mode : null);
        }));

        if (count($left) === count($accounts)) {
            return $this;
        }

        $command = $this->command;

        if ($left !== []) {
            $command['accounts'] = $left;
        } elseif (($command['sources'] ?? []) !== []) {
            unset($command['accounts']);
        } else {
            return null;
        }

        return new self($this->endpoint, $command);
    }

    /**
     * The `subscribe` command to send once `hello` has arrived.
     *
     * @return array<string, mixed>
     */
    public function command(string $id): array
    {
        return ['id' => $id] + $this->command;
    }

    /**
     * @param list<string>                                  $symbols
     * @param 'all'|list<string|array<string, string>>|null $accounts
     * @param array<string, mixed>                          $options what only this channel takes
     * @param list<string>|null                             $sources
     */
    private static function market(string $channel, array $symbols, string|array|null $accounts, array $options, ?array $sources): self
    {
        if ($symbols === []) {
            throw new InvalidArgumentException('Name at least one symbol.');
        }

        $command = ['op' => 'subscribe', 'channels' => [$channel], 'symbols' => $symbols];

        if ($accounts !== null || $sources === null) {
            $command['accounts'] = self::lowerCased($accounts ?? 'all');
        }

        $command += $options;

        if ($sources !== null) {
            $command['sources'] = $sources;
        }

        return new self(Endpoint::Market, $command);
    }

    /**
     * @param list<string>                             $channels
     * @param 'all'|list<string|array<string, string>> $accounts
     * @param list<string>|null                        $assetClasses
     * @param list<string>|null                        $events
     */
    private static function trading(array $channels, string|array $accounts, ?array $assetClasses, ?array $events): self
    {
        $command = ['op' => 'subscribe', 'channels' => $channels, 'accounts' => self::lowerCased($accounts)];

        if ($assetClasses !== null) {
            $command['asset_classes'] = $assetClasses;
        }

        if ($events !== null) {
            $command['events'] = $events;
        }

        return new self(Endpoint::Trading, $command);
    }

    /**
     * The API takes an account id in any case, but the gateway compares exactly and answers `not_found` to one in upper case.
     *
     * @param 'all'|list<string|array<string, string>> $accounts
     *
     * @return 'all'|list<string|array<string, string>>
     */
    private static function lowerCased(string|array $accounts): string|array
    {
        if (!is_array($accounts)) {
            return $accounts;
        }

        return array_map(static function (string|array $account): string|array {
            if (is_string($account)) {
                return strtolower($account);
            }

            if (isset($account['connection_account_id'])) {
                $account['connection_account_id'] = strtolower($account['connection_account_id']);
            }

            return $account;
        }, $accounts);
    }
}
