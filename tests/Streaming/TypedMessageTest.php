<?php

declare(strict_types=1);

namespace TradersPost\Tests\Streaming;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TradersPost\Model\Bar;
use TradersPost\Model\OrderStatus;
use TradersPost\Model\PositionSide;
use TradersPost\Streaming\Endpoint;
use TradersPost\Streaming\Message\AccessChanged;
use TradersPost\Streaming\Message\AccountStatus;
use TradersPost\Streaming\Message\AppEvent;
use TradersPost\Streaming\Message\BarEvent;
use TradersPost\Streaming\Message\ErrorMessage;
use TradersPost\Streaming\Message\Hello;
use TradersPost\Streaming\Message\Message;
use TradersPost\Streaming\Message\MessageFactory;
use TradersPost\Streaming\Message\OrderEvent;
use TradersPost\Streaming\Message\PositionEvent;
use TradersPost\Streaming\Message\Quote;
use TradersPost\Streaming\Message\Snapshot;
use TradersPost\Streaming\Message\Subscribed;
use TradersPost\Streaming\Message\Unknown;

/** The frames of the streaming guide, read as the models of the REST API. */
final class TypedMessageTest extends TestCase
{
    private const SOURCE = ['connection_account_id' => '5d1a7c93-0b8e-4a26-b7f4-6e3c9d02a148', 'mode' => 'paper', 'broker_slug' => 'alpaca', 'platform_broker_slug' => 'alpaca'];

    /** @return array<string, mixed> */
    private static function order(string $status = 'filled'): array
    {
        return ['id' => 'ord_8c41', 'symbol' => 'AAPL', 'asset_class' => 'us_equity', 'side' => 'buy', 'instruction' => 'buy', 'type' => 'limit', 'status' => $status, 'quantity' => '10', 'filled_quantity' => '10', 'limit_price' => '190.5', 'average_fill_price' => '190.45', 'time_in_force' => 'day', 'extended_hours' => false, 'order_class' => 'simple', 'created_at' => '2026-01-02T15:04:05Z', 'legs' => []];
    }

    /** @return iterable<string, array{string, string, string, array<string, string>}> */
    public static function appEvents(): iterable
    {
        yield 'a signal' => ['signal', 'signals', 'created', ['id' => '8c2f1f4e-6a1d-4b7a-9a43-0f6b9d2c7e15', 'webhook_id' => '2e7b4a90-1c35-4f82-9d6a-b08c5e13f7a2']];
        yield 'a trade' => ['trade', 'trades', 'submitted', ['id' => '8c2f1f4e-6a1d-4b7a-9a43-0f6b9d2c7e15', 'subscription_id' => '5d1a7c93-0b8e-4a26-b7f4-6e3c9d02a148', 'strategy_id' => '2e7b4a90-1c35-4f82-9d6a-b08c5e13f7a2', 'status' => 'submitted']];
        yield 'a kind of next year' => ['strategy', 'strategies', 'paused', ['id' => 'str_1', 'future_field' => 'kept']];
    }

    /** @param array<string, string> $data */
    #[DataProvider('appEvents')]
    public function testAnAppEventIsReadByItsShape(string $type, string $stream, string $event, array $data): void
    {
        $frame = ['type' => $type, 'ts' => '2026-01-02T15:04:05.482Z', 'subscriptions' => ['s1'], 'stream' => $stream, 'event' => $event, 'event_id' => '01948a2e-7c31-7d5a-9b64-2f1e8c0a9d37', 'account_id' => '0b9f3c1e-2a54-4c6d-8f10-7a3e5d9c4b21', 'occurred_at' => '2026-01-02T15:04:05Z', 'data' => $data];
        $message = MessageFactory::make(Endpoint::Events, $frame);

        self::assertInstanceOf(AppEvent::class, $message);
        self::assertSame(
            [$type, $stream, $event, '01948a2e-7c31-7d5a-9b64-2f1e8c0a9d37', '0b9f3c1e-2a54-4c6d-8f10-7a3e5d9c4b21', '2026-01-02T15:04:05Z', $data, ['s1'], '2026-01-02T15:04:05.482Z'],
            [$message->type(), $message->stream(), $message->event(), $message->eventId(), $message->accountId(), $message->occurredAt(), $message->data(), $message->subscriptions(), $message->ts()],
        );
        self::assertSame($frame, $message->raw);

        unset($frame['event_id']);
        self::assertInstanceOf(Unknown::class, MessageFactory::make(Endpoint::Events, $frame));
    }

    public function testAnOrderFrameIsTheOrderModelAndAStatusItDoesNotKnowIsKept(): void
    {
        $frame = ['type' => 'order', 'ts' => '2026-01-02T15:04:05.482Z', 'subscriptions' => ['sub_2'], 'stream' => 'orders', 'seq' => 42, 'event' => 'filled', 'data' => self::order(), 'fill' => ['execution_id' => 'exe_5521', 'quantity' => '10', 'price' => '190.45']] + self::SOURCE;
        $message = MessageFactory::make(Endpoint::Trading, $frame);

        self::assertInstanceOf(OrderEvent::class, $message);
        $order = $message->toOrder();
        self::assertNotNull($order);
        self::assertSame('ord_8c41', $order->getId());
        self::assertSame(OrderStatus::FILLED, $order->getStatus());
        self::assertSame('10', $order->getFilledQuantity());
        self::assertSame('190.45', $order->getAverageFillPrice());
        self::assertSame('exe_5521', $message->fill()['execution_id'] ?? null);

        $future = MessageFactory::make(Endpoint::Trading, ['data' => self::order('a_status_of_next_year')] + $frame);
        self::assertInstanceOf(OrderEvent::class, $future);
        self::assertSame(OrderStatus::UNRECOGNIZED, $future->toOrder()?->getStatus());
        self::assertSame('a_status_of_next_year', $future->order()['status'], 'the raw value is still in the frame');
    }

    public function testAPositionFrameIsAPositionChange(): void
    {
        $message = MessageFactory::make(Endpoint::Trading, ['type' => 'position', 'ts' => '2026-01-02T15:04:05.482Z', 'subscriptions' => ['sub_2'], 'stream' => 'positions', 'seq' => 18, 'data' => ['symbol' => 'TSLA', 'asset_class' => 'us_equity', 'side' => 'short', 'quantity' => '-5', 'closed' => false, 'average_entry_price' => '248.1']] + self::SOURCE);

        self::assertInstanceOf(PositionEvent::class, $message);
        $position = $message->toPosition();
        self::assertNotNull($position);
        self::assertSame('TSLA', $position->symbol);
        self::assertSame(PositionSide::SHORT, $position->side);
        self::assertSame('-5', $position->quantity);
        self::assertSame('248.1', $position->averageEntryPrice);
        self::assertFalse($position->closed);
        self::assertFalse($message->closed());
    }

    /**
     * The real gateway frames every SDK is tested against: `fixtures/real-frames.json` is the same file in each, copied from `contract/real-frames.json`.
     * Each entry has the `frame`, its `endpoint` and the facts every SDK asserts about it (`expect`).
     *
     * @return list<array{name: string, endpoint: string, frame: array<string, mixed>, expect: array<string, mixed>}>
     */
    public static function sharedFrames(): array
    {
        /** @var array{frames: list<array{name: string, endpoint: string, frame: array<string, mixed>, expect: array<string, mixed>}>} $document */
        $document = json_decode((string) file_get_contents(__DIR__ . '/fixtures/real-frames.json'), true, 512, JSON_THROW_ON_ERROR);

        return $document['frames'];
    }

    /** @return list<array<string, mixed>> */
    public static function realFrames(): array
    {
        return array_map(static fn (array $entry): array => $entry['frame'], self::sharedFrames());
    }

    /**
     * What a typed message says, in the words of the shared expectations (the wire's names, the same list in every SDK).
     *
     * @return array<string, mixed>
     */
    public static function factsOf(Message $message): array
    {
        $facts = match (true) {
            $message instanceof Hello => ['heartbeat_interval_ms' => $message->heartbeatIntervalMs(), 'accounts' => count($message->accounts())],
            $message instanceof Subscribed => ['subscription_id' => $message->subscriptionId()],
            $message instanceof Snapshot => [
                'stream' => $message->stream(), 'seq' => $message->seq(), 'reason' => $message->reason(), 'part' => $message->part(), 'parts' => $message->parts(),
                'items' => count($message->items()),
                'symbol' => $message->stream() === 'orders' ? $message->orders()[0]->getSymbol() : $message->positions()[0]->getSymbol(),
            ],
            $message instanceof OrderEvent => [
                'event' => $message->event(), 'seq' => $message->seq(), 'id' => $message->orderId(), 'status' => $message->toOrder()?->getStatus()?->value,
                'symbol' => $message->toOrder()?->getSymbol(), 'quantity' => $message->toOrder()?->getQuantity(), 'filled_quantity' => $message->toOrder()?->getFilledQuantity(),
                'fill_price' => $message->fill()['price'] ?? null,
            ],
            $message instanceof PositionEvent => [
                'seq' => $message->seq(), 'symbol' => $message->toPosition()?->symbol, 'side' => $message->toPosition()?->side->value, 'closed' => $message->closed(),
                'quantity' => $message->toPosition()?->quantity, 'average_entry_price' => $message->toPosition()?->averageEntryPrice,
            ],
            $message instanceof Quote => ['symbol' => $message->symbol(), 'bid' => $message->bid(), 'ask' => $message->ask(), 'broker_slug' => $message->source()['broker_slug'] ?? null],
            $message instanceof BarEvent => [
                'symbol' => $message->toBar()->symbol, 'timeframe' => $message->toBar()->timeframe, 'session' => $message->toBar()->session,
                'time' => $message->toBar()->getTime()?->format('Y-m-d\TH:i:sp'), 'open' => $message->toBar()->getOpen(), 'high' => $message->toBar()->getHigh(),
                'low' => $message->toBar()->getLow(), 'close' => $message->toBar()->getClose(), 'volume' => $message->toBar()->getVolume(),
                'closed' => $message->toBar()->closed, 'broker_slug' => $message->source()['broker_slug'] ?? null,
            ],
            $message instanceof AccountStatus => ['state' => $message->state(), 'channel' => $message->channel()],
            $message instanceof ErrorMessage => ['code' => $message->code(), 'message' => $message->message()],
            default => self::fail('a real frame was read as ' . $message::class),
        };
        $facts = ['type' => $message->type()] + $facts;
        ksort($facts);

        return $facts;
    }

    public function testEveryRealFrameIsReadAsItsOwnTypeWithTheFactsEverySdkAsserts(): void
    {
        foreach (self::sharedFrames() as $entry) {
            $message = MessageFactory::make($entry['endpoint'] === 'market' ? Endpoint::Market : Endpoint::Trading, $entry['frame']);
            $expect = $entry['expect'];
            ksort($expect);

            self::assertSame($expect, self::factsOf($message), $entry['name']);

            if ($message instanceof OrderEvent) {
                self::assertNotSame(OrderStatus::UNRECOGNIZED, $message->toOrder()?->getStatus());
                self::assertSame($entry['frame']['connection_account_id'], $message->connectionAccountId());
                self::assertSame($entry['frame']['data']['limit_price'], $message->toOrder()->getLimitPrice());
            }
        }
    }

    public function testTheGrantVersionOfAChangeOfAccessIsTheIntegerTheGatewaySends(): void
    {
        $message = MessageFactory::make(Endpoint::Trading, ['type' => 'access.changed', 'ts' => '2026-01-02T15:04:05.482Z', 'added' => [], 'removed' => [], 'grant_version' => 7]);

        self::assertInstanceOf(AccessChanged::class, $message);
        self::assertSame(7, $message->grantVersion());
    }

    public function testSnapshotsHoldTheModelsOfTheirStream(): void
    {
        $orders = MessageFactory::make(Endpoint::Trading, ['type' => 'snapshot', 'subscription_id' => 'sub_2', 'stream' => 'orders', 'seq' => 41, 'as_of' => '2026-01-02T15:04:05.482Z', 'reason' => 'subscribe', 'part' => 1, 'parts' => 1, 'data' => [self::order('new'), self::order()]] + self::SOURCE);
        $positions = MessageFactory::make(Endpoint::Trading, ['type' => 'snapshot', 'subscription_id' => 'sub_2', 'stream' => 'positions', 'seq' => 16, 'as_of' => '2026-01-02T15:04:05.482Z', 'reason' => 'subscribe', 'part' => 1, 'parts' => 1, 'data' => [['symbol' => 'AAPL', 'asset_class' => 'us_equity', 'side' => 'long', 'quantity' => '10', 'closed' => false, 'average_entry_price' => '190.45']]] + self::SOURCE);

        self::assertInstanceOf(Snapshot::class, $orders);
        self::assertInstanceOf(Snapshot::class, $positions);
        self::assertSame([OrderStatus::_NEW, OrderStatus::FILLED], array_map(static fn ($o) => $o->getStatus(), $orders->orders()));
        self::assertSame([], $orders->positions());
        self::assertSame(['AAPL'], array_map(static fn ($p) => $p->getSymbol(), $positions->positions()));
        self::assertSame([], $positions->orders());
    }

    public function testAQuoteCarriesItsInstrumentValuesAndAccountConversionOrNothing(): void
    {
        $full = MessageFactory::make(Endpoint::Market, ['type' => 'quote', 'ts' => '2027-01-01T00:00:00Z', 'subscriptions' => ['sub_1'], 'source' => ['source' => 'massive'], 'data' => ['symbol' => 'EUR/USD', 'asset_class' => 'forex', 'bid' => '1.0801', 'ask' => '1.0803', 'last' => '1.0802', 'mark' => null, 'quoted_at' => null, 'status' => 'realtime', 'source' => 'oanda', 'point_value' => '21', 'min_move' => '0.00001', 'base_min_move' => '0.5', 'account_conversion' => ['position_value' => '1.11', 'gain' => '2.22', 'loss' => '3.33']]]);
        $none = MessageFactory::make(Endpoint::Market, ['type' => 'quote', 'ts' => '2027-01-01T00:00:00Z', 'subscriptions' => ['sub_1'], 'source' => ['source' => 'massive'], 'data' => ['symbol' => 'EUR/USD', 'asset_class' => 'forex', 'bid' => '1.0801', 'ask' => '1.0803', 'last' => '1.0802', 'mark' => null, 'quoted_at' => null, 'status' => 'realtime', 'source' => 'oanda', 'point_value' => null, 'min_move' => null, 'base_min_move' => null, 'account_conversion' => null]]);

        self::assertInstanceOf(Quote::class, $full);
        self::assertSame(['21', '0.00001', '0.5'], [$full->pointValue(), $full->minMove(), $full->baseMinMove()]);
        self::assertSame(['position_value' => '1.11', 'gain' => '2.22', 'loss' => '3.33'], $full->accountConversion());
        self::assertInstanceOf(Quote::class, $none);
        self::assertSame([null, null, null, []], [$none->pointValue(), $none->minMove(), $none->baseMinMove(), $none->accountConversion()]);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function bar(array $data = []): array
    {
        return ['type' => 'bar', 'ts' => '2026-01-02T15:04:06Z', 'subscriptions' => ['sub_1'], 'source' => ['source' => 'massive'], 'data' => $data + ['symbol' => 'EUR/USD', 'timeframe' => '1m', 'session' => 'continuous', 'time' => '2026-01-02T15:04:00Z', 'open' => '1.0801', 'high' => '1.0804', 'low' => '1.0800', 'close' => '1.0802', 'volume' => null, 'closed' => false]];
    }

    public function testABarFrameIsTheRestBarWithItsSeries(): void
    {
        $message = MessageFactory::make(Endpoint::Market, self::bar());

        self::assertInstanceOf(BarEvent::class, $message);
        self::assertSame(['sub_1'], $message->subscriptions());
        self::assertSame(['source' => 'massive'], $message->source());
        $bar = $message->toBar();
        self::assertInstanceOf(Bar::class, $bar, 'code that reads the bars of the REST API reads this one');
        self::assertSame(['EUR/USD', '1m', 'continuous', false], [$bar->symbol, $bar->timeframe, $bar->session, $bar->closed]);
        self::assertSame('2026-01-02T15:04:00+00:00', $bar->getTime()?->format(DATE_ATOM));
        self::assertSame('1.0800', $bar->getLow());
        self::assertNull($bar->getVolume());

        $json = ['symbol' => 'EUR/USD', 'timeframe' => '1m', 'session' => 'continuous', 'time' => '2026-01-02T15:04:00+00:00', 'open' => '1.0801', 'high' => '1.0804', 'low' => '1.0800', 'close' => '1.0802', 'volume' => null, 'closed' => false];
        self::assertSame($json, json_decode((string) json_encode($bar), true));
        self::assertSame($json, json_decode((string) $bar, true));
    }

    public function testABarKeepsATimeframeAndASessionTheSdkDoesNotKnow(): void
    {
        $message = MessageFactory::make(Endpoint::Market, self::bar(['timeframe' => '2h', 'session' => 'overnight']));

        self::assertInstanceOf(BarEvent::class, $message);
        self::assertSame(['2h', 'overnight'], [$message->toBar()->timeframe, $message->toBar()->session]);
    }

    public function testABarFrameWithoutAWholeBarIsUnknown(): void
    {
        foreach ([['data' => ['symbol' => 'AAPL']] + self::bar(), self::bar(['time' => 'soon']), self::bar(['open' => null]), self::bar(['closed' => null]), ['type' => 'bar']] as $frame) {
            $message = MessageFactory::make(Endpoint::Market, $frame);
            self::assertInstanceOf(Unknown::class, $message);
            self::assertSame($frame, $message->raw);
        }
    }

    public function testAPositionSnapshotKeepsEveryFieldUnderItsOwnName(): void
    {
        $snapshot = MessageFactory::make(Endpoint::Trading, ['type' => 'snapshot', 'ts' => '2027-01-01T00:00:00Z', 'subscription_id' => 'sub_1', 'connection_account_id' => 'acc', 'mode' => 'paper', 'broker_slug' => 'alpaca', 'platform_broker_slug' => 'alpaca', 'stream' => 'positions', 'seq' => 9, 'as_of' => '2027-01-01T00:00:00Z', 'reason' => 'subscribe', 'part' => 1, 'parts' => 1, 'data' => [['symbol' => 'ESZ7', 'asset_class' => 'futures', 'side' => 'long', 'quantity' => '1', 'average_entry_price' => '2', 'unrealized_pl' => '3', 'market_value' => '4', 'current_price' => '5', 'cost_basis' => '6', 'lastday_price' => '7', 'unrealized_intraday_pl' => '8', 'value_currency' => 'CHF', 'point_value' => '9', 'min_move' => '10', 'asset_id' => 'asset-11', 'ticker_id' => 'ticker-12', 'underlying_symbol' => 'ES', 'strike_price' => '13', 'option_type' => 'call', 'expiration_date' => '2027-03-19'], ['symbol' => 'NQZ7', 'asset_class' => 'futures', 'side' => 'long', 'quantity' => '1', 'average_entry_price' => '2', 'unrealized_pl' => null, 'market_value' => null, 'current_price' => '5', 'cost_basis' => null, 'lastday_price' => null, 'unrealized_intraday_pl' => null, 'value_currency' => null, 'point_value' => null, 'min_move' => null, 'asset_id' => null, 'ticker_id' => null, 'underlying_symbol' => 'ES', 'strike_price' => '13', 'option_type' => 'call', 'expiration_date' => '2027-03-19'], ['symbol' => 'YMZ7', 'asset_class' => 'futures', 'side' => 'long', 'quantity' => '1', 'average_entry_price' => '2', 'current_price' => '5', 'underlying_symbol' => 'ES', 'strike_price' => '13', 'option_type' => 'call', 'expiration_date' => '2027-03-19']]]);

        self::assertInstanceOf(Snapshot::class, $snapshot);
        [$full, $explicit, $absent] = $snapshot->positions();
        self::assertSame('ESZ7', $full->getSymbol());
        self::assertSame('futures', $full->getAssetClass()?->value);
        self::assertSame('long', $full->getSide()?->value);
        self::assertSame('1', $full->getQuantity());
        self::assertSame('2', $full->getAverageEntryPrice());
        self::assertSame('3', $full->getUnrealizedPl());
        self::assertSame('4', $full->getMarketValue());
        self::assertSame('5', $full->getCurrentPrice());
        self::assertSame('6', $full->getCostBasis());
        self::assertSame('7', $full->getLastdayPrice());
        self::assertSame('8', $full->getUnrealizedIntradayPl());
        self::assertSame('CHF', $full->getValueCurrency());
        self::assertSame('9', $full->getPointValue());
        self::assertSame('10', $full->getMinMove());
        self::assertSame('asset-11', $full->getAssetId());
        self::assertSame('ticker-12', $full->getTickerId());
        self::assertSame('ES', $full->getUnderlyingSymbol());
        self::assertSame('13', $full->getStrikePrice());
        self::assertSame('call', $full->getOptionType()?->value);
        self::assertSame('2027-03-19', $full->getExpirationDate());

        foreach ([$explicit, $absent] as $position) {
            self::assertNull($position->getCostBasis());
            self::assertNull($position->getLastdayPrice());
            self::assertNull($position->getUnrealizedIntradayPl());
            self::assertNull($position->getValueCurrency());
            self::assertNull($position->getPointValue());
            self::assertNull($position->getMinMove());
            self::assertNull($position->getAssetId());
            self::assertNull($position->getTickerId());
            self::assertNull($position->getUnrealizedPl());
            self::assertNull($position->getMarketValue());
        }
    }
}
