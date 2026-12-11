<?php

declare(strict_types=1);

namespace PaymentVerifier\Claims;

use PDO;
use PDOException;

/**
 * Replay protection backed by a UNIQUE constraint.
 *
 * "SELECT then INSERT" has a race: two requests with the same hash can both see
 * "not claimed". Letting the database reject the second INSERT closes that gap.
 */
final class PdoClaimStore implements ClaimStore
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function migrate(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS payment_claims (
                chain_id   VARCHAR(32)  NOT NULL,
                tx_hash    CHAR(66)     NOT NULL,
                reference  VARCHAR(128) NOT NULL,
                claimed_at VARCHAR(32)  NOT NULL,
                PRIMARY KEY (chain_id, tx_hash)
            )'
        );
    }

    public function claim(string $chainId, string $txHash, string $reference): bool
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO payment_claims (chain_id, tx_hash, reference, claimed_at) VALUES (?, ?, ?, ?)'
        );

        try {
            $statement->execute([$chainId, strtolower($txHash), $reference, gmdate('c')]);
        } catch (PDOException $e) {
            // SQLSTATE 23xxx = integrity constraint violation (duplicate key)
            if (str_starts_with((string) $e->getCode(), '23')) {
                return false;
            }
            throw $e;
        }

        return true;
    }
}
