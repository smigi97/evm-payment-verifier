<?php

declare(strict_types=1);

namespace PaymentVerifier\Tests\Http;

use PaymentVerifier\Claims\PdoClaimStore;
use PaymentVerifier\Http\Api;
use PaymentVerifier\PaymentService;
use PaymentVerifier\Rpc\JsonRpcClient;
use PaymentVerifier\Rpc\TransportException;
use PaymentVerifier\Tests\Support\FakeTransport;
use PaymentVerifier\Verification\Erc20PaymentVerifier;
use PDO;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    private const TX = '0xcc00000000000000000000000000000000000000000000000000000000000001';
    private const TOKEN = '0x55d398326f99059ff775485246999027b3197955';
    private const SHOP = '0x1111111111111111111111111111111111111111';

    private FakeTransport $transport;
    private Api $api;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $claims = new PdoClaimStore(new PDO('sqlite::memory:'));
        $claims->migrate();

        $this->api = new Api(new PaymentService(
            new Erc20PaymentVerifier(new JsonRpcClient($this->transport, ['https://rpc.test'], 1, 0, static fn () => null), 1),
            $claims,
            '56',
        ));
    }

    private function body(string $order = 'order-1'): string
    {
        return json_encode([
            'tx_hash' => self::TX,
            'token' => self::TOKEN,
            'recipient' => self::SHOP,
            'amount' => '1000',
            'order_reference' => $order,
        ], JSON_THROW_ON_ERROR);
    }

    private function scriptConfirmedPayment(): void
    {
        $this->transport
            ->result('eth_getTransactionReceipt', [
                'status' => '0x1',
                'blockNumber' => '0x10',
                'logs' => [[
                    'address' => self::TOKEN,
                    'topics' => [
                        Erc20PaymentVerifier::TRANSFER_TOPIC,
                        '0x' . str_repeat('0', 24) . str_repeat('2', 40),
                        '0x' . str_repeat('0', 24) . substr(self::SHOP, 2),
                    ],
                    'data' => '0x' . str_pad('3e8', 64, '0', STR_PAD_LEFT),
                ]],
            ])
            ->result('eth_blockNumber', '0x10');
    }

    public function testHealth(): void
    {
        self::assertSame(200, $this->api->handle('GET', '/health', '')->status);
    }

    public function testConfirmedPaymentReturns200(): void
    {
        $this->scriptConfirmedPayment();

        $response = $this->api->handle('POST', '/payments/verify', $this->body());

        self::assertSame(200, $response->status);
        self::assertSame('confirmed', $response->body['status']);
        self::assertSame('1000', $response->body['amount_received']);
    }

    public function testReplayedHashReturns409(): void
    {
        $this->scriptConfirmedPayment();
        $this->api->handle('POST', '/payments/verify', $this->body('order-1'));

        $this->scriptConfirmedPayment();
        $response = $this->api->handle('POST', '/payments/verify', $this->body('order-2'));

        self::assertSame(409, $response->status);
        self::assertSame('already_claimed', $response->body['status']);
    }

    public function testPendingDoesNotConsumeTheHash(): void
    {
        $this->transport->result('eth_getTransactionReceipt', null)->result('eth_getTransactionByHash', ['hash' => self::TX]);
        self::assertSame(202, $this->api->handle('POST', '/payments/verify', $this->body())->status);

        $this->scriptConfirmedPayment();
        self::assertSame(200, $this->api->handle('POST', '/payments/verify', $this->body())->status);
    }

    public function testRpcOutageIs503NotARejection(): void
    {
        $this->transport->queue('eth_getTransactionReceipt', new TransportException('down'));

        self::assertSame(503, $this->api->handle('POST', '/payments/verify', $this->body())->status);
    }

    public function testValidationErrors(): void
    {
        self::assertSame(400, $this->api->handle('POST', '/payments/verify', '{nope')->status);
        self::assertSame(422, $this->api->handle('POST', '/payments/verify', '{"tx_hash":"0x1"}')->status);
        self::assertSame(404, $this->api->handle('GET', '/nope', '')->status);
    }
}
