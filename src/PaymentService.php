<?php

declare(strict_types=1);

namespace PaymentVerifier;

use PaymentVerifier\Claims\ClaimStore;
use PaymentVerifier\Verification\Erc20PaymentVerifier;
use PaymentVerifier\Verification\PaymentRequest;
use PaymentVerifier\Verification\Status;
use PaymentVerifier\Verification\VerificationResult;

/**
 * Verify first, claim second. Nothing is claimed for pending or failed payments,
 * so a user can retry the same hash once it confirms, but a confirmed hash can
 * only ever be credited to one order.
 */
final class PaymentService
{
    public function __construct(
        private readonly Erc20PaymentVerifier $verifier,
        private readonly ClaimStore $claims,
        private readonly string $chainId,
    ) {
    }

    public function verifyAndClaim(PaymentRequest $request, string $orderReference): VerificationResult
    {
        $result = $this->verifier->verify($request);
        if (!$result->isConfirmed()) {
            return $result;
        }

        if (!$this->claims->claim($this->chainId, $request->txHash, $orderReference)) {
            return new VerificationResult(
                Status::AlreadyClaimed,
                'This transaction has already been used for another payment',
                $result->amountReceived,
                $result->confirmations,
                $result->payer,
            );
        }

        return $result;
    }
}
