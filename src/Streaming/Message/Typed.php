<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

use Exception;
use TradersPost\Model\Bar;
use TradersPost\Model\Order;
use TradersPost\Model\Position;
use TradersPost\ObjectSerializer;
use TypeError;

/**
 * The models of the REST API, read from the data of a frame. A frame carries the members of the REST shape, so `Order`, `Position` and `Bar` read
 * it as they read an answer: decimals stay strings, a status the SDK does not know is the enum's `UNRECOGNIZED` case, and a
 * member the model has no field for is ignored (it is still in `$message->raw`).
 *
 * @internal
 */
final class Typed
{
    /** @param array<string, mixed> $data */
    public static function order(array $data): ?Order
    {
        $model = self::read($data, Order::class);

        return $model instanceof Order ? $model : null;
    }

    /** @param array<string, mixed> $data */
    public static function position(array $data): ?Position
    {
        $model = self::read($data, Position::class);

        return $model instanceof Position ? $model : null;
    }

    /**
     * The `data` of a `bar` frame, null when it is not a whole bar (only the volume may be null).
     *
     * @param array<string, mixed> $data
     */
    public static function bar(array $data): ?StreamBar
    {
        $bar = self::read($data, Bar::class);
        $symbol = Fields::string($data, 'symbol');
        $timeframe = Fields::string($data, 'timeframe');
        $session = Fields::string($data, 'session');
        $closed = $data['closed'] ?? null;

        if (!$bar instanceof Bar || $symbol === null || $timeframe === null || $session === null || !is_bool($closed)
            || $bar->getTime() === null || $bar->getOpen() === null || $bar->getHigh() === null || $bar->getLow() === null || $bar->getClose() === null) {
            return null;
        }

        return new StreamBar($bar, $symbol, $timeframe, $session, $closed);
    }

    /**
     * @param array<string, mixed> $data
     * @param class-string         $class
     */
    private static function read(array $data, string $class): ?object
    {
        if ($data === []) {
            return null;
        }

        try {
            $model = ObjectSerializer::deserialize($data, $class);
        } catch (Exception | TypeError) {
            return null; // a frame of a shape this version does not read: `$message->raw` still has it
        }

        return is_object($model) ? $model : null;
    }
}
