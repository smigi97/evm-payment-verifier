<?php

declare(strict_types=1);

namespace PaymentVerifier\Rpc;

use RuntimeException;

/** Network-level failure: always worth retrying or trying another endpoint. */
final class TransportException extends RuntimeException
{
}
