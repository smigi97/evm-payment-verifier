<?php

declare(strict_types=1);

namespace PaymentVerifier\Verification;

final readonly class VerificationResult
{
    public function __construct(
        public Status $status,
        public string $reason,
        public ?string $amountReceived = null,
        public ?int $confirmations = null,
        public ?string $payer = null,
    ) {
    }

    public function isConfirmed(): bool
    {
        return $this->status === Status::Confirmed;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'reason' => $this->reason,
            'amount_received' => $this->amountReceived,
            'confirmations' => $this->confirmations,
            'payer' => $this->payer,
        ];
    }
}
