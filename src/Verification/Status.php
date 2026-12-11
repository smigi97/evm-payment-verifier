<?php

declare(strict_types=1);

namespace PaymentVerifier\Verification;

enum Status: string
{
    /** Enough confirmations, right token, right recipient, enough amount. */
    case Confirmed = 'confirmed';
    /** Seen but not final yet. Caller should check again later and must not credit anything. */
    case Pending = 'pending';
    /** Mined but reverted. */
    case Failed = 'failed';
    /** No such transaction on this chain (or not yet propagated). */
    case NotFound = 'not_found';
    /** Mined and successful, but it is not the payment that was claimed. */
    case Mismatch = 'mismatch';
    /** Valid payment that has already been claimed once. */
    case AlreadyClaimed = 'already_claimed';
}
