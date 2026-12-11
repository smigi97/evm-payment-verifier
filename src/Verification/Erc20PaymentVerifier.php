<?php

declare(strict_types=1);

namespace PaymentVerifier\Verification;

use PaymentVerifier\Math\Uint256;
use PaymentVerifier\Rpc\JsonRpcClient;

/**
 * Checks that a transaction really is the ERC-20 / BEP-20 payment a user claims it is.
 *
 * The only source of truth is the receipt's Transfer logs. The transaction's `to` and
 * `input` fields are deliberately ignored: a payment can arrive through a router or
 * multisig, and calldata can claim anything without the token contract agreeing.
 */
final class Erc20PaymentVerifier
{
    /** keccak256("Transfer(address,address,uint256)") */
    public const TRANSFER_TOPIC = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';

    public function __construct(
        private readonly JsonRpcClient $rpc,
        private readonly int $minConfirmations = 12,
    ) {
    }

    public function verify(PaymentRequest $request): VerificationResult
    {
        $receipt = $this->rpc->call('eth_getTransactionReceipt', [$request->txHash]);

        if ($receipt === null) {
            $tx = $this->rpc->call('eth_getTransactionByHash', [$request->txHash]);

            return $tx === null
                ? new VerificationResult(Status::NotFound, 'Transaction not found on this chain')
                : new VerificationResult(Status::Pending, 'Transaction is not mined yet', confirmations: 0);
        }

        if (($receipt['status'] ?? null) !== '0x1') {
            return new VerificationResult(Status::Failed, 'Transaction reverted');
        }

        $head = hexdec($this->rpc->call('eth_blockNumber'));
        $confirmations = max(0, $head - hexdec($receipt['blockNumber']) + 1);

        [$received, $payer] = $this->sumTransfersTo($receipt['logs'] ?? [], $request);

        if ($received === null) {
            return new VerificationResult(
                Status::Mismatch,
                'No Transfer of this token to the recipient in this transaction',
                confirmations: $confirmations,
            );
        }

        if (!$this->isEnough($received, $request)) {
            return new VerificationResult(
                Status::Mismatch,
                "Underpaid: received {$received}, expected {$request->expectedAmount}",
                $received,
                $confirmations,
                $payer,
            );
        }

        if ($confirmations < $this->minConfirmations) {
            return new VerificationResult(
                Status::Pending,
                "Waiting for confirmations ({$confirmations}/{$this->minConfirmations})",
                $received,
                $confirmations,
                $payer,
            );
        }

        return new VerificationResult(Status::Confirmed, 'Payment confirmed', $received, $confirmations, $payer);
    }

    /**
     * @param list<array<string, mixed>> $logs
     * @return array{0: ?string, 1: ?string} total amount (null if no matching log), first payer
     */
    private function sumTransfersTo(array $logs, PaymentRequest $request): array
    {
        $recipientTopic = '0x' . str_pad(substr($request->recipient, 2), 64, '0', STR_PAD_LEFT);
        $total = null;
        $payer = null;

        foreach ($logs as $log) {
            $topics = array_map('strtolower', $log['topics'] ?? []);
            if (
                ($log['removed'] ?? false) === true
                || strtolower($log['address'] ?? '') !== $request->tokenContract
                || count($topics) !== 3
                || $topics[0] !== self::TRANSFER_TOPIC
                || $topics[2] !== $recipientTopic
            ) {
                continue;
            }

            $amount = Uint256::fromHex($log['data'] ?? '0x');
            $total = $total === null ? $amount : Uint256::add($total, $amount);
            $payer ??= '0x' . substr($topics[1], -40);
        }

        return [$total, $payer];
    }

    /** received * 10000 >= expected * (10000 - toleranceBps), all in integer arithmetic. */
    private function isEnough(string $received, PaymentRequest $request): bool
    {
        return Uint256::compare(
            Uint256::mulSmall($received, 10_000),
            Uint256::mulSmall($request->expectedAmount, 10_000 - $request->toleranceBps),
        ) >= 0;
    }
}
