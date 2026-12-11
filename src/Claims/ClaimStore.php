<?php

declare(strict_types=1);

namespace PaymentVerifier\Claims;

interface ClaimStore
{
    /**
     * Atomically record that a transaction has been used to pay for something.
     *
     * @return bool true if this call claimed it, false if it was already claimed
     */
    public function claim(string $chainId, string $txHash, string $reference): bool;
}
