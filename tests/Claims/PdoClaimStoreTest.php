<?php

declare(strict_types=1);

namespace PaymentVerifier\Tests\Claims;

use PaymentVerifier\Claims\PdoClaimStore;
use PDO;
use PHPUnit\Framework\TestCase;

final class PdoClaimStoreTest extends TestCase
{
    private PdoClaimStore $store;

    protected function setUp(): void
    {
        $this->store = new PdoClaimStore(new PDO('sqlite::memory:'));
        $this->store->migrate();
    }

    public function testFirstClaimWinsAndSecondIsRejected(): void
    {
        $hash = '0x' . str_repeat('a', 64);

        self::assertTrue($this->store->claim('56', $hash, 'order-1'));
        self::assertFalse($this->store->claim('56', $hash, 'order-2'));
    }

    public function testHashIsCaseInsensitive(): void
    {
        self::assertTrue($this->store->claim('56', '0x' . str_repeat('a', 64), 'order-1'));
        self::assertFalse($this->store->claim('56', '0x' . str_repeat('A', 64), 'order-2'));
    }

    public function testSameHashOnDifferentChainIsIndependent(): void
    {
        $hash = '0x' . str_repeat('b', 64);

        self::assertTrue($this->store->claim('1', $hash, 'order-1'));
        self::assertTrue($this->store->claim('56', $hash, 'order-2'));
    }
}
