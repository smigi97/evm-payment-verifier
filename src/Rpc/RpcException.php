<?php

declare(strict_types=1);

namespace PaymentVerifier\Rpc;

use RuntimeException;

/** A JSON-RPC error object returned by the node. */
final class RpcException extends RuntimeException
{
    /**
     * Error codes that mean "your request is wrong", not "the node is struggling".
     * Retrying them only burns rate limit and delays the real error.
     */
    private const NON_RETRYABLE = [
        -32700, // parse error
        -32600, // invalid request
        -32601, // method not found
        -32602, // invalid params
        3,      // execution reverted
    ];

    public static function fromError(array $error): self
    {
        return new self((string) ($error['message'] ?? 'Unknown JSON-RPC error'), (int) ($error['code'] ?? 0));
    }

    public function isRetryable(): bool
    {
        return !in_array($this->getCode(), self::NON_RETRYABLE, true);
    }
}
