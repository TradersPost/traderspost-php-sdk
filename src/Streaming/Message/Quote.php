<?php

declare(strict_types=1);

namespace TradersPost\Streaming\Message;

/** The latest quote of a symbol. Prices are decimal strings: keep them as strings or use a decimal library, not float. */
final class Quote extends ContextMessage
{
    /**
     * The members of the quote (`symbol`, `asset_class`, `bid`, `ask`, `last`, `mark`, `quoted_at`, `status`, `source`,
     * `point_value`, `min_move`, `base_min_move`, `account_conversion`).
     *
     * @return array<string, mixed>
     */
    public function quote(): array
    {
        return Fields::map($this->data(), 'quote');
    }

    public function symbol(): ?string
    {
        return Fields::string($this->quote(), 'symbol');
    }

    public function bid(): ?string
    {
        return Fields::string($this->quote(), 'bid');
    }

    public function ask(): ?string
    {
        return Fields::string($this->quote(), 'ask');
    }

    public function last(): ?string
    {
        return Fields::string($this->quote(), 'last');
    }

    public function mark(): ?string
    {
        return Fields::string($this->quote(), 'mark');
    }

    /** `realtime`, `delayed`, `unknown` or `not_found`, as the broker says. */
    public function status(): ?string
    {
        return Fields::string($this->quote(), 'status');
    }

    /** The value of a price move of 1 for one unit, null when not known. */
    public function pointValue(): ?string
    {
        return Fields::string($this->quote(), 'point_value');
    }

    /** The smallest price increment of the symbol, null when not known. */
    public function minMove(): ?string
    {
        return Fields::string($this->quote(), 'min_move');
    }

    /** The smallest quantity increment, null when not known. */
    public function baseMinMove(): ?string
    {
        return Fields::string($this->quote(), 'base_min_move');
    }

    /**
     * For a forex pair, `position_value`, `gain` and `loss` into the account's currency; empty when the broker sends none.
     *
     * @return array<string, mixed>
     */
    public function accountConversion(): array
    {
        return Fields::map($this->quote(), 'account_conversion');
    }
}
