<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

use TradersPost\Model\Bar;

/**
 * The bar of a `bar` frame: the `Bar` that `bars()->list()` returns (decimals are strings, `getVolume()` may be null), with the series it
 * belongs to and whether it is over.
 */
final class StreamBar extends Bar
{
    /**
     * @param string $timeframe as the server sent it: a value of `BarTimeframe`, or one this SDK does not know
     * @param string $session   `regular` or `extended` for stocks, `continuous` for every other market
     * @param bool   $closed    false while the bar is forming
     */
    public function __construct(
        Bar $bar,
        public readonly string $symbol,
        public readonly string $timeframe,
        public readonly string $session,
        public readonly bool $closed,
    ) {
        parent::__construct($bar->getTime(), $bar->getOpen(), $bar->getHigh(), $bar->getLow(), $bar->getClose());
        $this->setVolume($bar->getVolume()); // a null set here is written to JSON, one given to the constructor is not
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['symbol' => $this->symbol, 'timeframe' => $this->timeframe, 'session' => $this->session] + (array) parent::jsonSerialize() + ['closed' => $this->closed];
    }

    public function __toString(): string
    {
        return json_encode($this, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }
}
