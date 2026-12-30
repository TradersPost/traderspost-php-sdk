<?php

declare(strict_types=1);

namespace TradersPost\Streaming;

/** The three WebSocket endpoints: market data (quotes and bars), trading (orders and positions) and app events (signals and trades). Each has its own socket, session ticket and loop. */
enum Endpoint: string
{
    case Market = 'market';
    case Trading = 'trading';
    case Events = 'events';
}
