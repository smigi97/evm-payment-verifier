<?php

declare(strict_types=1);

namespace PaymentVerifier\Tests\Verification;

use InvalidArgumentException;
use PaymentVerifier\Verification\PaymentRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentRequestTest extends TestCase
{
    private const VALID = [
        'tx_hash' => '0x' . 'a1' . '00000000000000000000000000000000000000000000000000000000000000',
        'token' => '0x55d398326f99059ff775485246999027b3197955',
        'recipient' => '0x1111111111111111111111111111111111111111',
        'amount' => '1000',
    ];

    public function testNormalisesToLowercase(): void
    {
        $request = PaymentRequest::fromArray(['token' => '0x55D398326F99059FF775485246999027B3197955'] + self::VALID);

        self::assertSame('0x55d398326f99059ff775485246999027b3197955', $request->tokenContract);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidPayloads(): iterable
    {
        yield 'short hash' => [['tx_hash' => '0x1234'] + self::VALID];
        yield 'bad address' => [['recipient' => '0xnothex'] + self::VALID];
        yield 'decimal amount' => [['amount' => '1.5'] + self::VALID];
        yield 'numeric amount' => [['amount' => 1000] + self::VALID];
        yield 'tolerance too large' => [['tolerance_bps' => 10_001] + self::VALID];
        yield 'missing field' => [array_diff_key(self::VALID, ['token' => true])];
    }

    /** @param array<string, mixed> $payload */
    #[DataProvider('invalidPayloads')]
    public function testRejectsInvalidInput(array $payload): void
    {
        $this->expectException(InvalidArgumentException::class);
        PaymentRequest::fromArray($payload);
    }
}
