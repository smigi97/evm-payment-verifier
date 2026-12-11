<?php

declare(strict_types=1);

namespace PaymentVerifier\Tests\Support;

use PaymentVerifier\Rpc\Transport;
use PaymentVerifier\Rpc\TransportException;

/**
 * Scripted transport. Queue responses per method; a queued TransportException is thrown.
 */
final class FakeTransport implements Transport
{
    /** @var array<string, list<array<string, mixed>|TransportException>> */
    private array $queues = [];

    /** @var list<array{endpoint: string, method: string}> */
    public array $calls = [];

    public function queue(string $method, array|TransportException ...$responses): self
    {
        foreach ($responses as $response) {
            $this->queues[$method][] = $response;
        }

        return $this;
    }

    public function result(string $method, mixed $result): self
    {
        return $this->queue($method, ['jsonrpc' => '2.0', 'id' => 1, 'result' => $result]);
    }

    public function post(string $endpoint, array $payload): array
    {
        $method = $payload['method'];
        $this->calls[] = ['endpoint' => $endpoint, 'method' => $method];

        if (empty($this->queues[$method])) {
            throw new \LogicException("No scripted response left for {$method}");
        }

        $next = array_shift($this->queues[$method]);
        if ($next instanceof TransportException) {
            throw $next;
        }

        return $next;
    }
}
