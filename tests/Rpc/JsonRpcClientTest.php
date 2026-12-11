<?php

declare(strict_types=1);

namespace PaymentVerifier\Tests\Rpc;

use PaymentVerifier\Rpc\AllEndpointsFailed;
use PaymentVerifier\Rpc\JsonRpcClient;
use PaymentVerifier\Rpc\RpcException;
use PaymentVerifier\Rpc\TransportException;
use PaymentVerifier\Tests\Support\FakeTransport;
use PHPUnit\Framework\TestCase;

final class JsonRpcClientTest extends TestCase
{
    /** @var list<int> */
    private array $sleeps = [];

    private function client(FakeTransport $transport, array $endpoints = ['https://a', 'https://b'], int $attempts = 3): JsonRpcClient
    {
        return new JsonRpcClient($transport, $endpoints, $attempts, 100, function (int $ms): void {
            $this->sleeps[] = $ms;
        });
    }

    public function testReturnsResult(): void
    {
        $transport = (new FakeTransport())->result('eth_blockNumber', '0x10');

        self::assertSame('0x10', $this->client($transport)->call('eth_blockNumber'));
    }

    public function testRetriesTransportErrorsWithExponentialBackoff(): void
    {
        $transport = (new FakeTransport())
            ->queue('eth_blockNumber', new TransportException('timeout'), new TransportException('timeout'))
            ->result('eth_blockNumber', '0x10');

        self::assertSame('0x10', $this->client($transport)->call('eth_blockNumber'));
        self::assertSame([100, 200], $this->sleeps);
        self::assertSame(['https://a', 'https://a', 'https://a'], array_column($transport->calls, 'endpoint'));
    }

    public function testFallsBackToNextEndpointAfterExhaustingRetries(): void
    {
        $transport = (new FakeTransport())
            ->queue('eth_blockNumber', new TransportException('down'), new TransportException('down'))
            ->result('eth_blockNumber', '0x10');

        self::assertSame('0x10', $this->client($transport, attempts: 2)->call('eth_blockNumber'));
        self::assertSame(['https://a', 'https://a', 'https://b'], array_column($transport->calls, 'endpoint'));
    }

    public function testRetryableRpcErrorIsRetried(): void
    {
        $transport = (new FakeTransport())
            ->queue('eth_blockNumber', ['error' => ['code' => -32005, 'message' => 'rate limited']])
            ->result('eth_blockNumber', '0x10');

        self::assertSame('0x10', $this->client($transport)->call('eth_blockNumber'));
    }

    public function testNonRetryableRpcErrorShortCircuits(): void
    {
        $transport = (new FakeTransport())
            ->queue('eth_getTransactionReceipt', ['error' => ['code' => -32602, 'message' => 'invalid argument']]);

        try {
            $this->client($transport)->call('eth_getTransactionReceipt', ['0xbad']);
            self::fail('Expected RpcException');
        } catch (RpcException $e) {
            self::assertSame(-32602, $e->getCode());
        }
        self::assertCount(1, $transport->calls);
        self::assertSame([], $this->sleeps);
    }

    public function testThrowsWhenEveryEndpointFails(): void
    {
        $transport = (new FakeTransport())
            ->queue('eth_blockNumber', ...array_fill(0, 4, new TransportException('down')));

        $this->expectException(AllEndpointsFailed::class);
        $this->client($transport, attempts: 2)->call('eth_blockNumber');
    }

    public function testResponseWithoutResultIsTreatedAsTransportFailure(): void
    {
        $transport = (new FakeTransport())
            ->queue('eth_blockNumber', ['jsonrpc' => '2.0', 'id' => 1])
            ->result('eth_blockNumber', '0x1');

        self::assertSame('0x1', $this->client($transport)->call('eth_blockNumber'));
    }
}
