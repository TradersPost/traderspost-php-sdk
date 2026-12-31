<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

/** An event of one broker account, market data feed or TradersPost account: every one but `access.changed`. */
abstract class ContextMessage extends EventMessage
{
    /** Whose the event is. */
    public function context(): StreamContext
    {
        return parent::context() ?? new StreamContext();
    }
}
