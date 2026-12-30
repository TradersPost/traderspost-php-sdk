<?php

declare(strict_types=1);

namespace TradersPost\Tests\Streaming;

use PHPUnit\Framework\TestCase;
use TradersPost\Exception\InvalidArgumentException;
use TradersPost\Model\BarSessionChoice;
use TradersPost\Model\BarTimeframe;
use TradersPost\Streaming\Endpoint;
use TradersPost\Streaming\Subscription;

final class SubscriptionTest extends TestCase
{
    public function testAppEventsAskForChannelsAndNameNoAccounts(): void
    {
        $this->assertSame(['id' => 's1', 'op' => 'subscribe', 'channels' => ['signals', 'trades']], Subscription::appEvents()->command('s1'));
        $this->assertSame(['id' => 's1', 'op' => 'subscribe', 'channels' => ['strategies']], Subscription::appEvents(['strategies'])->command('s1'));
        $this->assertSame(Endpoint::Events, Subscription::appEvents()->endpoint);
    }

    public function testAccountIdsAreSentInLowerCaseSinceTheGatewayComparesThemExactly(): void
    {
        $accounts = ['AB12CD34-AAAA', ['connection_account_id' => 'EF56-BBBB', 'mode' => 'paper']];
        $sent     = ['ab12cd34-aaaa', ['connection_account_id' => 'ef56-bbbb', 'mode' => 'paper']];

        foreach ([Subscription::quotes(['AAPL'], accounts: $accounts), Subscription::bars(['AAPL'], BarTimeframe::_5M, accounts: $accounts), Subscription::orders($accounts), Subscription::positions($accounts), Subscription::trade($accounts)] as $subscription) {
            $this->assertSame($sent, $subscription->command('1')['accounts']);
        }

        $this->assertSame('all', Subscription::orders()->command('1')['accounts']);
    }

    public function testABarsSubscriptionNamesItsTimeframeAndASessionOnlyWhenGiven(): void
    {
        $bars = Subscription::bars(['BTC-USD'], BarTimeframe::_1MO, sources: ['massive']);

        $this->assertSame(Endpoint::Market, $bars->endpoint);
        $this->assertSame(['id' => 's1', 'op' => 'subscribe', 'channels' => ['bars'], 'symbols' => ['BTC-USD'], 'timeframe' => '1mo', 'sources' => ['massive']], $bars->command('s1'));
        $this->assertSame('extended', Subscription::bars(['AAPL'], BarTimeframe::_5M, BarSessionChoice::EXTENDED)->command('s1')['session']);
        $this->assertArrayNotHasKey('timeframe', Subscription::quotes(['AAPL'])->command('s1'));
    }

    public function testABarsSubscriptionNeedsSymbolsAndATimeframeAndSessionOfTheApi(): void
    {
        $refused = 0;

        foreach ([
            static fn () => Subscription::bars([], BarTimeframe::_5M),
            static fn () => Subscription::bars(['AAPL'], BarTimeframe::UNRECOGNIZED),
            static fn () => Subscription::bars(['AAPL'], BarTimeframe::_5M, BarSessionChoice::UNRECOGNIZED),
        ] as $call) {
            try {
                $call();
            } catch (InvalidArgumentException) {
                ++$refused;
            }
        }

        $this->assertSame(3, $refused);
    }
}
