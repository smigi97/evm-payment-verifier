<?php

declare(strict_types=1);

namespace PaymentVerifier\Rpc;

use JsonException;

final class CurlTransport implements Transport
{
    public function __construct(private readonly int $timeoutSeconds = 10)
    {
    }

    public function post(string $endpoint, array $payload): array
    {
        $handle = curl_init($endpoint);
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => min(5, $this->timeoutSeconds),
        ]);

        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($body === false) {
            throw new TransportException("Request to RPC endpoint failed: {$error}");
        }
        if ($status < 200 || $status >= 300) {
            throw new TransportException("RPC endpoint answered HTTP {$status}");
        }

        try {
            $decoded = json_decode((string) $body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new TransportException('RPC endpoint returned invalid JSON', 0, $e);
        }

        if (!is_array($decoded)) {
            throw new TransportException('RPC endpoint returned a non-object response');
        }

        return $decoded;
    }
}
