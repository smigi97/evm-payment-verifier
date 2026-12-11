# evm-payment-verifier

[![CI](https://github.com/robesend/evm-payment-verifier/actions/workflows/ci.yml/badge.svg)](https://github.com/robesend/evm-payment-verifier/actions/workflows/ci.yml)

> **Personal portfolio project.** A small, self-contained take on a problem I work on
> professionally: checking that a crypto payment a user claims to have made really
> happened, before anything is credited. It is not used in production and has only
> been tested against scripted RPC responses (see `tests/`).

A framework-free PHP 8.3+ HTTP service. You send it a transaction hash and what you
expected to receive; it asks an EVM node (BNB Chain, Ethereum, any JSON-RPC endpoint)
and answers `confirmed`, `pending`, `failed`, `not_found`, `mismatch` or `already_claimed`.

## What it checks

1. The receipt exists and `status` is `0x1` (not reverted).
2. The block has at least `MIN_CONFIRMATIONS` confirmations, otherwise `pending`.
3. The receipt contains a `Transfer` event **emitted by the expected token contract**
   to the expected recipient. Logs marked `removed` (reorged out) are ignored.
4. The amount (summed over matching logs) is at least the expected amount, minus an
   optional tolerance in basis points for fee-on-transfer tokens. All amounts are
   handled as integer strings; no floats anywhere.
5. The hash has not been used before (replay protection), enforced by a database
   `PRIMARY KEY`, not by a check-then-insert.

The JSON-RPC client retries transport errors with exponential backoff, falls back to
the next endpoint, and does **not** retry errors that would fail the same way everywhere
(invalid params, unknown method).

## Run it

```bash
docker compose up --build
# or, locally: composer install && RPC_URLS=https://bsc-dataseed.bnbchain.org php -S 127.0.0.1:8080 -t public

curl -X POST localhost:8080/payments/verify -H 'Content-Type: application/json' -d '{
  "tx_hash": "0x…",
  "token": "0x55d398326f99059ff775485246999027b3197955",
  "recipient": "0xYourWallet…",
  "amount": "10000000000000000000",
  "tolerance_bps": 0,
  "order_reference": "order-42"
}'
```

| Status | HTTP | Meaning |
|---|---|---|
| `confirmed` | 200 | Paid, and the hash is now bound to `order_reference` |
| `pending` | 202 | Not mined or not enough confirmations. Ask again later |
| `already_claimed` | 409 | Valid payment, but already used for another order |
| `not_found` / `failed` / `mismatch` | 422 | Not the payment that was claimed |
| — | 503 | Every RPC endpoint failed. Says nothing about the payment |

Configuration is by environment: `RPC_URLS` (comma-separated, in order of preference),
`CHAIN_ID`, `MIN_CONFIRMATIONS` (default 12), `DB_DSN` (default SQLite in `var/`).

## Tests

```bash
composer install
vendor/bin/phpunit
```

The node is replaced by a scripted `FakeTransport`, so tests cover the awkward cases
directly: look-alike token contracts, payments to someone else, underpayment by 1 wei
at the tolerance boundary, reorged logs, mempool vs unknown hashes, RPC outages, replays.

## Design decision: trust the logs, not the transaction

The obvious check is "did `tx.to` equal the token and does the calldata say
`transfer(recipient, amount)`?". I deliberately do not do that. Calldata is what the
sender *asked for*, not what happened: a payment routed through a multisig, a DEX router
or a batching contract has a different `to` and calldata, and a contract that is not the
real token can produce calldata that looks perfect. The `Transfer` log is emitted by the
token contract itself after the balance actually moved, so the verifier only accepts a
log whose `address` is the configured token.

The trade-off: tokens that move balances without emitting a standard `Transfer` event
are not supported, and every check needs a receipt (one extra RPC call compared with
reading the transaction alone).

A second, smaller decision: **verify first, claim second.** A `pending` answer does not
consume the hash, so the client can simply retry until it confirms; only a fully
confirmed payment is bound to an order, and only once.

## Not in scope

Native coin (BNB/ETH) transfers, Solana, webhooks/push notifications, authentication
on the API. Each would be a reasonable next step; none is needed to show the core idea.

## Stack

PHP 8.3/8.4 · no framework · PDO (SQLite by default, any SQL database with unique keys) ·
cURL · PHPUnit 11 · Docker · GitHub Actions

## Licence

MIT
