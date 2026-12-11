<?php

declare(strict_types=1);

namespace PaymentVerifier\Http;

use InvalidArgumentException;
use JsonException;
use PaymentVerifier\PaymentService;
use PaymentVerifier\Rpc\AllEndpointsFailed;
use PaymentVerifier\Rpc\RpcException;
use PaymentVerifier\Verification\PaymentRequest;
use PaymentVerifier\Verification\Status;

/**
 * Framework-free request handler so it can be unit tested without a web server.
 *
 * POST /payments/verify  {"tx_hash","token","recipient","amount","tolerance_bps"?,"order_reference"}
 * GET  /health
 */
final class Api
{
    public function __construct(private readonly PaymentService $payments)
    {
    }

    public function handle(string $method, string $path, string $rawBody): Response
    {
        return match (true) {
            $method === 'GET' && $path === '/health' => new Response(200, ['status' => 'ok']),
            $method === 'POST' && $path === '/payments/verify' => $this->verify($rawBody),
            default => new Response(404, ['error' => 'Not found']),
        };
    }

    private function verify(string $rawBody): Response
    {
        try {
            $data = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($data)) {
                throw new InvalidArgumentException('Body must be a JSON object');
            }
            $reference = $data['order_reference'] ?? null;
            if (!is_string($reference) || $reference === '' || strlen($reference) > 128) {
                throw new InvalidArgumentException('order_reference must be a non-empty string up to 128 characters');
            }
            $request = PaymentRequest::fromArray($data);
        } catch (JsonException) {
            return new Response(400, ['error' => 'Invalid JSON']);
        } catch (InvalidArgumentException $e) {
            return new Response(422, ['error' => $e->getMessage()]);
        }

        try {
            $result = $this->payments->verifyAndClaim($request, $reference);
        } catch (AllEndpointsFailed | RpcException) {
            // Upstream trouble is not the caller's fault and must never read as "not paid".
            return new Response(503, ['error' => 'Chain RPC unavailable, try again later']);
        }

        $status = match ($result->status) {
            Status::Confirmed => 200,
            Status::Pending => 202,
            Status::AlreadyClaimed => 409,
            Status::NotFound, Status::Failed, Status::Mismatch => 422,
        };

        return new Response($status, $result->toArray());
    }
}
