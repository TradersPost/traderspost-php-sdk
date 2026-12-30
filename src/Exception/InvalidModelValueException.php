<?php

declare(strict_types=1);

namespace TradersPost\Exception;

/** A model was given a value the API does not accept (a decimal that is not one, a symbol that is too long): nothing was sent. */
class InvalidModelValueException extends InvalidArgumentException
{
}
