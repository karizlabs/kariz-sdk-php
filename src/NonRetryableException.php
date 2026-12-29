<?php

declare(strict_types=1);

namespace Kariz;

/** Throw from a handler to send the message to dead letters at once. */
class NonRetryableException extends \RuntimeException
{
}
