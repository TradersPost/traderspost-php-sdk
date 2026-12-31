<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

use TradersPost\Model\PositionSide;

/**
 * What a `position` frame says about one position: not the REST `Position` (it has no profit or loss and no market value, and its entry price
 * may be null) but the position after the change, with `closed` true when it is gone. The quantity of a short is negative. A side this version
 * does not know is `PositionSide::UNRECOGNIZED` (`$message->position()['side']` has the text).
 */
final class PositionChange
{
    public function __construct(
        public readonly string $symbol,
        public readonly ?string $assetClass,
        public readonly PositionSide $side,
        public readonly string $quantity,
        public readonly bool $closed,
        public readonly ?string $averageEntryPrice,
    ) {
    }

    /**
     * @param array<string, mixed> $data the `position` of a `position` frame
     *
     * @internal
     */
    public static function fromArray(array $data): ?self
    {
        $symbol = Fields::string($data, 'symbol');
        $quantity = Fields::string($data, 'quantity');
        $side = Fields::string($data, 'side');

        if ($symbol === null || $quantity === null || $side === null) {
            return null; // a frame of a shape this version does not read: `$message->raw` still has it
        }

        return new self($symbol, Fields::string($data, 'asset_class'), PositionSide::tryFrom($side) ?? PositionSide::UNRECOGNIZED, $quantity, ($data['closed'] ?? false) === true, Fields::string($data, 'average_entry_price'));
    }
}
