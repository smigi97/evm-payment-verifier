<?php

declare(strict_types=1);

namespace PaymentVerifier\Rpc;

use Closure;
use InvalidArgumentException;
use Throwable;

/**
 * JSON-RPC client with per-endpoint retries and ordered fallback endpoints.
 *
 * - Transport errors and retryable RPC errors are retried with exponential backoff,
 *   then the next endpoint is tried.
 * - Non-retryable RPC errors (bad params, unknown method) short-circuit immediately:
 *   another endpoint would give the same answer.
 */
final class JsonRpcClient
{
    private int $nextId = 1;

    /** @var Closure(int): void */
    private Closure $sleep;

    /**
     * @param list<string> $endpoints in order of preference
     * @param (Closure(int): void)|null $sleep receives milliseconds; injectable so tests don't wait
     */
    public function __construct(
        private readonly Transport $transport,
        private readonly array $endpoints,
        private readonly int $attemptsPerEndpoint = 3,
        private readonly int $baseDelayMs = 200,
        ?Closure $sleep = null,
    ) {
        if ($endpoints === []) {
            throw new InvalidArgumentException('At least one RPC endpoint is required');
        }
        if ($attemptsPerEndpoint < 1) {
            throw new InvalidArgumentException('attemptsPerEndpoint must be >= 1');
        }
        $this->sleep = $sleep ?? static fn (int $ms) => usleep($ms * 1000);
    }

    /**
     * @param list<mixed> $params
     */
    public function call(string $method, array $params = []): mixed
    {
        $last = null;

        foreach ($this->endpoints as $endpoint) {
            for ($attempt = 1; $attempt <= $this->attemptsPerEndpoint; $attempt++) {
                try {
                    return $this->send($endpoint, $method, $params);
                } catch (RpcException $e) {
                    if (!$e->isRetryable()) {
                        throw $e;
                    }
                    $last = $e;
                } catch (TransportException $e) {
                    $last = $e;
                }

                if ($attempt < $this->attemptsPerEndpoint) {
                    ($this->sleep)($this->baseDelayMs * (2 ** ($attempt - 1)));
                }
            }
        }

        throw new AllEndpointsFailed($method, $last);
    }

    /** @param list<mixed> $params */
    private function send(string $endpoint, string $method, array $params): mixed
    {
        $response = $this->transport->post($endpoint, [
            'jsonrpc' => '2.0',
            'id' => $this->nextId++,
            'method' => $method,
            'params' => $params,
        ]);

        if (isset($response['error']) && is_array($response['error'])) {
            throw RpcException::fromError($response['error']);
        }
        if (!array_key_exists('result', $response)) {
            throw new TransportException('RPC response has neither result nor error');
        }

        return $response['result'];
    }
}
