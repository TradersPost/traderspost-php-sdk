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
use TradersPost\Streaming\Message\AppEvent;
use TradersPost\Streaming\Message\BarEvent;
use TradersPost\Streaming\Message\ErrorMessage;
use TradersPost\Streaming\Message\EventMessage;
use TradersPost\Streaming\Message\Hello;
use TradersPost\Streaming\Message\Message;
use TradersPost\Streaming\Message\MessageFactory;
use TradersPost\Streaming\Message\OrderEvent;
use TradersPost\Streaming\Message\PositionEvent;
use TradersPost\Streaming\Message\Quote;
use TradersPost\Streaming\Message\Snapshot;
use TradersPost\Streaming\Message\StatusEvent;
use TradersPost\Streaming\Message\StreamAnalytics;
use TradersPost\Streaming\Message\StreamContext;
use TradersPost\Streaming\Message\StreamSignal;
use TradersPost\Streaming\Message\StreamState;
use TradersPost\Streaming\Message\StreamTrade;
use TradersPost\Streaming\Message\Subscribed;
use TradersPost\Streaming\Message\Unknown;

/** The frames of the streaming guide, read as the models of the REST API. */
final class TypedMessageTest extends TestCase
{
    private const CONTEXT = ['connection_account_id' => '5d1a7c93-0b8e-4a26-b7f4-6e3c9d02a148', 'mode' => 'paper', 'broker_slug' => 'alpaca', 'platform_broker_slug' => 'alpaca'];

    /** @return array<string, mixed> */
    private static function order(string $status = 'filled'): array
    {
        return ['id' => 'ord_8c41', 'symbol' => 'AAPL', 'asset_class' => 'us_equity', 'side' => 'buy', 'instruction' => 'buy', 'type' => 'limit', 'status' => $status, 'quantity' => '10', 'filled_quantity' => '10', 'limit_price' => '190.5', 'average_fill_price' => '190.45', 'time_in_force' => 'day', 'extended_hours' => false, 'order_class' => 'simple', 'created_at' => '2026-01-02T15:04:05Z', 'legs' => []];
    }

    /** @return iterable<string, array{string, string, string, array<string, array<string, string>>, StreamSignal|StreamTrade|StreamAnalytics|null}> */
    public static function appEvents(): iterable
    {
        yield 'a signal' => ['signal', 'signals', 'created', ['signal' => ['id' => 'sig_1', 'webhook_id' => 'hook_1', 'future_field' => 'kept']], new StreamSignal('sig_1', 'hook_1')];
        yield 'a trade' => ['trade', 'trades', 'submitted', ['trade' => ['id' => 'trd_1', 'subscription_id' => 'sub_1', 'strategy_id' => 'str_1', 'status' => 'a_status_of_next_year']], new StreamTrade('trd_1', 'sub_1', 'str_1', 'a_status_of_next_year')];
        yield 'an update of Analytics' => ['analytics', 'analytics', 'updated', ['analytics' => ['id' => 'acc_1']], new StreamAnalytics('acc_1')];
        yield 'a kind of next year' => ['strategy', 'strategies', 'paused', ['strategy' => ['id' => 'str_1', 'future_field' => 'kept']], null];
    }

    /** @param array<string, array<string, string>> $data */
    #[DataProvider('appEvents')]
    public function testAnAppEventIsReadByItsShape(string $type, string $channel, string $event, array $data, StreamSignal|StreamTrade|StreamAnalytics|null $about): void
    {
        $frame = ['type' => $type, 'ts' => '2026-01-02T15:04:05.482Z', 'subscriptions' => ['s1'], 'context' => ['account_id' => '0b9f3c1e-2a54-4c6d-8f10-7a3e5d9c4b21'], 'channel' => $channel, 'event' => $event, 'event_id' => '01948a2e-7c31-7d5a-9b64-2f1e8c0a9d37', 'occurred_at' => '2026-01-02T15:04:05Z', 'data' => $data];
        $message = MessageFactory::make(Endpoint::Events, $frame);

        self::assertInstanceOf(AppEvent::class, $message);
        self::assertSame(
            [$type, $channel, $event, '01948a2e-7c31-7d5a-9b64-2f1e8c0a9d37', '0b9f3c1e-2a54-4c6d-8f10-7a3e5d9c4b21', '2026-01-02T15:04:05+00:00', $data, ['s1'], '2026-01-02T15:04:05.482Z'],
            [$message->type(), $message->channel(), $message->event(), $message->eventId(), $message->context()->accountId, $message->occurredAt()?->format(DATE_ATOM), $message->data(), $message->subscriptions(), $message->ts()],
        );
        self::assertEquals(array_merge(['signal' => null, 'trade' => null, 'analytics' => null], $about === null ? [] : [$type => $about]), ['signal' => $message->signal(), 'trade' => $message->trade(), 'analytics' => $message->analytics()]);
        self::assertSame($frame, $message->raw);

        $undated = MessageFactory::make(Endpoint::Events, ['occurred_at' => null] + $frame);
        self::assertInstanceOf(AppEvent::class, $undated);
        self::assertNull($undated->occurredAt());

        foreach (['event_id', 'event', 'channel', 'context', 'data'] as $key) {
            self::assertInstanceOf(Unknown::class, MessageFactory::make(Endpoint::Events, array_diff_key($frame, [$key => true])), $key);
        }

        self::assertInstanceOf(Unknown::class, MessageFactory::make(Endpoint::Events, ['context' => ['source' => 'massive']] + $frame));
    }

    /** @return iterable<string, array{string, string, ?string, array<string, mixed>, class-string<EventMessage>}> */
    public static function events(): iterable
    {
        yield 'a quote' => ['quote', 'quotes', null, ['quote' => ['symbol' => 'AAPL']], Quote::class];
        yield 'a bar' => ['bar', 'bars', null, self::bar()['data'], BarEvent::class];
        yield 'an order' => ['order', 'orders', 'created', ['order' => self::order('new'), 'fill' => null], OrderEvent::class];
        yield 'an order event of next year' => ['order', 'orders', 'an_event_of_next_year', ['order' => self::order('new'), 'fill' => null], OrderEvent::class];
        yield 'a position' => ['position', 'positions', null, ['position' => ['symbol' => 'AAPL', 'side' => 'long', 'quantity' => '1', 'closed' => false]], PositionEvent::class];
        yield 'a snapshot' => ['snapshot', 'orders', null, ['orders' => [self::order('new')]], Snapshot::class];
        yield 'a status' => ['status', 'orders', null, ['status' => ['state' => 'open', 'reason' => null, 'since' => '2026-01-02T15:04:05Z']], StatusEvent::class];
        yield 'a status of a channel of next year' => ['status', 'balances', null, ['status' => ['state' => 'open', 'reason' => null, 'since' => '2026-01-02T15:04:05Z']], StatusEvent::class];
    }

    /**
     * @param array<string, mixed>       $data
     * @param class-string<EventMessage> $class
     */
    #[DataProvider('events')]
    public function testEveryEventHasTheSameEnvelopeWhateverFieldsAreAdded(string $type, string $channel, ?string $event, array $data, string $class): void
    {
        $data += ['future_field' => ['x' => 1]];
        $frame = ['type' => $type, 'ts' => '2026-01-02T15:04:06Z', 'subscriptions' => ['sub_1'], 'context' => self::CONTEXT + ['future_field' => 1], 'channel' => $channel, 'event' => $event, 'occurred_at' => null, 'data' => $data, 'future_field' => 1];
        $message = MessageFactory::make(Endpoint::Market, $frame);

        self::assertInstanceOf($class, $message);
        self::assertEquals(new StreamContext(self::CONTEXT['connection_account_id'], 'paper', 'alpaca', 'alpaca'), $message->context());
        self::assertSame([['sub_1'], $channel, $event, null, $data], [$message->subscriptions(), $message->channel(), $message->event(), $message->occurredAt(), $message->data()]);

        foreach (['2026-01-02T15:04:05.482Z' => '2026-01-02T15:04:05.482Z', '' => null, 'soon' => null] as $sent => $read) {
            $dated = MessageFactory::make(Endpoint::Market, ['occurred_at' => $sent] + $frame);
            self::assertInstanceOf(EventMessage::class, $dated);
            self::assertSame($read, $dated->occurredAt()?->format('Y-m-d\TH:i:s.vp'));
        }
    }

    public function testAnEventOfATypeTheSdkDoesNotKnowHasItsEnvelope(): void
    {
        $frame = ['type' => 'balance', 'ts' => '2026-01-02T15:04:06Z', 'subscriptions' => ['sub_1'], 'context' => self::CONTEXT, 'channel' => 'balances', 'event' => 'changed', 'occurred_at' => '2026-01-02T15:04:05Z', 'data' => ['balance' => ['cash' => '10.5']]];
        $message = MessageFactory::make(Endpoint::Trading, $frame);

        self::assertInstanceOf(Unknown::class, $message);
        self::assertSame(
            ['balance', '2026-01-02T15:04:06Z', ['sub_1'], self::CONTEXT['connection_account_id'], 'balances', 'changed', '2026-01-02T15:04:05+00:00', ['balance' => ['cash' => '10.5']]],
            [$message->type(), $message->ts(), $message->subscriptions(), $message->context()?->connectionAccountId, $message->channel(), $message->event(), $message->occurredAt()?->format(DATE_ATOM), $message->data()],
        );
        self::assertSame($frame, $message->raw);

        $answer = MessageFactory::make(Endpoint::Trading, ['type' => 'modified', 'id' => 'x1']);
        self::assertInstanceOf(Unknown::class, $answer);
        self::assertSame([null, null, null, null, null, null], [$answer->subscriptions(), $answer->context(), $answer->channel(), $answer->event(), $answer->occurredAt(), $answer->data()]);
    }

    public function testAnOrderThatFilledNothingHasNoFill(): void
    {
        $message = MessageFactory::make(Endpoint::Trading, ['type' => 'order', 'context' => self::CONTEXT, 'channel' => 'orders', 'event' => 'created', 'data' => ['order' => self::order('new'), 'fill' => null]]);

        self::assertInstanceOf(OrderEvent::class, $message);
        self::assertSame('ord_8c41', $message->orderId());
        self::assertNull($message->fill());
    }

    /** @return iterable<string, array{array<string, string>, StreamContext, string, string, ?StreamState, ?string}> */
    public static function statuses(): iterable
    {
        yield 'a broker account' => [self::CONTEXT, new StreamContext(self::CONTEXT['connection_account_id'], 'paper', 'alpaca', 'alpaca'), 'orders', 'reconnecting', StreamState::Reconnecting, 'upstream'];
        yield 'a market data feed' => [['source' => 'massive'], new StreamContext(source: 'massive'), 'quotes', 'open', StreamState::Open, null];
        yield 'the TradersPost account' => [['account_id' => 'tp-1'], new StreamContext(accountId: 'tp-1'), 'signals', 'closed', StreamState::Closed, 'a_reason_of_next_year'];
        yield 'a state of next year' => [['source' => 'massive'], new StreamContext(source: 'massive'), 'quotes', 'a_state_of_next_year', null, null];
    }

    /** @param array<string, string> $context */
    #[DataProvider('statuses')]
    public function testAStatusSaysHowAChannelStandsForWhoeverItsContextNames(array $context, StreamContext $read, string $channel, string $state, ?StreamState $known, ?string $reason): void
    {
        $since = '2026-01-02T15:04:05.100Z';
        $message = MessageFactory::make(Endpoint::Events, ['type' => 'status', 'ts' => '2026-01-02T15:04:06Z', 'subscriptions' => ['sub_1'], 'context' => $context, 'channel' => $channel, 'event' => null, 'occurred_at' => $since, 'data' => ['status' => ['state' => $state, 'reason' => $reason, 'since' => $since]]]);

        self::assertInstanceOf(StatusEvent::class, $message);
        self::assertEquals($read, $message->context());
        self::assertSame([['sub_1'], $channel, $state, $known, $reason, $since, $since], [$message->subscriptions(), $message->channel(), $message->state(), $message->knownState(), $message->reason(), $message->since(), self::wireTime($message)]);
    }

    public function testAnOrderFrameIsTheOrderModelAndAStatusItDoesNotKnowIsKept(): void
    {
        $frame = ['type' => 'order', 'ts' => '2026-01-02T15:04:05.482Z', 'subscriptions' => ['sub_2'], 'context' => self::CONTEXT, 'channel' => 'orders', 'seq' => 42, 'event' => 'filled', 'occurred_at' => '2026-01-02T15:04:05Z', 'data' => ['order' => self::order(), 'fill' => ['execution_id' => 'exe_5521', 'quantity' => '10', 'price' => '190.45']]];
        $message = MessageFactory::make(Endpoint::Trading, $frame);

        self::assertInstanceOf(OrderEvent::class, $message);
        $order = $message->toOrder();
        self::assertNotNull($order);
        self::assertSame('ord_8c41', $order->getId());
        self::assertSame(OrderStatus::FILLED, $order->getStatus());
        self::assertSame('10', $order->getFilledQuantity());
        self::assertSame('190.45', $order->getAverageFillPrice());
        self::assertSame('exe_5521', $message->fill()['execution_id'] ?? null);

        $future = MessageFactory::make(Endpoint::Trading, ['data' => ['order' => self::order('a_status_of_next_year'), 'fill' => null]] + $frame);
        self::assertInstanceOf(OrderEvent::class, $future);
        self::assertSame(OrderStatus::UNRECOGNIZED, $future->toOrder()?->getStatus());
        self::assertSame('a_status_of_next_year', $future->order()['status'], 'the raw value is still in the frame');
    }

    public function testAPositionFrameIsAPositionChange(): void
    {
        $message = MessageFactory::make(Endpoint::Trading, ['type' => 'position', 'ts' => '2026-01-02T15:04:05.482Z', 'subscriptions' => ['sub_2'], 'context' => self::CONTEXT, 'channel' => 'positions', 'seq' => 18, 'event' => null, 'occurred_at' => null, 'data' => ['position' => ['symbol' => 'TSLA', 'asset_class' => 'us_equity', 'side' => 'short', 'quantity' => '-5', 'closed' => false, 'average_entry_price' => '248.1']]]);

        self::assertInstanceOf(PositionEvent::class, $message);
        $position = $message->toPosition();
        self::assertNotNull($position);
        self::assertSame('TSLA', $position->symbol);
        self::assertSame(PositionSide::SHORT, $position->side);
        self::assertSame('-5', $position->quantity);
        self::assertSame('248.1', $position->averageEntryPrice);
        self::assertFalse($position->closed);
        self::assertFalse($message->closed());

        $future = MessageFactory::make(Endpoint::Trading, ['type' => 'position', 'data' => ['position' => ['symbol' => 'TSLA', 'side' => 'a_side_of_next_year', 'quantity' => '5', 'closed' => true]]]);
        self::assertInstanceOf(PositionEvent::class, $future);
        self::assertSame(PositionSide::UNRECOGNIZED, $future->toPosition()?->side);
        self::assertSame('a_side_of_next_year', $future->position()['side'], 'the raw value is still in the frame');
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
                'channel' => $message->channel(), 'seq' => $message->seq(), 'reason' => $message->reason(), 'part' => $message->part(), 'parts' => $message->parts(),
                'items' => count($message->items()),
                'symbol' => $message->channel() === 'orders' ? $message->orders()[0]->getSymbol() : $message->positions()[0]->getSymbol(),
            ],
            $message instanceof OrderEvent => [
                'event' => $message->event(), 'seq' => $message->seq(), 'id' => $message->orderId(), 'status' => $message->toOrder()?->getStatus()?->value,
                'symbol' => $message->toOrder()?->getSymbol(), 'quantity' => $message->toOrder()?->getQuantity(), 'filled_quantity' => $message->toOrder()?->getFilledQuantity(),
                'fill_price' => $message->fill()['price'] ?? null, 'occurred_at' => self::wireTime($message),
            ],
            $message instanceof PositionEvent => [
                'seq' => $message->seq(), 'symbol' => $message->toPosition()?->symbol, 'side' => $message->toPosition()?->side->value, 'closed' => $message->closed(),
                'quantity' => $message->toPosition()?->quantity, 'average_entry_price' => $message->toPosition()?->averageEntryPrice,
            ],
            $message instanceof Quote => ['symbol' => $message->symbol(), 'bid' => $message->bid(), 'ask' => $message->ask(), 'broker_slug' => $message->context()->brokerSlug, 'occurred_at' => self::wireTime($message)],
            $message instanceof BarEvent => [
                'symbol' => $message->toBar()->symbol, 'timeframe' => $message->toBar()->timeframe, 'session' => $message->toBar()->session,
                'time' => $message->toBar()->getTime()?->format('Y-m-d\TH:i:sp'), 'open' => $message->toBar()->getOpen(), 'high' => $message->toBar()->getHigh(),
                'low' => $message->toBar()->getLow(), 'close' => $message->toBar()->getClose(), 'volume' => $message->toBar()->getVolume(),
                'closed' => $message->toBar()->closed, 'broker_slug' => $message->context()->brokerSlug,
            ],
            $message instanceof StatusEvent => ['state' => $message->state(), 'reason' => $message->reason(), 'channel' => $message->channel(), 'connection_account_id' => $message->context()->connectionAccountId, 'occurred_at' => self::wireTime($message)],
            $message instanceof ErrorMessage => ['code' => $message->code(), 'message' => $message->message()],
            default => self::fail('a real frame was read as ' . $message::class),
        };
        $facts = ['type' => $message->type()] + $facts;
        ksort($facts);

        return $facts;
    }

    private static function wireTime(EventMessage $message): ?string
    {
        return $message->occurredAt()?->format('Y-m-d\TH:i:s.vp');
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
                self::assertSame($entry['frame']['context']['connection_account_id'], $message->context()->connectionAccountId);
                self::assertSame($entry['frame']['data']['order']['limit_price'], $message->toOrder()->getLimitPrice());
            }
        }
    }

    public function testAChangeOfAccessIsAboutTheWholeConnection(): void
    {
        $removed = ['connection_account_id' => 'acc', 'mode' => 'paper', 'reason' => 'revoked'];
        $message = MessageFactory::make(Endpoint::Trading, ['type' => 'access.changed', 'ts' => '2026-01-02T15:04:05.482Z', 'subscriptions' => [], 'context' => null, 'channel' => null, 'event' => null, 'occurred_at' => null, 'data' => ['access' => ['added' => [self::CONTEXT], 'removed' => [$removed], 'grant_version' => 7]]]);

        self::assertInstanceOf(AccessChanged::class, $message);
        self::assertSame([[self::CONTEXT], [$removed], 7], [$message->added(), $message->removed(), $message->grantVersion()]);
        self::assertSame([[], null, null, null, null], [$message->subscriptions(), $message->context(), $message->channel(), $message->event(), $message->occurredAt()]);
    }

    public function testSnapshotsHoldTheModelsOfTheirStream(): void
    {
        $orders = MessageFactory::make(Endpoint::Trading, ['type' => 'snapshot', 'subscriptions' => ['sub_2'], 'context' => self::CONTEXT, 'channel' => 'orders', 'seq' => 41, 'as_of' => '2026-01-02T15:04:05.482Z', 'reason' => 'subscribe', 'part' => 1, 'parts' => 1, 'data' => ['orders' => [self::order('new'), self::order()]]]);
        $positions = MessageFactory::make(Endpoint::Trading, ['type' => 'snapshot', 'subscriptions' => ['sub_2'], 'context' => self::CONTEXT, 'channel' => 'positions', 'seq' => 16, 'as_of' => '2026-01-02T15:04:05.482Z', 'reason' => 'subscribe', 'part' => 1, 'parts' => 1, 'data' => ['positions' => [['symbol' => 'AAPL', 'asset_class' => 'us_equity', 'side' => 'long', 'quantity' => '10', 'closed' => false, 'average_entry_price' => '190.45']]]]);

        self::assertInstanceOf(Snapshot::class, $orders);
        self::assertInstanceOf(Snapshot::class, $positions);
        self::assertSame([OrderStatus::_NEW, OrderStatus::FILLED], array_map(static fn ($o) => $o->getStatus(), $orders->orders()));
        self::assertSame([], $orders->positions());
        self::assertSame([['sub_2'], self::CONTEXT['connection_account_id'], 'orders'], [$orders->subscriptions(), $orders->context()->connectionAccountId, $orders->channel()]);
        self::assertSame(['AAPL'], array_map(static fn ($p) => $p->getSymbol(), $positions->positions()));
        self::assertSame([], $positions->orders());
    }

    public function testAQuoteCarriesItsInstrumentValuesAndAccountConversionOrNothing(): void
    {
        $full = MessageFactory::make(Endpoint::Market, ['type' => 'quote', 'ts' => '2027-01-01T00:00:00Z', 'subscriptions' => ['sub_1'], 'context' => ['source' => 'massive'], 'channel' => 'quotes', 'event' => null, 'occurred_at' => null, 'data' => ['quote' => ['symbol' => 'EUR/USD', 'asset_class' => 'forex', 'bid' => '1.0801', 'ask' => '1.0803', 'last' => '1.0802', 'mark' => null, 'quoted_at' => null, 'status' => 'realtime', 'source' => 'oanda', 'point_value' => '21', 'min_move' => '0.00001', 'base_min_move' => '0.5', 'account_conversion' => ['position_value' => '1.11', 'gain' => '2.22', 'loss' => '3.33']]]]);
        $none = MessageFactory::make(Endpoint::Market, ['type' => 'quote', 'ts' => '2027-01-01T00:00:00Z', 'subscriptions' => ['sub_1'], 'context' => ['source' => 'massive'], 'channel' => 'quotes', 'event' => null, 'occurred_at' => null, 'data' => ['quote' => ['symbol' => 'EUR/USD', 'asset_class' => 'forex', 'bid' => '1.0801', 'ask' => '1.0803', 'last' => '1.0802', 'mark' => null, 'quoted_at' => null, 'status' => 'realtime', 'source' => 'oanda', 'point_value' => null, 'min_move' => null, 'base_min_move' => null, 'account_conversion' => null]]]);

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
        return ['type' => 'bar', 'ts' => '2026-01-02T15:04:06Z', 'subscriptions' => ['sub_1'], 'context' => ['source' => 'massive'], 'channel' => 'bars', 'event' => null, 'occurred_at' => null, 'data' => ['bar' => $data + ['symbol' => 'EUR/USD', 'timeframe' => '1m', 'session' => 'continuous', 'time' => '2026-01-02T15:04:00Z', 'open' => '1.0801', 'high' => '1.0804', 'low' => '1.0800', 'close' => '1.0802', 'volume' => null, 'closed' => false]]];
    }

    public function testABarFrameIsTheRestBarWithItsSeries(): void
    {
        $message = MessageFactory::make(Endpoint::Market, self::bar());

        self::assertInstanceOf(BarEvent::class, $message);
        self::assertSame(['sub_1'], $message->subscriptions());
        self::assertSame('massive', $message->context()->source);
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
        foreach ([['data' => ['bar' => ['symbol' => 'AAPL']]] + self::bar(), ['data' => ['symbol' => 'AAPL']] + self::bar(), self::bar(['time' => 'soon']), self::bar(['open' => null]), self::bar(['closed' => null]), ['type' => 'bar']] as $frame) {
            $message = MessageFactory::make(Endpoint::Market, $frame);
            self::assertInstanceOf(Unknown::class, $message);
            self::assertSame($frame, $message->raw);
        }
    }

    public function testAPositionSnapshotKeepsEveryFieldUnderItsOwnName(): void
    {
        $snapshot = MessageFactory::make(Endpoint::Trading, ['type' => 'snapshot', 'ts' => '2027-01-01T00:00:00Z', 'subscriptions' => ['sub_1'], 'context' => self::CONTEXT, 'channel' => 'positions', 'seq' => 9, 'as_of' => '2027-01-01T00:00:00Z', 'reason' => 'subscribe', 'part' => 1, 'parts' => 1, 'data' => ['positions' => [['symbol' => 'ESZ7', 'asset_class' => 'futures', 'side' => 'long', 'quantity' => '1', 'average_entry_price' => '2', 'unrealized_pl' => '3', 'market_value' => '4', 'current_price' => '5', 'cost_basis' => '6', 'lastday_price' => '7', 'unrealized_intraday_pl' => '8', 'value_currency' => 'CHF', 'point_value' => '9', 'min_move' => '10', 'asset_id' => 'asset-11', 'ticker_id' => 'ticker-12', 'underlying_symbol' => 'ES', 'strike_price' => '13', 'option_type' => 'call', 'expiration_date' => '2027-03-19'], ['symbol' => 'NQZ7', 'asset_class' => 'futures', 'side' => 'long', 'quantity' => '1', 'average_entry_price' => '2', 'unrealized_pl' => null, 'market_value' => null, 'current_price' => '5', 'cost_basis' => null, 'lastday_price' => null, 'unrealized_intraday_pl' => null, 'value_currency' => null, 'point_value' => null, 'min_move' => null, 'asset_id' => null, 'ticker_id' => null, 'underlying_symbol' => 'ES', 'strike_price' => '13', 'option_type' => 'call', 'expiration_date' => '2027-03-19'], ['symbol' => 'YMZ7', 'asset_class' => 'futures', 'side' => 'long', 'quantity' => '1', 'average_entry_price' => '2', 'current_price' => '5', 'underlying_symbol' => 'ES', 'strike_price' => '13', 'option_type' => 'call', 'expiration_date' => '2027-03-19']]]]);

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
