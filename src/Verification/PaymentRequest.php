<?php

declare(strict_types=1);

namespace PaymentVerifier\Verification;

use InvalidArgumentException;
use PaymentVerifier\Math\Uint256;

/** What the caller expects to have been paid, in token base units (e.g. wei for 18 decimals). */
final readonly class PaymentRequest
{
    public string $txHash;
    public string $tokenContract;
    public string $recipient;
    public string $expectedAmount;

    public function __construct(
        string $txHash,
        string $tokenContract,
        string $recipient,
        string $expectedAmount,
        public int $toleranceBps = 0,
    ) {
        if (!preg_match('/^0x[0-9a-fA-F]{64}$/', $txHash)) {
            throw new InvalidArgumentException('txHash must be 0x followed by 64 hex characters');
        }
        foreach (['tokenContract' => $tokenContract, 'recipient' => $recipient] as $field => $address) {
            if (!preg_match('/^0x[0-9a-fA-F]{40}$/', $address)) {
                throw new InvalidArgumentException("{$field} must be a 0x-prefixed 20-byte address");
            }
        }
        if ($toleranceBps < 0 || $toleranceBps > 10_000) {
            throw new InvalidArgumentException('toleranceBps must be between 0 and 10000');
        }

        $this->txHash = strtolower($txHash);
        $this->tokenContract = strtolower($tokenContract);
        $this->recipient = strtolower($recipient);
        $this->expectedAmount = Uint256::assertDecimal($expectedAmount);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        foreach (['tx_hash', 'token', 'recipient', 'amount'] as $key) {
            if (!isset($data[$key]) || !is_string($data[$key])) {
                throw new InvalidArgumentException("Missing or non-string field: {$key}");
            }
        }
        $tolerance = $data['tolerance_bps'] ?? 0;
        if (!is_int($tolerance)) {
            throw new InvalidArgumentException('tolerance_bps must be an integer');
        }

        return new self($data['tx_hash'], $data['token'], $data['recipient'], $data['amount'], $tolerance);
    }
}
