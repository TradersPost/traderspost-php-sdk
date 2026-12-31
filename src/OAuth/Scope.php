<?php

declare(strict_types=1);

namespace TradersPost\OAuth;

/** A permission an OAuth app asks for and a token carries. A token acts for one account and only within its scopes. */
enum Scope: string
{
    case READ_ACCOUNT        = 'read:account';
    case READ_TRADING        = 'read:trading';
    case READ_ANALYTICS      = 'read:analytics';
    case WRITE_CONFIG        = 'write:config';
    case WRITE_TRADING_PAPER = 'write:trading:paper';
    case WRITE_TRADING_LIVE  = 'write:trading:live';
    case STREAM_MARKET       = 'stream:market';
    case STREAM_TRADING      = 'stream:trading';
    case STREAM_EVENTS       = 'stream:events';

    /**
     * The scopes to ask for when the app has no reason to ask for more: everything except trading with real money, trading
     * analytics and app events, which an app asks for on purpose with `Scope::WRITE_TRADING_LIVE`, `Scope::READ_ANALYTICS` and
     * `Scope::STREAM_EVENTS`.
     *
     * @return list<Scope>
     */
    public static function defaults(): array
    {
        return [self::READ_ACCOUNT, self::READ_TRADING, self::WRITE_CONFIG, self::WRITE_TRADING_PAPER, self::STREAM_MARKET, self::STREAM_TRADING];
    }

    /**
     * The scope names of a list that holds `Scope` cases and plain strings, joined by a space as OAuth writes them.
     *
     * @param iterable<Scope|string> $scopes
     */
    public static function join(iterable $scopes): string
    {
        $names = [];

        foreach ($scopes as $scope) {
            $names[] = $scope instanceof self ? $scope->value : $scope;
        }

        return implode(' ', $names);
    }
}
