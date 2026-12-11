<?php

declare(strict_types=1);

namespace PaymentVerifier\Tests\Verification;

use PaymentVerifier\Rpc\JsonRpcClient;
use PaymentVerifier\Tests\Support\FakeTransport;
use PaymentVerifier\Verification\Erc20PaymentVerifier;
use PaymentVerifier\Verification\PaymentRequest;
use PaymentVerifier\Verification\Status;
use PHPUnit\Framework\TestCase;

final class Erc20PaymentVerifierTest extends TestCase
{
    private const TX = '0x' . 'ab' . '00000000000000000000000000000000000000000000000000000000000001';
    private const TOKEN = '0x55d398326f99059ff775485246999027b3197955';
    private const SHOP = '0x1111111111111111111111111111111111111111';
    private const PAYER = '0x2222222222222222222222222222222222222222';
    private const OTHER = '0x3333333333333333333333333333333333333333';
    private const ONE_TOKEN = '1000000000000000000';

    private FakeTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
    }

    private function verifier(int $minConfirmations = 3): Erc20PaymentVerifier
    {
        return new Erc20PaymentVerifier(
            new JsonRpcClient($this->transport, ['https://rpc.test'], 1, 0, static fn () => null),
            $minConfirmations,
        );
    }

    private function request(string $amount = self::ONE_TOKEN, int $toleranceBps = 0): PaymentRequest
    {
        return new PaymentRequest(self::TX, self::TOKEN, self::SHOP, $amount, $toleranceBps);
    }

    private static function topic(string $address): string
    {
        return '0x' . str_pad(substr($address, 2), 64, '0', STR_PAD_LEFT);
    }

    private static function transferLog(string $amountHex, string $to = self::SHOP, string $token = self::TOKEN): array
    {
        return [
            'address' => $token,
            'topics' => [Erc20PaymentVerifier::TRANSFER_TOPIC, self::topic(self::PAYER), self::topic($to)],
            'data' => '0x' . str_pad($amountHex, 64, '0', STR_PAD_LEFT),
            'removed' => false,
        ];
    }

    /** @param list<array<string, mixed>> $logs */
    private function minedReceipt(array $logs, string $status = '0x1', string $block = '0x64', string $head = '0x66'): void
    {
        $this->transport
            ->result('eth_getTransactionReceipt', ['status' => $status, 'blockNumber' => $block, 'logs' => $logs])
            ->result('eth_blockNumber', $head);
    }

    public function testConfirmsExactPayment(): void
    {
        $this->minedReceipt([self::transferLog('de0b6b3a7640000')]);

        $result = $this->verifier()->verify($this->request());

        self::assertSame(Status::Confirmed, $result->status);
        self::assertSame(self::ONE_TOKEN, $result->amountReceived);
        self::assertSame(3, $result->confirmations);
        self::assertSame(self::PAYER, $result->payer);
    }

    public function testNotFoundWhenNodeHasNoTransaction(): void
    {
        $this->transport->result('eth_getTransactionReceipt', null)->result('eth_getTransactionByHash', null);

        self::assertSame(Status::NotFound, $this->verifier()->verify($this->request())->status);
    }

    public function testPendingWhenInMempool(): void
    {
        $this->transport->result('eth_getTransactionReceipt', null)->result('eth_getTransactionByHash', ['hash' => self::TX]);

        self::assertSame(Status::Pending, $this->verifier()->verify($this->request())->status);
    }

    public function testFailedWhenReverted(): void
    {
        $this->transport->result('eth_getTransactionReceipt', ['status' => '0x0', 'blockNumber' => '0x64', 'logs' => []]);

        self::assertSame(Status::Failed, $this->verifier()->verify($this->request())->status);
    }

    public function testPendingUntilEnoughConfirmations(): void
    {
        $this->minedReceipt([self::transferLog('de0b6b3a7640000')], head: '0x64');

        $result = $this->verifier(minConfirmations: 12)->verify($this->request());

        self::assertSame(Status::Pending, $result->status);
        self::assertSame(1, $result->confirmations);
    }

    public function testMismatchWhenPaidToSomeoneElse(): void
    {
        $this->minedReceipt([self::transferLog('de0b6b3a7640000', to: self::OTHER)]);

        self::assertSame(Status::Mismatch, $this->verifier()->verify($this->request())->status);
    }

    public function testMismatchWhenDifferentTokenWasSent(): void
    {
        // Same recipient and amount, but emitted by a look-alike token contract.
        $this->minedReceipt([self::transferLog('de0b6b3a7640000', token: self::OTHER)]);

        self::assertSame(Status::Mismatch, $this->verifier()->verify($this->request())->status);
    }

    public function testMismatchWhenUnderpaid(): void
    {
        $this->minedReceipt([self::transferLog('6f05b59d3b20000')]); // 0.5 token

        $result = $this->verifier()->verify($this->request());

        self::assertSame(Status::Mismatch, $result->status);
        self::assertStringContainsString('Underpaid', $result->reason);
    }

    public function testToleranceAcceptsSmallShortfall(): void
    {
        // 0.995 token against 1 token expected with 1% tolerance (e.g. fee-on-transfer token).
        $this->minedReceipt([self::transferLog('dcef33a6f838000')]);

        self::assertSame(Status::Confirmed, $this->verifier()->verify($this->request(toleranceBps: 100))->status);
    }

    public function testToleranceBoundaryIsInclusiveAndStrictBelowIt(): void
    {
        $this->minedReceipt([self::transferLog('dbd2fc137a30000')]); // 0.99 token exactly
        self::assertSame(Status::Confirmed, $this->verifier()->verify($this->request(toleranceBps: 100))->status);

        $this->minedReceipt([self::transferLog('dbd2fc137a2ffff')]); // 1 wei less
        self::assertSame(Status::Mismatch, $this->verifier()->verify($this->request(toleranceBps: 100))->status);
    }

    public function testSumsMultipleTransfersToRecipientInOneTransaction(): void
    {
        $this->minedReceipt([self::transferLog('6f05b59d3b20000'), self::transferLog('6f05b59d3b20000')]);

        $result = $this->verifier()->verify($this->request());

        self::assertSame(Status::Confirmed, $result->status);
        self::assertSame(self::ONE_TOKEN, $result->amountReceived);
    }

    public function testIgnoresRemovedLogsFromReorgs(): void
    {
        $log = self::transferLog('de0b6b3a7640000');
        $log['removed'] = true;
        $this->minedReceipt([$log]);

        self::assertSame(Status::Mismatch, $this->verifier()->verify($this->request())->status);
    }

    public function testAddressComparisonIsCaseInsensitive(): void
    {
        $log = self::transferLog('de0b6b3a7640000');
        $log['address'] = '0x55d398326F99059fF775485246999027B3197955'; // checksummed form
        $this->minedReceipt([$log]);

        self::assertSame(Status::Confirmed, $this->verifier()->verify($this->request())->status);
    }
}
