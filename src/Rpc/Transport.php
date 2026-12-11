<?php

declare(strict_types=1);

namespace PaymentVerifier\Rpc;

interface Transport
{
    /**
     * Send a JSON body to an endpoint and return the decoded JSON response.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     * @throws TransportException on network errors, timeouts and non-2xx responses
     */
    public function post(string $endpoint, array $payload): array;
}
