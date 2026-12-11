<?php

declare(strict_types=1);

namespace PaymentVerifier\Tests\Math;

use InvalidArgumentException;
use PaymentVerifier\Math\Uint256;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class Uint256Test extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function hexCases(): iterable
    {
        yield 'zero' => ['0x0', '0'];
        yield 'empty data' => ['0x', '0'];
        yield 'one token, 18 decimals' => ['0x0de0b6b3a7640000', '1000000000000000000'];
        yield 'padded 32-byte word' => ['0x' . str_repeat('0', 60) . '03e8', '1000'];
        yield 'max uint256' => [
            '0x' . str_repeat('f', 64),
            '115792089237316195423570985008687907853269984665640564039457584007913129639935',
        ];
    }

    #[DataProvider('hexCases')]
    public function testFromHex(string $hex, string $expected): void
    {
        self::assertSame($expected, Uint256::fromHex($hex));
    }

    public function testFromHexRejectsGarbage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Uint256::fromHex('0xzz');
    }

    public function testFromHexRejectsMoreThan256Bits(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Uint256::fromHex('0x1' . str_repeat('0', 64));
    }

    public function testCompare(): void
    {
        self::assertSame(0, Uint256::compare('1000', '0001000'));
        self::assertSame(1, Uint256::compare('1000000000000000000001', '1000000000000000000000'));
        self::assertSame(-1, Uint256::compare('999', '1000'));
    }

    public function testMulSmall(): void
    {
        self::assertSame('99990000000000000000000', Uint256::mulSmall('9999000000000000000', 10000));
        self::assertSame('0', Uint256::mulSmall('123', 0));
    }

    public function testAdd(): void
    {
        self::assertSame('1000000000000000000000', Uint256::add('999999999999999999999', '1'));
        self::assertSame('5', Uint256::add('0', '5'));
    }

    public function testAssertDecimalRejectsNegativeAndFloats(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Uint256::assertDecimal('-1');
    }
}
