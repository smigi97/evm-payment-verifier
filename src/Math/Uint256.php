<?php

declare(strict_types=1);

namespace PaymentVerifier\Math;

use InvalidArgumentException;

/**
 * Minimal arbitrary-precision unsigned integer helpers on decimal strings.
 *
 * Token amounts are uint256 and overflow PHP's int (and lose precision as float).
 * bcmath/gmp would do this, but neither is guaranteed on every PHP install, and
 * the verifier only needs four operations, so they are implemented here and tested.
 */
final class Uint256
{
    public static function fromHex(string $hex): string
    {
        $hex = strtolower($hex);
        if (str_starts_with($hex, '0x')) {
            $hex = substr($hex, 2);
        }
        if ($hex === '') {
            return '0';
        }
        if (!ctype_xdigit($hex)) {
            throw new InvalidArgumentException("Not a hex number: {$hex}");
        }
        if (strlen($hex) > 64) {
            throw new InvalidArgumentException('Value exceeds 256 bits');
        }

        $decimal = '0';
        foreach (str_split($hex) as $digit) {
            $decimal = self::addSmall(self::mulSmall($decimal, 16), hexdec($digit));
        }

        return $decimal;
    }

    public static function assertDecimal(string $value): string
    {
        if ($value === '' || !ctype_digit($value)) {
            throw new InvalidArgumentException("Not an unsigned decimal integer: {$value}");
        }

        return self::normalize($value);
    }

    /** @return int -1, 0 or 1 */
    public static function compare(string $a, string $b): int
    {
        $a = self::normalize($a);
        $b = self::normalize($b);

        return strlen($a) <=> strlen($b) ?: strcmp($a, $b) <=> 0;
    }

    public static function mulSmall(string $value, int $factor): string
    {
        if ($factor < 0) {
            throw new InvalidArgumentException('Factor must be non-negative');
        }
        if ($factor === 0 || $value === '0') {
            return '0';
        }

        $result = '';
        $carry = 0;
        for ($i = strlen($value) - 1; $i >= 0; $i--) {
            $product = ((int) $value[$i]) * $factor + $carry;
            $result = ($product % 10) . $result;
            $carry = intdiv($product, 10);
        }
        if ($carry > 0) {
            $result = $carry . $result;
        }

        return self::normalize($result);
    }

    public static function addSmall(string $value, int $addend): string
    {
        $result = '';
        $carry = $addend;
        for ($i = strlen($value) - 1; $i >= 0; $i--) {
            $sum = ((int) $value[$i]) + $carry;
            $result = ($sum % 10) . $result;
            $carry = intdiv($sum, 10);
        }
        if ($carry > 0) {
            $result = $carry . $result;
        }

        return self::normalize($result);
    }

    public static function add(string $a, string $b): string
    {
        $width = max(strlen($a), strlen($b));
        $a = str_pad($a, $width, '0', STR_PAD_LEFT);
        $b = str_pad($b, $width, '0', STR_PAD_LEFT);
        $result = '';
        $carry = 0;
        for ($i = $width - 1; $i >= 0; $i--) {
            $sum = (int) $a[$i] + (int) $b[$i] + $carry;
            $result = ($sum % 10) . $result;
            $carry = intdiv($sum, 10);
        }

        return self::normalize(($carry > 0 ? '1' : '') . $result);
    }

    private static function normalize(string $value): string
    {
        $trimmed = ltrim($value, '0');

        return $trimmed === '' ? '0' : $trimmed;
    }
}
