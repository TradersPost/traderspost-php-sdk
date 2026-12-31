<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

/** The accounts the credential may stream changed. It is about the whole connection: `subscriptions()` is empty and `context()` null. */
final class AccessChanged extends EventMessage
{
    /**
     * The accounts it may stream from here on.
     *
     * @return list<array<string, mixed>>
     */
    public function added(): array
    {
        return Fields::maps($this->access(), 'added');
    }

    /**
     * The accounts it may no longer stream, each with its `reason`.
     *
     * @return list<array<string, mixed>>
     */
    public function removed(): array
    {
        return Fields::maps($this->access(), 'removed');
    }

    /** A hash of what the credential may stream: compare it for equality only. */
    public function grantVersion(): ?int
    {
        return Fields::int($this->access(), 'grant_version');
    }

    /** @return array<string, mixed> */
    private function access(): array
    {
        return Fields::map($this->data(), 'access');
    }
}
