<?php

declare(strict_types=1);

namespace PaymentVerifier\Rpc;

use RuntimeException;
use Throwable;

final class AllEndpointsFailed extends RuntimeException
{
    public function __construct(string $method, ?Throwable $last)
    {
        parent::__construct("All RPC endpoints failed for {$method}", 0, $last);
    }
}
