<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

use TradersPost\Model\Order;

/**
 * An order changed: the complete order after the change. Its `event()` is `created`, `updated`, `partially_filled`, `filled`, `canceled`,
 * `rejected`, `expired` or `replaced` (a new value reads as it is).
 */
final class OrderEvent extends ContextMessage
{
    /** Rises by one for each account and channel on a socket; a gap means a missed event: the stream does not resync by itself. */
    public function seq(): ?int
    {
        return Fields::int($this->raw, 'seq');
    }

    /** The broker's id of the order. */
    public function orderId(): ?string
    {
        return Fields::string($this->order(), 'id');
    }

    /**
     * The order, in the shape REST uses.
     *
     * @return array<string, mixed>
     */
    public function order(): array
    {
        return Fields::map($this->data(), 'order');
    }

    /** The order as the model `orders()->get()` returns (`getStatus()` is an `OrderStatus`), or null for a frame of another shape. */
    public function toOrder(): ?Order
    {
        return Typed::order($this->order());
    }

    /**
     * The execution that caused the change, null when it filled nothing.
     *
     * @return array<string, mixed>|null
     */
    public function fill(): ?array
    {
        $fill = Fields::map($this->data(), 'fill');

        return $fill === [] ? null : $fill;
    }
}
